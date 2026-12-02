<?php

namespace Tests\Feature\Pos;

use App\Enums\CashSessionStatus;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\Order;
use App\Models\Table;
use App\Models\User;
use App\Services\Updates\UpdateStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

/**
 * Actualización pendiente «al cerrar caja»: solo tras un cierre Z posterior a dejarla,
 * a los 60 s (o con «Instalar ahora»), sin pedidos abiertos; «Posponer» (encargado) y
 * «Cancelar pedidos vacíos y actualizar». Lo pregunta tpv-vigilante con tpv:vigilar.
 */
class UpdateAfterCloseTest extends PosTestCase
{
    private string $state;

    private string $requests;

    protected function setUp(): void
    {
        parent::setUp();
        $base = storage_path('framework/testing/actualizacion-'.uniqid());
        $this->state = "{$base}/estado";
        $this->requests = "{$base}/peticiones";
        File::ensureDirectoryExists($this->state);
        File::ensureDirectoryExists($this->requests);
        config(['tpv.updates.state_dir' => $this->state, 'tpv.updates.requests_dir' => $this->requests]);
        Carbon::setTestNow('2026-12-02 23:30:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->state));
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function pending(string $desde = '2026-12-02 12:00:00', string $estado = 'pendiente'): void
    {
        File::put("{$this->state}/pendiente.json", json_encode([
            'version' => '1.3.0', 'release' => '/opt/tpv/releases/1.3.0', 'sha256' => 'x',
            'depositada' => Carbon::parse($desde)->toIso8601String(), 'desde' => Carbon::parse($desde)->toIso8601String(),
            'intentos' => 0, 'estado' => $estado, 'motivo' => '',
        ]));
    }

    private function closeZ(string $at = '2026-12-02 23:30:00'): CashSession
    {
        return CashSession::factory()->create(['status' => CashSessionStatus::Closed, 'closed_at' => Carbon::parse($at)]);
    }

    private function decide(): array
    {
        return app(UpdateStatus::class)->decide();
    }

    public function test_nothing_without_pending_or_before_a_z_close_after_it(): void
    {
        $this->assertSame('nada', $this->decide()[0]);

        $this->closeZ('2026-12-02 03:00:00');     // cierre de ANTES de dejar la pendiente
        $this->pending('2026-12-02 12:00:00');
        Carbon::setTestNow('2026-12-02 12:05:00');
        $this->assertSame('nada', $this->decide()[0], 'Espera al próximo cierre Z, aunque la caja ya esté cerrada.');
        $this->artisan('tpv:vigilar')->expectsOutput('nada')->assertSuccessful();
    }

    public function test_installs_60_seconds_after_the_z_close(): void
    {
        $this->pending();
        $this->closeZ('2026-12-02 23:30:00');

        Carbon::setTestNow('2026-12-02 23:30:30');
        $this->assertSame('nada', $this->decide()[0], 'Cuenta atrás del aviso.');
        $screen = $this->asWaiter()->getJson('/api/actualizacion')->assertOk()->json('data');
        $this->assertTrue($screen['due']);
        $this->assertSame(30, $screen['seconds_left']);
        $this->assertSame('1.3.0', $screen['pending']['version']);

        Carbon::setTestNow('2026-12-02 23:31:01');
        $this->assertSame(['instalar', 'cierre Z'], $this->decide());
        $this->artisan('tpv:vigilar')->expectsOutput("instalar\tcierre Z")->assertSuccessful();
    }

    public function test_install_now_skips_the_countdown(): void
    {
        $this->pending();
        $this->closeZ();
        Carbon::setTestNow('2026-12-02 23:30:10');

        $this->asWaiter()->postJson('/api/actualizacion/instalar')->assertOk();

        $this->assertSame('instalar', $this->decide()[0]);
        $this->assertFileDoesNotExist("{$this->requests}/instalar.json", 'La petición se consume.');
        $this->assertTrue(AuditLog::query()->where('action', 'actualizacion.instalar_ahora')->exists());
    }

    public function test_orders_with_lines_postpone_to_the_next_close_and_are_never_cancelled(): void
    {
        $this->pending();
        $table = Table::factory()->create(['name' => '4']);
        $order = $this->openTable($table);
        $this->addLine($order['id'], ['product_id' => $this->product('Caña', 250)->id])->assertCreated();
        $this->closeZ();
        Carbon::setTestNow('2026-12-02 23:31:05');

        [$action, $reason] = $this->decide();
        $this->assertSame('pospuesta', $action);
        $this->assertStringContainsString('1 pedido(s) abierto(s) con productos (Mesa 4', $reason);

        $this->asWaiter()->postJson('/api/actualizacion/instalar', ['cancelar_vacios' => true])->assertOk();
        $this->assertSame(OrderStatus::Open, Order::find($order['id'])->status, 'Con productos, nunca se cancela.');
    }

    public function test_cancel_empty_orders_and_update(): void
    {
        $this->pending();
        $table = Table::factory()->create(['name' => '7']);
        $empty = $this->openTable($table);                                            // mesa sin nada
        $quick = $this->asWaiter()->postJson('/api/quick-sale')->assertCreated()->json('data');   // venta rápida vacía
        $this->closeZ();
        Carbon::setTestNow('2026-12-02 23:30:20');

        $blockers = $this->asWaiter()->getJson('/api/actualizacion')->json('data.blockers');
        $this->assertSame(2, $blockers['empty']);
        $this->assertSame([], $blockers['with_lines']);

        $res = $this->asWaiter()->postJson('/api/actualizacion/instalar', ['cancelar_vacios' => true])->assertOk()->json('data');
        $this->assertSame(2, $res['vacios_cancelados']);
        foreach ([$empty['id'], $quick['id']] as $id) {
            $o = Order::find($id);
            $this->assertSame(OrderStatus::Cancelled, $o->status);
            $this->assertSame('Vacío: cancelado para actualizar', $o->cancel_reason);
        }
        $this->assertSame('libre', $table->fresh()->status->value, 'La mesa queda libre (OrderService).');
        $this->assertSame(2, AuditLog::query()->where('action', 'actualizacion.pedido_vacio_cancelado')->count());
        $this->assertSame('instalar', $this->decide()[0]);
    }

    public function test_postpone_until_next_close_only_manager_or_with_authorization(): void
    {
        $this->pending();
        $close = $this->closeZ();
        Carbon::setTestNow('2026-12-02 23:30:15');

        $this->asWaiter()->postJson('/api/actualizacion/posponer')->assertStatus(403);

        $manager = User::factory()->role(UserRole::Manager)->withPin('5678')->create(['name' => 'Marta']);
        $this->asPos($manager)->postJson('/api/actualizacion/posponer')->assertOk();
        [$action, $reason] = $this->decide();
        $this->assertSame('pospuesta', $action);
        $this->assertSame('pospuesta por Marta hasta el próximo cierre', $reason);
        $this->assertTrue(AuditLog::query()->where('action', 'actualizacion.posponer')->where('subject_id', $close->id)->exists());
    }

    public function test_failed_or_reopened_cash_does_nothing(): void
    {
        $this->pending(estado: 'fallida');
        $this->closeZ();
        Carbon::setTestNow('2026-12-02 23:40:00');
        $this->assertSame('nada', $this->decide()[0], 'Fallida: hasta desplegarla otra vez.');

        $this->pending();
        $this->openCash();
        $this->assertSame('nada', $this->decide()[0], 'Caja abierta otra vez: al próximo cierre.');
    }

    public function test_status_command_for_tpv_estado(): void
    {
        $this->pending();
        Artisan::call('tpv:estado', ['--json' => true]);
        $json = json_decode(trim(Artisan::output()), true);
        $this->assertSame('1.3.0', $json['pendiente']['version']);
        $this->assertFalse($json['caja_abierta']);
        $this->assertArrayHasKey('ultima_copia', $json);
    }
}
