<?php

namespace Tests\Feature\License;

use App\Services\License\LicenseKeys;
use App\Services\License\LicenseRenewer;
use App\Services\License\LicenseServerError;
use App\Services\License\LicenseStatus;
use App\Services\License\SimulatedLicenseServer;
use Illuminate\Support\Facades\Http;

/** Servidor de licencias simulado (TPV_LICENCIA_URL=simulada): para probar sin icorebyte.com. */
class SimulatedLicenseServerTest extends LicenseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        SimulatedLicenseServer::reset();
        config(['licencia.url' => 'simulada', 'tpv.install_mode' => 'pruebas']);
        Http::fake();
    }

    protected function tearDown(): void
    {
        SimulatedLicenseServer::reset();
        parent::tearDown();
    }

    public function test_full_cycle_driven_from_the_command(): void
    {
        $this->artisan('tpv:licencia:activar', ['codigo' => SimulatedLicenseServer::sampleCode()])->assertSuccessful();
        $this->assertSame('activa', LicenseStatus::summary()['state']);

        $this->artisan('tpv:licencia:simulada', ['accion' => 'estado', 'valor' => 'aviso_impago', '--mensaje' => 'Recibo de noviembre'])->assertSuccessful();
        $this->artisan('tpv:licencia:renovar --ahora')->assertSuccessful();
        $this->assertSame('aviso_impago', LicenseStatus::summary()['state']);
        $this->assertSame(2, LicenseStatus::summary()['license']->serie());

        $this->artisan('tpv:licencia:simulada', ['accion' => 'modulos', 'valor' => 'peso'])->assertSuccessful();
        $this->artisan('tpv:licencia:simulada', ['accion' => 'caido', 'valor' => 'si'])->assertSuccessful();
        $this->assertSame('sin_conexion', app(LicenseRenewer::class)->tick(true));
        $this->assertSame('aviso_impago', LicenseStatus::summary()['state'], 'sigue valiendo la última');

        $this->artisan('tpv:licencia:simulada', ['accion' => 'caido', 'valor' => 'no'])->assertSuccessful();
        $this->artisan('tpv:licencia:simulada', ['accion' => 'estado', 'valor' => 'bloqueada'])->assertSuccessful();
        app(LicenseRenewer::class)->tick(true);
        $s = LicenseStatus::summary();
        $this->assertSame('bloqueada', $s['state']);
        $this->assertSame(['peso'], $s['license']->modules());
        Http::assertNothingSent();
    }

    public function test_not_allowed_in_a_client_install(): void
    {
        config(['tpv.install_mode' => 'cliente']);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertFalse(LicenseKeys::simulatedAllowed());
        $this->assertArrayNotHasKey(SimulatedLicenseServer::KID, LicenseKeys::all());
        $this->expectException(LicenseServerError::class);
        app(LicenseRenewer::class)->activate('ABCD-EFGH-JKMN');
    }

    public function test_wrong_codes_and_commands(): void
    {
        $this->artisan('tpv:licencia:activar', ['codigo' => 'corto'])->expectsOutputToContain('no es válido')->assertFailed();
        $this->artisan('tpv:licencia:simulada', ['accion' => 'estado', 'valor' => 'rara'])->assertExitCode(2);
    }
}
