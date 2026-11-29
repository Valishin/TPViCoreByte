<?php

namespace App\Support;

use App\Enums\TableShape;
use App\Models\Room;
use App\Models\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Plano de las salas en unidades lógicas del lienzo (por defecto 1000×625),
 * que la caja escala al espacio disponible: nunca píxeles fijos. pos_x/pos_y
 * es la esquina superior izquierda de la mesa sin girar; el giro es sobre su
 * centro. Lo mismo en JS: resources/js/utils/floorGeometry.js.
 */
final class FloorGeometry
{
    public const CANVAS_WIDTH = 1000;

    public const CANVAS_HEIGHT = 625;

    public const GRID = 25;

    public const ROTATIONS = [0, 45, 90];

    /** Separación mínima entre mesas al buscar hueco. */
    private const GAP = 15;

    /** Tamaño por defecto según la forma y las plazas (2p más pequeña que 4p). @return array{0: int, 1: int} */
    public static function sizeFor(TableShape $shape, int $seats): array
    {
        if ($shape === TableShape::Stool) {
            return [50, 50];
        }
        if ($shape === TableShape::Rectangular) {
            return match (true) {
                $seats <= 4 => [140, 80],
                $seats <= 6 => [180, 90],
                default => [230, 100],
            };
        }
        $side = match (true) {
            $seats <= 1 => 50,
            $seats <= 2 => 70,
            $seats <= 4 => 100,
            $seats <= 6 => 120,
            default => 140,
        };

        return [$side, $side];
    }

    /** Número tal como se guarda: sin espacios sobrantes. */
    public static function cleanName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', trim($name));
    }

    /** Clave para comparar números: «t1» y «T1 » son el mismo. */
    public static function nameKey(string $name): string
    {
        return mb_strtoupper(self::cleanName($name));
    }

    /** Filtro SQL equivalente a nameKey() (lo usa también el índice único tables_number_unique). */
    public static function whereName(Builder $query, string $name): Builder
    {
        return $query->whereRaw("upper(regexp_replace(btrim(name), '\\s+', ' ', 'g')) = ?", [self::nameKey($name)]);
    }

    /** ¿Lo usa ya otra mesa del local (sin contar las retiradas)? */
    public static function nameTaken(string $name, ?int $ignoreId = null): bool
    {
        return self::whereName(Table::query()->whereNull('retired_at'), $name)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists();
    }

    /** Siguiente número libre del local, con prefijo opcional («B» para taburetes). */
    public static function nextName(string $prefix = ''): string
    {
        $taken = Table::query()->whereNull('retired_at')->pluck('name')->map(fn ($n) => self::nameKey($n))->flip();
        for ($n = 1; ; $n++) {
            if (! isset($taken[self::nameKey($prefix.$n)])) {
                return $prefix.$n;
            }
        }
    }

    /** Primer hueco libre del lienzo de la sala para una mesa w×h. @return array{0: int, 1: int} */
    public static function freeSpot(Room $room, int $w, int $h, ?int $ignoreId = null): array
    {
        $taken = $room->tables()->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get(['pos_x', 'pos_y', 'width', 'height'])
            ->map(fn ($t) => [$t->pos_x, $t->pos_y, $t->width, $t->height])
            ->merge(collect($room->fixtures ?? [])->map(fn ($f) => [(int) $f['x'], (int) $f['y'], (int) $f['w'], (int) $f['h']]))
            ->all();
        $maxX = max(self::GRID, ($room->canvas_width ?: self::CANVAS_WIDTH) - $w - self::GRID);
        $maxY = max(self::GRID, ($room->canvas_height ?: self::CANVAS_HEIGHT) - $h - self::GRID);

        for ($y = self::GRID; ; $y += self::GRID) {
            for ($x = self::GRID; $x <= $maxX; $x += self::GRID) {
                $clash = false;
                foreach ($taken as [$tx, $ty, $tw, $th]) {
                    if (self::overlaps($x, $y, $w, $h, $tx, $ty, $tw, $th, self::GAP)) {
                        $clash = true;
                        break;
                    }
                }
                if (! $clash) {
                    return [$x, $y];
                }
            }
            if ($y > $maxY + 2000) {   // sin hueco: debajo de todo
                return [self::GRID, $y];
            }
        }
    }

    public static function overlaps(int $x1, int $y1, int $w1, int $h1, int $x2, int $y2, int $w2, int $h2, int $gap = 0): bool
    {
        return $x1 < $x2 + $w2 + $gap && $x2 < $x1 + $w1 + $gap && $y1 < $y2 + $h2 + $gap && $y2 < $y1 + $h1 + $gap;
    }
}
