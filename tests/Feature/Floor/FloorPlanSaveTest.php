<?php

namespace Tests\Feature\Floor;

use App\Enums\OrderStatus;
use App\Events\Pos\FloorChanged;
use App\Exceptions\FloorPlanConflictException;
use App\Models\Order;
use App\Models\Room;
use App\Models\Table;
use App\Services\Floor\FloorPlanService;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Tests\Feature\Pos\PosTestCase;

/** Guardar el diseño de una sala: posiciones, números únicos, versión, borrar/retirar y aviso en tiempo real. */
class FloorPlanSaveTest extends PosTestCase
{
    private Room $room;

    private FloorPlanService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->room = Room::factory()->create(['name' => 'Comedor']);
        $this->service = app(FloorPlanService::class);
    }

    private function item(Table $t, array $over = []): array
    {
        return array_merge([
            'id' => $t->id, 'name' => $t->name, 'seats' => $t->seats, 'shape' => $t->shape->value,
            'x' => $t->pos_x, 'y' => $t->pos_y, 'w' => $t->width, 'h' => $t->height, 'rotation' => $t->rotation, 'is_active' => $t->is_active,
        ], $over);
    }

    private function save(array $tables, array $fixtures = [], ?int $version = null): array
    {
        return $this->service->save($this->room, [
            'version' => $version ?? $this->room->fresh()->layout_version, 'tables' => $tables, 'fixtures' => $fixtures,
        ]);
    }

    private function message(callable $fn): string
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return $e->getMessage();
        }
        $this->fail('Se esperaba un error de validación.');
    }

    public function test_saves_positions_sizes_rotation_new_tables_and_fixtures(): void
    {
        Event::fake([FloorChanged::class]);
        $one = Table::factory()->for($this->room)->create(['name' => '1', 'seats' => 4]);

        $result = $this->save([
            $this->item($one, ['x' => 300, 'y' => 200, 'w' => 160, 'h' => 90, 'rotation' => 90, 'shape' => 'rectangular', 'seats' => 6]),
            ['key' => 'n1', 'name' => ' 2 ', 'seats' => 2, 'shape' => 'redonda', 'x' => 50, 'y' => 50, 'w' => 70, 'h' => 70, 'rotation' => 45],
        ], [['kind' => 'barra', 'x' => 0, 'y' => 500, 'w' => 600, 'h' => 60, 'label' => 'Barra principal']]);

        $one->refresh();
        $this->assertSame([300, 200, 160, 90, 90, 'rectangular', 6], [$one->pos_x, $one->pos_y, $one->width, $one->height, $one->rotation, $one->shape->value, $one->seats]);
        $new = Table::query()->findOrFail($result['created']['n1']);
        $this->assertSame(['2', 45, 'redonda'], [$new->name, $new->rotation, $new->shape->value]);
        $room = $this->room->fresh();
        $this->assertSame('Barra principal', $room->fixtures[0]['label']);
        $this->assertSame(2, $room->layout_version);
        $this->assertSame(2, $result['version']);

        Event::assertDispatched(FloorChanged::class, fn (FloorChanged $e) => $e->roomId === $this->room->id && $e->version === 2
            && $e->broadcastAs() === 'floor.changed');
    }

    public function test_status_is_never_touched(): void
    {
        $one = Table::factory()->for($this->room)->create(['name' => '1']);
        $this->openTable($one);
        $this->save([$this->item($one->fresh(), ['x' => 500, 'status' => 'libre'])]);

        $this->assertSame('ocupada', $one->fresh()->status->value);
        $this->assertSame(500, $one->fresh()->pos_x, 'Con pedido abierto se mueve.');
    }

    public function test_duplicate_numbers_are_rejected(): void
    {
        $terraza = Room::factory()->create(['name' => 'Terraza']);
        Table::factory()->for($terraza)->create(['name' => 'T1']);
        $one = Table::factory()->for($this->room)->create(['name' => '1']);

        $this->assertStringContainsString('repetido', $this->message(fn () => $this->save([
            $this->item($one),
            ['key' => 'a', 'name' => '1 ', 'seats' => 2, 'shape' => 'cuadrada', 'x' => 0, 'y' => 0, 'w' => 70, 'h' => 70],
        ])));
        $this->assertStringContainsString('ya lo usa una mesa de Terraza', $this->message(fn () => $this->save([
            $this->item($one, ['name' => 't1']),
        ])));
        $this->assertSame('1', $one->fresh()->name, 'Nada a medias.');
        $this->assertSame(1, $this->room->fresh()->layout_version);
    }

    public function test_numbers_can_be_swapped(): void
    {
        $one = Table::factory()->for($this->room)->create(['name' => '1']);
        $two = Table::factory()->for($this->room)->create(['name' => '2']);

        $this->save([$this->item($one, ['name' => '2']), $this->item($two, ['name' => '1'])]);

        $this->assertSame(['2', '1'], [$one->fresh()->name, $two->fresh()->name]);
    }

    public function test_version_conflict_does_not_overwrite(): void
    {
        $one = Table::factory()->for($this->room)->create(['name' => '1', 'pos_x' => 10]);
        $this->save([$this->item($one, ['x' => 100])]);   // otro usuario guarda: versión 2

        try {
            $this->save([$this->item($one, ['x' => 900])], [], 1);
            $this->fail('Conflicto de versión.');
        } catch (FloorPlanConflictException $e) {
            $this->assertStringContainsString('Otro usuario ha guardado la sala Comedor', $e->getMessage());
        }
        $this->assertSame(100, $one->fresh()->pos_x);
    }

    public function test_table_with_open_order_cannot_be_deleted_or_moved_to_another_room(): void
    {
        $one = Table::factory()->for($this->room)->create(['name' => '1']);
        $terraza = Room::factory()->create(['name' => 'Terraza']);
        $this->openTable($one);

        $this->assertStringContainsString('tiene un pedido abierto: no se puede borrar', $this->message(fn () => $this->save([])));
        $this->assertStringContainsString('no se puede cambiar de sala', $this->message(fn () => $this->save([$this->item($one->fresh(), ['room_id' => $terraza->id])])));
        $this->assertSame($this->room->id, $one->fresh()->room_id);
    }

    public function test_table_with_history_is_retired_and_its_number_freed(): void
    {
        $old = Table::factory()->for($this->room)->create(['name' => '1']);
        $order = $this->openTable($old);
        Order::query()->whereKey($order['id'])->update(['status' => OrderStatus::Closed]);
        $old->forceFill(['status' => 'libre'])->save();
        $unused = Table::factory()->for($this->room)->create(['name' => '2']);

        $result = $this->save([['key' => 'n', 'name' => '1', 'seats' => 4, 'shape' => 'cuadrada', 'x' => 0, 'y' => 0, 'w' => 100, 'h' => 100]]);

        $this->assertSame(['1'], $result['retired']);
        $this->assertSame(['2'], $result['deleted']);
        $old->refresh();
        $this->assertNotNull($old->retired_at);
        $this->assertFalse($old->is_active);
        $this->assertNull(Table::find($unused->id), 'Sin historial: se borra.');
        $this->assertSame($old->id, Order::find($order['id'])->table->id, 'Los pedidos siguen encontrando su mesa.');
        $this->assertSame(['1'], $this->room->tables()->pluck('name')->all(), 'La nueva usa el número libre.');

        $floor = $this->asWaiter()->getJson('/api/rooms')->json('data.0.tables');
        $this->assertSame([$result['created']['n']], array_column($floor, 'id'), 'La retirada no sale en caja.');
    }

    public function test_reactivate_retired_table_in_a_free_spot_asking_for_a_new_number_if_taken(): void
    {
        $old = Table::factory()->for($this->room)->create(['name' => '1', 'retired_at' => now(), 'is_active' => false, 'pos_x' => 0, 'pos_y' => 0]);
        Table::factory()->for($this->room)->create(['name' => '1', 'pos_x' => 25, 'pos_y' => 25, 'width' => 100, 'height' => 100]);

        $this->assertStringContainsString('ya lo usa otra mesa', $this->message(fn () => $this->service->reactivate($old)));

        $back = $this->service->reactivate($old, '9');
        $this->assertSame('9', $back->name);
        $this->assertNull($back->retired_at);
        $this->assertTrue($back->is_active);
        $this->assertGreaterThanOrEqual(140, $back->pos_x, 'En un hueco libre, no encima de la otra.');
    }
}
