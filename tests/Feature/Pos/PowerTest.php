<?php

namespace Tests\Feature\Pos;

use App\Enums\UserRole;
use App\Events\Pos\EquipmentPowerOff;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\Updates\PowerService;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;

/**
 * «Apagar TPV» / «Reiniciar TPV»: solo desde la caja del propio equipo (Host localhost y la
 * conexión desde el anfitrión), encargado o con su PIN, nunca con una actualización en marcha.
 */
class PowerTest extends PosTestCase
{
    private string $requests;

    private string $state;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();
        $base = storage_path('framework/testing/energia-'.uniqid());
        $this->requests = "{$base}/peticiones";
        $this->state = "{$base}/estado";
        File::ensureDirectoryExists($this->state);
        config(['tpv.updates.requests_dir' => $this->requests, 'tpv.updates.state_dir' => $this->state, 'tpv.host_gateway' => '172.19.0.1']);
        $this->manager = User::factory()->role(UserRole::Manager)->withPin('5678')->create(['name' => 'Marta']);
        Event::fake([EquipmentPowerOff::class]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(dirname($this->requests));
        parent::tearDown();
    }

    /** Petición como la del kiosco del propio equipo (o desde otra IP / otro Host). */
    private function power(User $user, array $payload = ['accion' => 'apagar'], string $host = 'localhost', string $ip = '172.19.0.1')
    {
        return $this->asPos($user)->withServerVariables(['REMOTE_ADDR' => $ip])->postJson("http://{$host}/api/equipo/energia", $payload);
    }

    public function test_from_the_equipment_the_request_is_left_for_the_host(): void
    {
        $this->power($this->manager)->assertOk()->assertJson(['data' => ['accion' => 'apagar']]);

        $order = json_decode(File::get("{$this->requests}/energia.json"), true);
        $this->assertSame('apagar', $order['accion']);
        $this->assertSame('Marta', $order['por']);
        $log = AuditLog::query()->where('action', 'equipo.apagar')->sole();
        $this->assertSame($this->manager->id, $log->user_id);
        Event::assertDispatched(EquipmentPowerOff::class, fn ($e) => $e->accion === 'apagar' && $e->broadcastAs() === 'equipo.apagando');

        $this->power($this->manager, ['accion' => 'reiniciar'])->assertOk();
        $this->assertTrue(AuditLog::query()->where('action', 'tpv.reiniciar')->exists());
    }

    public function test_rejected_from_a_mobile_or_the_network(): void
    {
        // Un móvil por la IP del TPV.
        $this->power($this->manager, host: '192.168.1.36', ip: '192.168.1.50')->assertForbidden();
        // Un móvil que falsea «Host: localhost»: la conexión no viene del propio equipo.
        $this->power($this->manager, host: 'localhost', ip: '192.168.1.50')->assertForbidden();
        // Por Tailscale.
        $this->power($this->manager, host: '100.65.142.57', ip: '100.70.1.2')->assertForbidden();

        $this->assertFileDoesNotExist("{$this->requests}/energia.json");
        Event::assertNotDispatched(EquipmentPowerOff::class);
    }

    public function test_a_waiter_needs_the_manager_authorization(): void
    {
        $this->power($this->waiter)->assertForbidden()->assertJson(['code' => 'authorization_required', 'action' => 'apagar_equipo']);
        $this->assertFileDoesNotExist("{$this->requests}/energia.json");
    }

    public function test_rejected_while_an_update_is_running(): void
    {
        File::put("{$this->state}/en-curso.json", json_encode(['version' => '1.1.2', 'fase' => 'migraciones']));

        $this->power($this->manager)->assertStatus(409)->assertJson(['message' => 'Hay una actualización en marcha; espera a que termine.']);
        $this->assertFileDoesNotExist("{$this->requests}/energia.json");
    }

    public function test_rejected_while_a_backup_is_being_restored(): void
    {
        File::put("{$this->state}/restaurando", '');

        foreach (['apagar', 'reiniciar'] as $action) {
            $this->power($this->manager, ['accion' => $action])->assertStatus(409)->assertJson(['message' => 'Hay una restauración de copia en marcha; espera a que termine.']);
        }
        $this->assertFileDoesNotExist("{$this->requests}/energia.json");
    }

    /** Antes de apagar o reiniciar: todas las sesiones de la TPV cerradas en el servidor. */
    public function test_every_pos_session_is_closed_before_powering_off_or_restarting(): void
    {
        $origin = fn () => $this->withHeader('Origin', 'http://localhost');
        foreach (['apagar', 'reiniciar'] as $action) {
            $this->app['auth']->forgetGuards();
            $origin()->postJson('/api/login-pin', ['user_id' => $this->manager->id, 'pin' => '5678'])->assertOk();
            $this->app['auth']->forgetGuards();
            $origin()->getJson('/api/me')->assertOk();

            $this->app['auth']->forgetGuards();
            $origin()->withServerVariables(['REMOTE_ADDR' => '172.19.0.1'])->postJson('http://localhost/api/equipo/energia', ['accion' => $action])->assertOk();
            $this->app['auth']->forgetGuards();
            $origin()->getJson('/api/me')->assertUnauthorized();
        }
    }

    public function test_it_still_works_when_the_realtime_server_is_down(): void
    {
        Event::swap(Event::getFacadeRoot()->dispatcher);   // eventos de verdad
        Event::listen(EquipmentPowerOff::class, fn () => throw new \RuntimeException('Reverb no responde'));
        app(PowerService::class)->request('reiniciar', $this->manager, $this->manager);

        $this->assertFileExists("{$this->requests}/energia.json");
    }

    public function test_status_tells_open_cash_and_orders_and_whether_it_is_the_equipment(): void
    {
        $this->openCash();
        $this->openTable();

        $local = $this->asPos($this->manager)->withServerVariables(['REMOTE_ADDR' => '172.19.0.1'])->getJson('http://localhost/api/equipo/energia')->json('data');
        $this->assertSame(['cash_open' => true, 'open_orders' => 1, 'update_in_progress' => false, 'restore_in_progress' => false, 'local' => true], $local);

        $mobile = $this->asPos($this->manager)->withServerVariables(['REMOTE_ADDR' => '192.168.1.50'])->getJson('http://192.168.1.36/api/equipo/energia')->json('data');
        $this->assertFalse($mobile['local']);
    }
}
