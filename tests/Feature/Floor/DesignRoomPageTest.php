<?php

namespace Tests\Feature\Floor;

use App\Enums\UserRole;
use App\Filament\Resources\Rooms\Pages\DesignRoom;
use App\Filament\Resources\Rooms\RoomResource;
use App\Models\Room;
use App\Models\Table;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Página «Diseñar sala» de /admin: acceso, datos para el componente Vue y guardado por Livewire. */
class DesignRoomPageTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSettings();
        Filament::setCurrentPanel('admin');
        $this->room = Room::factory()->create(['name' => 'Barra']);
    }

    public function test_manager_opens_the_designer_and_saves(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Manager)->create(), 'web');
        $this->get(RoomResource::getUrl('design', ['record' => $this->room]))
            ->assertOk()->assertSee('floor-designer')->assertSee('wire:ignore', false);

        $result = Livewire::test(DesignRoom::class, ['record' => $this->room->getRouteKey()])
            ->call('save', $this->room->id, [
                'version' => 1,
                'tables' => [['key' => 'n1', 'name' => 'B1', 'seats' => 1, 'shape' => 'taburete', 'x' => 100, 'y' => 200, 'w' => 50, 'h' => 50, 'rotation' => 0]],
                'fixtures' => [['kind' => 'barra', 'x' => 50, 'y' => 100, 'w' => 500, 'h' => 60]],
            ])->effects['returns'][0];

        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['result']['version']);
        $this->assertSame(['B1'], $this->room->tables()->pluck('name')->all());
        $this->assertSame('B1', $result['rooms'][0]['tables'][0]['name']);
    }

    public function test_conflict_and_validation_errors_come_back_as_messages(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Admin)->create(), 'web');
        Table::factory()->for(Room::factory()->create(['name' => 'Comedor']))->create(['name' => '1']);
        $page = Livewire::test(DesignRoom::class, ['record' => $this->room->getRouteKey()]);

        $dup = $page->call('save', $this->room->id, ['version' => 1, 'tables' => [
            ['key' => 'n1', 'name' => ' 1', 'seats' => 4, 'shape' => 'cuadrada', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100],
        ]])->effects['returns'][0];
        $this->assertFalse($dup['ok']);
        $this->assertStringContainsString('ya lo usa una mesa de Comedor', $dup['error']);

        $old = $page->call('save', $this->room->id, ['version' => 99, 'tables' => []])->effects['returns'][0];
        $this->assertTrue($old['conflict']);
    }

    public function test_only_backoffice_roles_can_design(): void
    {
        $this->actingAs(User::factory()->role(UserRole::Waiter)->create(), 'web');
        $this->get(RoomResource::getUrl('design', ['record' => $this->room]))->assertForbidden();
    }
}
