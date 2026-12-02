<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\LanAddress;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** IP local real del equipo (la calcula tpv-red): aviso «Móviles» de la caja y aviso de /admin si cambia. */
class LanAddressTest extends TestCase
{
    use RefreshDatabase;

    private string $state;

    protected function setUp(): void
    {
        parent::setUp();
        $this->state = sys_get_temp_dir().'/tpv-red-'.uniqid();
        File::ensureDirectoryExists($this->state);
        config(['tpv.updates.state_dir' => $this->state, 'app.lan_ip' => '192.168.1.60']);   // la guardada al instalar
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->state);
        parent::tearDown();
    }

    private function red(string $ip, string $before = '', string $changed = ''): void
    {
        File::put("{$this->state}/red.json", json_encode(['ip' => $ip, 'interfaz' => 'enp1s0', 'actualizado' => now()->toIso8601String(), 'anterior' => $before, 'cambiada' => $changed]));
    }

    public function test_the_mobiles_notice_uses_the_real_ip_not_the_one_saved_at_install(): void
    {
        $this->red('192.168.1.36');

        // La caja entra por localhost: antes salía la de la instalación (.60).
        $this->getJson('http://localhost/api/network')->assertOk()->assertExactJson(['ip' => '192.168.1.36']);
        $this->getJson('http://192.168.1.60/api/network')->assertExactJson(['ip' => '192.168.1.36'], 'Aunque se entre por la vieja.');
    }

    public function test_changes_are_picked_up_without_restarting(): void
    {
        $this->red('192.168.1.36');
        $this->getJson('/api/network')->assertExactJson(['ip' => '192.168.1.36']);
        $this->red('192.168.1.40', '192.168.1.36', now()->toIso8601String());
        $this->getJson('/api/network')->assertExactJson(['ip' => '192.168.1.40']);
    }

    public function test_without_the_equipment_file_falls_back_as_before(): void
    {
        $this->getJson('http://localhost/api/network')->assertExactJson(['ip' => '192.168.1.60']);
    }

    public function test_admin_warns_when_the_ip_changed_until_acknowledged(): void
    {
        $this->red('192.168.1.36', '192.168.1.60', '2026-12-02T18:00:00+01:00');
        Filament::setCurrentPanel('admin');
        $admin = User::factory()->role(UserRole::Admin)->create();
        $this->createSettings();

        $this->actingAs($admin, 'web')->get('/admin')->assertOk()
            ->assertSee('Los móviles deben usar la nueva dirección http://192.168.1.36')
            ->assertSee('antes http://192.168.1.60')
            ->assertSee('reserva la IP del equipo en el router');

        $this->actingAs($admin, 'web')->post(route('admin.network.ack'))->assertRedirect();
        $this->assertNull(LanAddress::changeWarning());
        $this->actingAs($admin, 'web')->get('/admin')->assertDontSee('Los móviles deben usar la nueva dirección');

        // Si vuelve a cambiar, vuelve a avisar.
        $this->red('192.168.1.41', '192.168.1.36', now()->toIso8601String());
        $this->assertStringContainsString('http://192.168.1.41', LanAddress::changeWarning());
    }

    public function test_no_warning_without_a_change(): void
    {
        $this->red('192.168.1.36');
        $this->assertNull(LanAddress::changeWarning());
    }
}
