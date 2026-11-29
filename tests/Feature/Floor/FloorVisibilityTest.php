<?php

namespace Tests\Feature\Floor;

use App\Enums\UserRole;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Table;
use App\Models\User;
use Tests\Feature\Pos\PosTestCase;

/** Plano de la caja: salas inactivas y vacías, diseño (lienzo, elementos y giro) y fondo según Ajustes. */
class FloorVisibilityTest extends PosTestCase
{
    private function roomsAs(User $user): array
    {
        return $this->asPos($user)->getJson('/api/rooms')->assertOk()->json('data');
    }

    public function test_inactive_and_empty_rooms_are_hidden_from_waiters(): void
    {
        $comedor = Room::factory()->create(['name' => 'Comedor', 'sort_order' => 1]);
        Table::factory()->for($comedor)->create(['name' => '1']);
        Room::factory()->create(['name' => 'Salón', 'sort_order' => 2]);                       // sin mesas
        $terraza = Room::factory()->create(['name' => 'Terraza', 'sort_order' => 3, 'is_active' => false]);
        Table::factory()->for($terraza)->create(['name' => 'T1']);

        $this->assertSame(['Comedor'], array_column($this->roomsAs($this->waiter), 'name'), 'Camarero: ni la vacía ni la inactiva.');

        $manager = User::factory()->role(UserRole::Manager)->withPin('5678')->create();
        $rooms = $this->roomsAs($manager);
        $this->assertSame(['Comedor', 'Salón'], array_column($rooms, 'name'), 'Encargado: la vacía, con el aviso para diseñarla.');
        $this->assertTrue($rooms[1]['empty']);
        $this->assertFalse($rooms[0]['empty']);
    }

    public function test_floor_sends_the_design(): void
    {
        $room = Room::factory()->create(['name' => 'Barra', 'canvas_width' => 800, 'canvas_height' => 500,
            'fixtures' => [['id' => 'f1', 'kind' => 'barra', 'x' => 50, 'y' => 50, 'w' => 600, 'h' => 60, 'rotation' => 0]]]);
        Table::factory()->for($room)->create(['name' => 'B1', 'shape' => 'taburete', 'pos_x' => 100, 'pos_y' => 150, 'width' => 50, 'height' => 50, 'rotation' => 45]);

        $data = $this->roomsAs($this->waiter)[0];
        $this->assertSame(['w' => 800, 'h' => 500], $data['canvas']);
        $this->assertSame('barra', $data['fixtures'][0]['kind']);
        $this->assertSame([100, 150, 50, 50, 45, 'taburete'], [$data['tables'][0]['x'], $data['tables'][0]['y'], $data['tables'][0]['w'], $data['tables'][0]['h'], $data['tables'][0]['rotation'], $data['tables'][0]['shape']]);
        $this->assertNull($data['background'], 'Sin imagen de fondo.');
    }

    public function test_background_only_when_enabled_in_settings(): void
    {
        $room = Room::factory()->create(['background_path' => 'salas/plano.png', 'background_opacity' => 30]);
        Table::factory()->for($room)->create(['name' => '1']);

        $this->assertNull($this->roomsAs($this->waiter)[0]['background']);

        Setting::current()->update(['show_floor_background_pos' => true]);
        $bg = $this->roomsAs($this->waiter)[0]['background'];
        $this->assertStringEndsWith('/storage/salas/plano.png', $bg['url']);
        $this->assertSame(30, $bg['opacity']);
    }
}
