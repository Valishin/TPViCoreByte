<?php

namespace Database\Seeders;

use App\Enums\OrderType;
use App\Enums\RoomKind;
use App\Enums\TableShape;
use App\Enums\UserRole;
use App\Models\Room;

/**
 * Pizzería mixta: la carta, los clientes y las zonas de reparto de Sant Feliu
 * de la pizzería, más sala diseñada (comedor con mesas de 2, 4 y 6; terraza
 * con sombrillas; barra con mostrador y 6 taburetes) y todos los
 * tipos de pedido activos: mesa, barra, para llevar y domicilio.
 *
 *   DEMO_DATASET=pizzeria_mixta sail artisan migrate:fresh --seed
 *   sail artisan db:seed --class=DemoPizzeriaMixtaSeeder   (sobre una base vacía)
 */
class DemoPizzeriaMixtaSeeder extends DemoPizzeriaSeeder
{
    protected function orderTypes(): array
    {
        return [OrderType::Table, OrderType::Bar, OrderType::Takeaway, OrderType::Delivery];
    }

    protected function extras(): void
    {
        $this->createStaff(UserRole::Waiter, ['Laia (sala)' => '2222', 'Pau (sala)' => '3333']);

        // Diseño de ejemplo del plano (lo que se ve en caja = lo diseñado en /admin → Salas → Diseñar).
        $comedor = Room::create(['name' => 'Comedor', 'kind' => RoomKind::Interior, 'sort_order' => 1, 'fixtures' => [
            $this->fixture('pared', 0, 0, 1000, 12),
            $this->fixture('pared', 0, 0, 12, 625),
            $this->fixture('puerta', 440, 590, 120, 30, 'Entrada'),
            $this->fixture('cocina', 790, 30, 185, 150),
            $this->fixture('columna', 470, 290, 40, 40),
            $this->fixture('planta', 30, 560, 50, 50),
            $this->fixture('planta', 920, 560, 50, 50),
            $this->fixture('etiqueta', 30, 20, 200, 36, 'Ventanal'),
        ]]);
        $this->table($comedor, '1', 4, TableShape::Square, 60, 80);
        $this->table($comedor, '2', 4, TableShape::Round, 220, 80);
        $this->table($comedor, '3', 2, TableShape::Square, 390, 95);
        $this->table($comedor, '4', 2, TableShape::Square, 520, 95);
        $this->table($comedor, '5', 6, TableShape::Rectangular, 60, 270);
        $this->table($comedor, '6', 6, TableShape::Rectangular, 270, 300, rotation: 90);
        $this->table($comedor, '7', 4, TableShape::Round, 600, 270);
        $this->table($comedor, '8', 2, TableShape::Round, 800, 300);

        $terraza = Room::create(['name' => 'Terraza', 'kind' => RoomKind::Terrace, 'sort_order' => 2, 'fixtures' => [
            $this->fixture('sombrilla', 245, 160, 130, 130),
            $this->fixture('sombrilla', 590, 160, 130, 130),
            $this->fixture('sombrilla', 245, 400, 130, 130),
            $this->fixture('sombrilla', 590, 400, 130, 130),
            $this->fixture('planta', 25, 25, 50, 50),
            $this->fixture('planta', 925, 25, 50, 50),
            $this->fixture('etiqueta', 400, 580, 200, 36, 'Calle'),
        ]]);
        foreach ([[100, 100], [440, 100], [780, 100], [100, 380], [440, 380], [780, 380]] as $i => [$x, $y]) {
            $this->table($terraza, 'T'.($i + 1), $i % 3 === 2 ? 2 : 4, TableShape::Round, $x, $y);
        }

        $barra = Room::create(['name' => 'Barra', 'kind' => RoomKind::Bar, 'sort_order' => 3, 'fixtures' => [
            $this->fixture('barra', 175, 120, 650, 70),
            $this->fixture('pared', 0, 0, 1000, 12),
            $this->fixture('etiqueta', 400, 40, 200, 36, 'Cafetera'),
            $this->fixture('puerta', 40, 590, 120, 30, 'Entrada'),
            $this->fixture('columna', 900, 420, 40, 40),
        ]]);
        foreach (range(1, 6) as $n) {
            $this->table($barra, "B{$n}", 1, TableShape::Stool, 200 + ($n - 1) * 115, 220);
        }
    }
}
