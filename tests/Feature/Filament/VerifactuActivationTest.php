<?php

namespace Tests\Feature\Filament;

use App\Filament\Pages\SetupWizard;
use App\Filament\Pages\Verifactu;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Verifactu\ActivationDate;
use App\Services\Verifactu\CertificateStore;
use App\Services\Verifactu\EmissionGuard;
use App\Services\Verifactu\Verifactu as VerifactuState;
use App\Support\SetupProgress;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\Feature\Verifactu\CertificateTest;

/** Fecha de activación (solo la pone el productor), entorno según la instalación y paso a la 1.1.5. */
class VerifactuActivationTest extends FilamentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['tpv.install_mode' => 'cliente']);
        Setting::current()->update(['tax_id' => 'B12345674', 'legal_name' => 'Bella Napoli SL']);
        $this->travelTo(Carbon::parse('2026-11-02 10:00', 'Europe/Madrid'));
    }

    private function certificate(int $days = 400): void
    {
        app(CertificateStore::class)->import(CertificateTest::p12(['organizationIdentifier' => 'VATES-B12345674'], days: $days), 'secreto');
    }

    /** El admin de un cliente no activa, no renuncia y no elige entorno. */
    public function test_client_admin_cannot_activate_renounce_or_choose_environment(): void
    {
        Livewire::test(Verifactu::class)
            ->assertActionHidden('activate')->assertActionHidden('renounce')
            ->assertSee('Sin fecha de activación')->assertSee('no se puede cambiar aquí')
            ->set('data.verifactu_environment', 'pruebas')->call('save');
        $this->assertSame('produccion', VerifactuState::environment());
        Setting::current()->update(['verifactu_enabled' => true, 'verifactu_started_at' => now()->subDay()]);
        Livewire::test(Verifactu::class)->assertActionHidden('activate')->assertActionHidden('renounce');
    }

    public function test_test_install_activates_against_the_test_environment_only(): void
    {
        config(['tpv.install_mode' => 'pruebas']);
        Livewire::test(Verifactu::class)->callAction('activate')->assertNotified('VERI*FACTU activado en pruebas');
        $this->assertTrue(VerifactuState::active());
        $this->assertSame('pruebas', VerifactuState::environment());
        $this->assertSame('pruebas', Setting::current()->verifactu_environment);
        $this->assertFalse(SetupProgress::steps()['verifactu']['complete']);   // falta el certificado
        $this->certificate();
        $this->assertTrue(SetupProgress::steps()['verifactu']['complete']);
    }

    public function test_the_date_command_sets_changes_and_removes_the_date(): void
    {
        $this->artisan('tpv:verifactu:fecha')->expectsOutputToContain('no tiene fecha de activación')->assertSuccessful();
        $this->artisan('tpv:verifactu:fecha', ['fecha' => '2028-05-02'])->expectsOutputToContain('se activará el 02/05/2028')->assertSuccessful();
        $s = Setting::current();
        $this->assertSame('2028-05-02 00:00', $s->verifactu_started_at->timezone('Europe/Madrid')->format('Y-m-d H:i'));
        $this->assertFalse(VerifactuState::active($s));
        $this->assertStringContainsString('Se activará automáticamente el 02/05/2028', SetupWizard::verifactuText());
        $this->assertStringContainsString('antes del 02/05/2028', SetupWizard::certificateText());

        $this->artisan('tpv:verifactu:fecha', ['fecha' => 'ninguna'])->assertSuccessful();
        $this->assertFalse((bool) Setting::current()->verifactu_enabled);
        $this->assertSame([['fecha' => null], ['fecha' => '02/05/2028 00:00']],
            AuditLog::query()->where('action', ActivationDate::AUDIT)->orderBy('id')->get()->pluck('old_values')->all());

        foreach (['2028-02-30', '02/05/2028', '2026-11-01'] as $bad) {
            $this->artisan('tpv:verifactu:fecha', ['fecha' => $bad])->assertFailed();
        }
        $this->assertNull(Setting::current()->verifactu_started_at);
    }

    public function test_once_active_the_date_cannot_be_changed_or_removed(): void
    {
        $this->artisan('tpv:verifactu:fecha', ['fecha' => '2026-11-02'])->expectsOutputToContain('activo desde')->assertSuccessful();   // hoy
        $this->assertTrue(VerifactuState::active());
        foreach (['ninguna', '2030-01-01'] as $change) {
            $this->artisan('tpv:verifactu:fecha', ['fecha' => $change])->expectsOutputToContain('no se puede cambiar ni quitar')->assertFailed();
        }
        $this->assertTrue(VerifactuState::active());
    }

    public function test_the_date_needs_the_fiscal_data_and_is_refused_in_demo(): void
    {
        Setting::current()->update(['tax_id' => 'PENDIENTE']);
        $this->artisan('tpv:verifactu:fecha', ['fecha' => '2028-05-02'])->expectsOutputToContain('Faltan datos fiscales')->assertFailed();
        config(['tpv.install_mode' => 'demo']);
        $this->artisan('tpv:verifactu:fecha', ['fecha' => '2028-05-02'])->expectsOutputToContain('demostración')->assertFailed();
    }

    /** Actualización a la 1.1.5: $before es el ajuste con el que llega el equipo. */
    private function upgrade(array $before): Setting
    {
        $migration = require database_path('migrations/2026_12_03_000001_verifactu_without_legal_dates.php');
        $migration->down();
        Setting::current()->update($before);
        $migration->up();

        return Setting::current();
    }

    public function test_upgrade_cancels_activations_scheduled_for_the_old_dates(): void
    {
        foreach (['2027-01-01', '2027-07-01'] as $i => $old) {
            $s = $this->upgrade(['verifactu_enabled' => true, 'verifactu_environment' => 'produccion', 'verifactu_started_at' => Carbon::parse($old, 'Europe/Madrid')]);
            $this->assertFalse((bool) $s->verifactu_enabled);
            $this->assertNull($s->verifactu_started_at);
            $logs = AuditLog::query()->where('action', 'verifactu.programacion_anulada')->orderBy('id')->get();
            $this->assertCount($i + 1, $logs);
            $this->assertStringStartsWith($old, $logs->last()->old_values['verifactu_started_at']);
        }
    }

    public function test_upgrade_keeps_production_active_and_stops_a_client_active_in_the_test_environment(): void
    {
        $active = ['verifactu_enabled' => true, 'verifactu_started_at' => now()->subDay()];
        $this->assertTrue((bool) $this->upgrade($active + ['verifactu_environment' => 'produccion'])->verifactu_enabled);
        $this->assertSame(0, AuditLog::query()->where('action', 'like', 'verifactu.%')->count());

        $this->assertFalse((bool) $this->upgrade($active + ['verifactu_environment' => 'pruebas'])->verifactu_enabled);
        $this->assertSame(1, AuditLog::query()->where('action', 'verifactu.pruebas_desactivado')->count());
    }

    public function test_certificate_can_be_uploaded_later_and_shows_holder_nif_and_expiry(): void
    {
        $this->assertStringStartsWith('Sin certificado', SetupWizard::certificateText());
        $this->certificate(days: 200);
        $text = SetupWizard::certificateText();
        $this->assertStringContainsString('NIF B12345674', $text);
        // El certificado de prueba lo genera OpenSSL con la fecha REAL (no la del travelTo del setUp):
        // se compara con su caducidad guardada, que es la que enseña el texto.
        $validTo = Setting::current()->verifactu_certificate_valid_to;
        $this->assertEqualsWithDelta(200, Carbon::now()->toImmutable()->setTimestamp(time())->diffInDays($validTo), 1);
        $this->assertStringContainsString('válido hasta el '.$validTo->timezone('Europe/Madrid')->format('d/m/Y'), $text);
    }

    public function test_demo_cannot_activate(): void
    {
        config(['tpv.install_mode' => 'demo']);
        Livewire::test(Verifactu::class)->assertActionHidden('activate')->assertSee('Apagado (demo)');
        $this->assertNull(EmissionGuard::blocker());
    }
}
