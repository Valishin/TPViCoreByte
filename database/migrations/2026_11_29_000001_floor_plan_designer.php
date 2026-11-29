<?php

use App\Support\FloorLayout;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Diseñador de salas: el plano pasa de una rejilla fija (celdas) a posiciones
 * reales en unidades lógicas del lienzo de cada sala (por defecto 1000×625).
 *
 * - Cada mesa queda centrada donde se veía en la rejilla, con su forma y un
 *   tamaño según las plazas (2p más pequeña que 4p). La rejilla original se
 *   guarda en `tables.legacy_grid` y el down() la deja exactamente igual.
 * - Número de mesa único en todo el local (sin contar espacios ni mayúsculas,
 *   y sin las mesas retiradas). Los repetidos entre salas se renombran con la
 *   inicial de su sala («1» de Terraza → «T1») y se apunta en la auditoría.
 */
return new class extends Migration
{
    /** Celda de la rejilla antigua en unidades del lienzo (una mesa 1×1 ocupaba 2×2 celdas). */
    private const CELL = 50;

    private const MARGIN = 25;

    public function up(): void
    {
        Schema::table('rooms', function (Blueprint $table) {
            $table->string('kind', 20)->default('interior')->after('name');
            $table->unsignedSmallInteger('canvas_width')->default(1000);
            $table->unsignedSmallInteger('canvas_height')->default(625);
            $table->string('background_path')->nullable();
            $table->unsignedTinyInteger('background_opacity')->default(40);
            $table->jsonb('fixtures')->default('[]');
            $table->unsignedInteger('layout_version')->default(1);
        });
        Schema::table('tables', function (Blueprint $table) {
            $table->unsignedSmallInteger('rotation')->default(0)->after('height');
            $table->timestamp('retired_at')->nullable();
            $table->jsonb('legacy_grid')->nullable();
            $table->dropUnique(['room_id', 'name']);
        });

        Schema::table('settings', function (Blueprint $table) {
            // Imagen de fondo de la sala también en caja (en el diseñador sale siempre).
            $table->boolean('show_floor_background_pos')->default(false);
        });

        DB::table('rooms')->orderBy('id')->each(function ($room) {
            $name = mb_strtolower($room->name);
            $kind = match (true) {
                str_contains($name, 'barra') => 'barra',
                str_contains($name, 'terraza') => 'terraza',
                default => 'interior',
            };
            DB::table('rooms')->where('id', $room->id)->update(['kind' => $kind]);
        });

        $this->convertGrid();
        $this->renameDuplicates();

        DB::statement("CREATE UNIQUE INDEX tables_number_unique ON tables (upper(regexp_replace(btrim(name), '\\s+', ' ', 'g'))) WHERE retired_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS tables_number_unique');

        // Rejilla original; las mesas creadas después van al primer hueco libre.
        DB::table('tables')->orderBy('id')->each(function ($t) {
            $grid = $t->legacy_grid ? json_decode($t->legacy_grid, true) : null;
            DB::table('tables')->where('id', $t->id)->update($grid
                ? ['pos_x' => $grid['x'], 'pos_y' => $grid['y'], 'width' => $grid['w'], 'height' => $grid['h']]
                : ['pos_x' => 0, 'pos_y' => 0, 'width' => 1, 'height' => 1]);
        });
        FloorLayout::untangle();

        Schema::table('tables', function (Blueprint $table) {
            $table->dropColumn(['rotation', 'retired_at', 'legacy_grid']);
            // Los renombrados («T1») se quedan: son únicos también por sala.
            $table->unique(['room_id', 'name']);
        });
        Schema::table('settings', fn (Blueprint $table) => $table->dropColumn('show_floor_background_pos'));
        Schema::table('rooms', function (Blueprint $table) {
            $table->dropColumn(['kind', 'canvas_width', 'canvas_height', 'background_path', 'background_opacity', 'fixtures', 'layout_version']);
        });
    }

    /** Lado de la mesa según las plazas (unidades del lienzo). */
    private static function side(int $seats): int
    {
        return match (true) {
            $seats <= 1 => 50,
            $seats <= 2 => 70,
            $seats <= 4 => 100,
            $seats <= 6 => 120,
            default => 140,
        };
    }

    private function convertGrid(): void
    {
        $extent = [];
        DB::table('tables')->orderBy('id')->each(function ($t) use (&$extent) {
            $w = max(1, (int) $t->width);
            $h = max(1, (int) $t->height);
            // Hueco que ocupaba en la rejilla: (2w × 2h) celdas desde pos_x/pos_y.
            $cx = self::MARGIN + ($t->pos_x + $w) * self::CELL;
            $cy = self::MARGIN + ($t->pos_y + $h) * self::CELL;
            $side = self::side((int) $t->seats);
            $width = $w > 1 ? $w * 2 * self::CELL - 30 : $side;
            $height = $h > 1 ? $h * 2 * self::CELL - 30 : $side;
            $x = $cx - intdiv($width, 2);
            $y = $cy - intdiv($height, 2);
            DB::table('tables')->where('id', $t->id)->update([
                'legacy_grid' => json_encode(['x' => $t->pos_x, 'y' => $t->pos_y, 'w' => $t->width, 'h' => $t->height]),
                'pos_x' => $x, 'pos_y' => $y, 'width' => $width, 'height' => $height,
            ]);
            $extent[$t->room_id] = [
                max($extent[$t->room_id][0] ?? 0, $x + $width + self::MARGIN),
                max($extent[$t->room_id][1] ?? 0, $y + $height + self::MARGIN),
            ];
        });

        // El lienzo, como mínimo 1000×625 y lo bastante grande para todas sus mesas.
        foreach ($extent as $roomId => [$right, $bottom]) {
            DB::table('rooms')->where('id', $roomId)->update([
                'canvas_width' => max(1000, (int) ceil($right / 25) * 25),
                'canvas_height' => max(625, (int) ceil($bottom / 25) * 25),
            ]);
        }
    }

    private function renameDuplicates(): void
    {
        $key = fn (string $name) => mb_strtoupper(preg_replace('/\s+/u', ' ', trim($name)));
        $tables = DB::table('tables')->join('rooms', 'rooms.id', '=', 'tables.room_id')
            ->orderBy('tables.id')->get(['tables.id', 'tables.name', 'rooms.name as room']);
        $used = [];
        foreach ($tables as $t) {
            $k = $key($t->name);
            if (! isset($used[$k])) {
                $used[$k] = true;

                continue;
            }
            // La más antigua conserva el número; las demás, con la inicial de su sala delante.
            $initial = mb_strtoupper(mb_substr(trim($t->room), 0, 1)) ?: 'M';
            $new = $initial.trim($t->name);
            for ($i = 2; isset($used[$key($new)]); $i++) {
                $new = $initial.trim($t->name).'-'.$i;
            }
            $used[$key($new)] = true;
            DB::table('tables')->where('id', $t->id)->update(['name' => mb_substr($new, 0, 50)]);
            DB::table('audit_logs')->insert([
                'action' => 'mesa.renombrada',
                'subject_type' => 'App\\Models\\Table',
                'subject_id' => $t->id,
                'old_values' => json_encode(['name' => $t->name, 'sala' => $t->room]),
                'new_values' => json_encode(['name' => $new, 'motivo' => 'número repetido en otra sala']),
                'created_at' => now(),
            ]);
            Log::warning("Mesa renombrada: «{$t->name}» de {$t->room} → «{$new}» (número repetido en otra sala).");
        }
    }
};
