<?php

namespace Tests\Feature\License;

use App\Enums\UserRole;
use App\Filament\Pages\License;
use App\Models\AuditLog;
use App\Models\LicenseState;
use App\Models\User;
use App\Services\License\LicenseRenewer;
use App\Services\License\LicenseStatus;
use App\Support\EquipmentId;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

/** Activación y renovación con icorebyte.com (docs/licencias-icorebyte.md §5), con Http::fake. */
class LicenseRenewalTest extends LicenseTestCase
{
    private function server(int $serie = 6, array $over = []): void
    {
        Http::fake(['licencias.test/api/tpv/v1/renovar' => Http::response([
            'licencia' => $this->license(['serie' => $serie] + $over), 'ahora' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ])]);
    }

    public function test_renews_when_due_with_the_contract_payload(): void
    {
        $state = $this->activated($this->license(), ['next_attempt_at' => now()->subMinute()]);
        $this->server(6, ['estado' => 'aviso_impago', 'mensaje' => 'Pendiente']);

        $this->assertSame('renovada', app(LicenseRenewer::class)->tick());
        Http::assertSent(function (Request $r) {
            return $r->url() === 'https://licencias.test/api/tpv/v1/renovar' && $r->hasHeader('Authorization', 'Bearer token-del-equipo')
                && $r['equipo_id'] === EquipmentId::get() && preg_match('/^[0-9a-f]{64}$/', $r['huella']) && $r['serie'] === 5
                && $r['codigos_usados'] === [] && $r['estado_local'] === 'activa' && isset($r['version'], $r['hora_equipo']);
        });
        $state->refresh();
        $this->assertSame(6, $state->serie);
        $this->assertSame('aviso_impago', LicenseStatus::summary()['state']);
        $this->assertTrue($state->next_attempt_at->between(now()->addMinutes(191), now()->addMinutes(289)));
    }

    public function test_does_not_call_until_due_unless_forced(): void
    {
        $this->activated($this->license());
        $this->server();
        $this->assertSame('espera', app(LicenseRenewer::class)->tick());
        Http::assertNothingSent();
        $this->artisan('tpv:licencia:renovar --ahora')->expectsOutputToContain('Resultado: renovada')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_without_connection_keeps_the_license_and_retries(): void
    {
        $this->activated($this->license(), ['next_attempt_at' => now()->subMinute()]);
        Http::fake(['*' => Http::response('', 503)]);

        $this->assertSame('sin_conexion', app(LicenseRenewer::class)->tick());
        $state = LicenseState::current();
        $this->assertSame(1, $state->failures);
        $this->assertTrue($state->next_attempt_at->equalTo(now()->addMinutes(15)->startOfSecond()) || $state->next_attempt_at->diffInSeconds(now()->addMinutes(15)) < 2);
        $this->assertSame('activa', LicenseStatus::summary()['state']);

        $this->travel(16)->minutes();
        app(LicenseRenewer::class)->tick();
        $this->assertSame(2, LicenseState::current()->failures);
        $this->assertLessThan(2, LicenseState::current()->next_attempt_at->diffInSeconds(now()->addHour()));
    }

    public function test_unknown_token_older_or_forged_licenses_are_not_stored(): void
    {
        $state = $this->activated($this->license(), ['next_attempt_at' => now()->subMinute()]);
        $now = now()->utc()->format('Y-m-d\TH:i:s\Z');
        Http::fakeSequence()
            ->push(['error' => 'token_no_valido', 'mensaje' => 'Equipo no reconocido'], 401)
            ->push(['licencia' => $this->license(['serie' => 4]), 'ahora' => $now])
            ->push(['licencia' => $this->license(['serie' => 9, 'equipo' => 'tpv-otroequipo00']), 'ahora' => $now]);
        $this->assertSame('token_no_valido', app(LicenseRenewer::class)->tick(true));
        $this->assertStringContainsString('Licencia no reconocida por iCOREBYTE', collect(LicenseStatus::notices())->pluck('text')->implode(' '));
        $this->assertSame('licencia_no_valida', app(LicenseRenewer::class)->tick(true), 'serie más baja');
        $this->assertSame('licencia_no_valida', app(LicenseRenewer::class)->tick(true), 'de otro equipo');
        $this->assertSame(5, $state->refresh()->serie);
    }

    public function test_clock_going_back_is_recorded_and_reported(): void
    {
        $this->activated($this->license(), ['last_local_seen' => now()->addHour(), 'next_attempt_at' => now()->subMinute()]);
        $this->server();
        app(LicenseRenewer::class)->tick();
        Http::assertSent(fn (Request $r) => $r['avisos'] === ['reloj_atras']);
        $this->assertSame(1, AuditLog::query()->where('action', LicenseRenewer::AUDIT_CLOCK)->count());
        $this->assertNull(LicenseState::current()->pending_warnings);
        $this->assertStringContainsString('reloj del equipo fue hacia atrás', collect(LicenseStatus::notices())->pluck('text')->implode(' '));
    }

    public function test_activation_stores_the_token_encrypted(): void
    {
        Http::fakeSequence()->push([
            'token' => 'token-nuevo-de-43-caracteres', 'secreto' => base64_encode(str_repeat('k', 32)),
            'licencia' => $this->license(['serie' => 1]), 'ahora' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
        ])->push(['error' => 'codigo_no_valido', 'mensaje' => 'Código caducado'], 422);
        $this->artisan('tpv:licencia:activar', ['codigo' => 'abcd-efgh-jkmn'])->expectsOutputToContain('Licencia activada')->assertSuccessful();
        Http::assertSent(fn (Request $r) => $r['codigo'] === 'ABCD-EFGH-JKMN' && $r['equipo_id'] === EquipmentId::get());

        $state = LicenseState::current();
        $this->assertSame('token-nuevo-de-43-caracteres', $state->token);
        $raw = DB::table('license_state')->first();
        $this->assertStringNotContainsString('token-nuevo', (string) $raw->token);
        $this->assertSame('activa', LicenseStatus::summary()['state']);
        $this->assertSame(1, AuditLog::query()->where('action', LicenseRenewer::AUDIT_ACTIVATED)->count());

        $this->artisan('tpv:licencia:activar', ['codigo' => 'ZZZZ-ZZZZ-ZZZZ'])->expectsOutputToContain('Código caducado')->assertFailed();
    }

    public function test_admin_page_shows_the_state_and_activates(): void
    {
        $admin = User::factory()->role(UserRole::Admin)->create();
        $this->actingAs($admin, 'web');
        Livewire::test(License::class)->assertOk()->assertSee('Sin activar (provisional)')->assertSee(EquipmentId::get());

        Http::fake(['*' => Http::response(['token' => 't', 'secreto' => base64_encode(str_repeat('k', 32)),
            'licencia' => $this->license(['serie' => 1]), 'ahora' => now()->utc()->format('Y-m-d\TH:i:s\Z')])]);
        Livewire::test(License::class)->callAction('activate', ['code' => 'ABCD-EFGH-JKMN'])->assertHasNoActionErrors();
        Livewire::test(License::class)->assertSee('Activa')->assertSee('Carnicería Pepe');

        $manager = User::factory()->role(UserRole::Manager)->create();
        $this->actingAs($manager, 'web');
        $this->assertFalse(License::canAccess());
        config(['licencia.mode' => 'no']);
        $this->actingAs($admin, 'web');
        $this->assertFalse(License::canAccess());
    }
}
