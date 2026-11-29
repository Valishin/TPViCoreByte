<?php

namespace Tests\Feature\Floor;

use App\Enums\UserRole;
use App\Filament\Resources\Rooms\Pages\EditRoom;
use App\Filament\Resources\Rooms\Pages\ListRooms;
use App\Filament\Resources\Rooms\RelationManagers\RetiredTablesRelationManager;
use App\Models\Room;
use App\Models\Table;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Salas: borrar solo sin mesas, tipo y lienzo, y números de mesa únicos en todo el local. */
class RoomRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSettings();
        Filament::setCurrentPanel('admin');
        $this->actingAs(User::factory()->role(UserRole::Admin)->create(), 'web');
    }

    public function test_only_rooms_without_tables_can_be_deleted(): void
    {
        $empty = Room::factory()->create(['name' => 'Salón']);
        $full = Room::factory()->create(['name' => 'Comedor']);
        Table::factory()->for($full)->create(['name' => '1']);

        Livewire::test(ListRooms::class)
            ->assertTableActionDisabled(DeleteAction::class, $full)
            ->assertTableActionEnabled(DeleteAction::class, $empty);

        $this->expectException(ValidationException::class);
        $full->delete();
    }

    public function test_edit_kind_canvas_and_background_opacity(): void
    {
        $room = Room::factory()->create(['name' => 'Terraza']);

        Livewire::test(EditRoom::class, ['record' => $room->getRouteKey()])
            ->fillForm(['kind' => 'terraza', 'canvas_width' => 1200, 'canvas_height' => 700, 'background_opacity' => 30])
            ->call('save')
            ->assertHasNoFormErrors();

        $room->refresh();
        $this->assertSame('terraza', $room->kind->value);
        $this->assertSame([1200, 700, 30], [$room->canvas_width, $room->canvas_height, $room->background_opacity]);
    }

    public function test_table_numbers_are_unique_in_the_whole_venue(): void
    {
        $comedor = Room::factory()->create(['name' => 'Comedor']);
        $terraza = Room::factory()->create(['name' => 'Terraza']);
        Table::factory()->for($comedor)->create(['name' => 'T1']);

        try {
            Table::factory()->for($terraza)->create(['name' => ' t1 ']);
            $this->fail('«t1» repite «T1».');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Ya hay otra mesa', $e->getMessage());
        }

        // Una mesa retirada deja libre su número.
        Table::query()->where('name', 'T1')->update(['retired_at' => now()]);
        $this->assertSame('T1', Table::factory()->for($terraza)->create(['name' => 'T1 '])->name);
    }

    public function test_new_table_gets_a_size_by_seats_and_a_free_spot(): void
    {
        $room = Room::factory()->create();
        $four = Table::create(['room_id' => $room->id, 'name' => '1', 'seats' => 4]);
        $two = Table::create(['room_id' => $room->id, 'name' => '2', 'seats' => 2]);

        $this->assertSame([100, 100], [$four->width, $four->height]);
        $this->assertSame([70, 70], [$two->width, $two->height]);
        $this->assertNotSame([$four->pos_x, $four->pos_y], [$two->pos_x, $two->pos_y]);
    }

    public function test_retired_tables_list_with_reactivate(): void
    {
        $room = Room::factory()->create(['name' => 'Comedor']);
        $retired = Table::factory()->for($room)->create(['name' => '4', 'retired_at' => now(), 'is_active' => false]);

        Livewire::test(RetiredTablesRelationManager::class, ['ownerRecord' => $room, 'pageClass' => EditRoom::class])
            ->assertCanSeeTableRecords([$retired])
            ->callTableAction('reactivate', $retired)
            ->assertHasNoTableActionErrors();

        $this->assertNull($retired->fresh()->retired_at);
        $this->assertSame(['4'], $room->tables()->pluck('name')->all());
    }
}
