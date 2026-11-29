<?php

namespace Tests\Feature\Floor;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Migración de la rejilla fija a posiciones reales: cada mesa queda donde se
 * veía, con su forma y un tamaño según las plazas; los números repetidos entre
 * salas se renombran («T1») y el down() deja la rejilla como estaba.
 */
class FloorMigrationTest extends TestCase
{
    use RefreshDatabase;

    private object $migration;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migration = require database_path('migrations/2026_11_29_000001_floor_plan_designer.php');
        $this->migration->down();   // vuelta a la rejilla antigua
    }

    private function grid(int $room, string $name, int $x, int $y, int $seats = 4, string $shape = 'cuadrada', int $w = 1, int $h = 1): int
    {
        return DB::table('tables')->insertGetId([
            'room_id' => $room, 'name' => $name, 'seats' => $seats, 'shape' => $shape,
            'pos_x' => $x, 'pos_y' => $y, 'width' => $w, 'height' => $h, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function room(string $name): int
    {
        return DB::table('rooms')->insertGetId(['name' => $name, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_grid_becomes_real_positions_and_down_restores_it(): void
    {
        $comedor = $this->room('Comedor');
        $terraza = $this->room('Terraza');
        $a = $this->grid($comedor, '1', 0, 0, 4);
        $b = $this->grid($comedor, '2', 3, 0, 2, 'redonda');
        $c = $this->grid($comedor, '3', 6, 3, 6, 'cuadrada', 2, 1);
        $d = $this->grid($terraza, '1', 0, 0, 4, 'redonda');   // repetido en otra sala

        $this->migration->up();

        $t = DB::table('tables')->get()->keyBy('id');
        // Mesa 1 (4p): centrada en su hueco de 2×2 celdas (50 u.): centro (75,75), 100×100.
        $this->assertSame([25, 25, 100, 100], [$t[$a]->pos_x, $t[$a]->pos_y, $t[$a]->width, $t[$a]->height]);
        // Mesa 2 (2p) más pequeña que la de 4p, en el mismo centro que antes (225,75).
        $this->assertSame([190, 40, 70, 70], [$t[$b]->pos_x, $t[$b]->pos_y, $t[$b]->width, $t[$b]->height]);
        $this->assertSame('redonda', $t[$b]->shape);
        // Mesa ancha (2×1): ocupa su hueco de 4×2 celdas.
        $this->assertSame(170, $t[$c]->width);
        $this->assertSame(425, $t[$c]->pos_x + intdiv($t[$c]->width, 2), 'Mismo centro que en la rejilla.');

        // Número repetido: la más antigua lo conserva; la otra, con la inicial de su sala.
        $this->assertSame('1', $t[$a]->name);
        $this->assertSame('T1', $t[$d]->name);
        $log = AuditLog::query()->where('action', 'mesa.renombrada')->sole();
        $this->assertSame(['name' => '1', 'sala' => 'Terraza'], $log->old_values);
        $this->assertSame('T1', $log->new_values['name']);

        $this->assertSame('interior', DB::table('rooms')->where('id', $comedor)->value('kind'));
        $this->assertSame('terraza', DB::table('rooms')->where('id', $terraza)->value('kind'));

        $this->migration->down();
        $t = DB::table('tables')->get()->keyBy('id');
        $this->assertSame([0, 0, 1, 1], [$t[$a]->pos_x, $t[$a]->pos_y, $t[$a]->width, $t[$a]->height]);
        $this->assertSame([3, 0], [$t[$b]->pos_x, $t[$b]->pos_y]);
        $this->assertSame([6, 3, 2, 1], [$t[$c]->pos_x, $t[$c]->pos_y, $t[$c]->width, $t[$c]->height]);

        $this->migration->up();   // y se vuelve a aplicar sin problemas
        $this->assertSame(4, DB::table('tables')->count());
    }

    public function test_numbers_compare_without_spaces_or_case(): void
    {
        $comedor = $this->room('Comedor');
        $terraza = $this->room('Terraza');
        $this->grid($comedor, 'T1', 0, 0);
        $dup = $this->grid($terraza, ' t1 ', 0, 0);

        $this->migration->up();

        $this->assertSame('Tt1', DB::table('tables')->where('id', $dup)->value('name'));
    }
}
