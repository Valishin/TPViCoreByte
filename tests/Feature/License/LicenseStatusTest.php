<?php

namespace Tests\Feature\License;

use App\Enums\UserRole;
use App\Models\LicenseState;
use App\Models\User;
use App\Services\License\InvalidLicense;
use App\Services\License\LicenseSigner;
use App\Services\License\LicenseStatus;
use App\Services\License\SignedLicense;
use App\Support\EquipmentId;
use Illuminate\Support\Facades\Http;

/** Licencia firmada y estados que se calculan con ella (fase L3: se avisa, nunca se bloquea). */
class LicenseStatusTest extends LicenseTestCase
{
    public function test_only_a_signed_license_for_this_equipment_is_accepted(): void
    {
        $keys = config('licencia.keys');
        $good = $this->license();
        $this->assertSame(5, SignedLicense::verify($good, $keys, EquipmentId::get())->serie());

        [$prefix, $data, $sig] = explode('.', $good);
        $changed = 'L1.'.SignedLicense::b64encode(str_replace('"activa"', '"bloqueada"', (string) base64_decode(strtr($data, '-_', '+/')))).'.'.$sig;
        $other = LicenseSigner::keypair();
        $cases = [
            'firma' => $changed,
            'clave' => $this->license(['_key' => $other['secret']]),
            'equipo' => $this->license(['equipo' => 'tpv-otroequipo00']),
            'formato' => 'L1.abc',
        ];
        foreach ($cases as $reason => $text) {
            try {
                SignedLicense::verify($text, $keys, EquipmentId::get());
                $this->fail("Aceptada una licencia mala ({$reason})");
            } catch (InvalidLicense $e) {
                $this->assertSame($reason === 'clave' ? 'firma' : $reason, $e->reason, $reason);
            }
        }
        try {
            SignedLicense::verify($this->license(['kid' => 'otra']), $keys, EquipmentId::get());
            $this->fail('Aceptada con un kid desconocido');
        } catch (InvalidLicense $e) {
            $this->assertSame('clave', $e->reason);
        }
    }

    public function test_states_over_time_without_connection(): void
    {
        $this->activated($this->license());
        $this->assertSame('activa', LicenseStatus::summary()['state']);
        $this->assertSame([], LicenseStatus::notices());

        $this->travel(3)->days();
        $this->travel(1)->minutes();
        $s = LicenseStatus::summary();
        $this->assertSame('sin_conexion', $s['state']);
        $this->assertFalse($s['would_block']);
        $this->assertStringContainsString('Conecta el equipo a internet antes del', LicenseStatus::notices()[0]['text']);

        $this->travel(11)->days();
        $s = LicenseStatus::summary();
        $this->assertSame('caducada', $s['state']);
        $this->assertTrue($s['would_block']);
        $this->assertFalse($s['blocks']);
        $this->assertStringContainsString('modo observar', LicenseStatus::notices()[0]['text']);
    }

    public function test_payment_warning_and_blocked_come_from_the_panel(): void
    {
        $this->activated($this->license(['estado' => 'aviso_impago', 'mensaje' => 'Tienes 2 recibos pendientes.']));
        $this->assertSame('aviso_impago', LicenseStatus::summary()['state']);
        $this->assertSame('Aviso de iCOREBYTE: Tienes 2 recibos pendientes.', LicenseStatus::notices()[0]['text']);

        $this->activated($this->license(['estado' => 'bloqueada', 'mensaje' => 'Impago']));
        $this->assertSame('bloqueada', LicenseStatus::summary()['state']);
        $this->assertStringStartsWith('Licencia bloqueada por iCOREBYTE: Impago.', LicenseStatus::notices()[0]['text']);
    }

    public function test_observe_mode_never_blocks_the_till(): void
    {
        $this->activated($this->license(['estado' => 'bloqueada', 'modo' => 'aplicar']));
        $this->travel(30)->days();
        $this->assertTrue(LicenseStatus::summary()['would_block']);

        $manager = User::factory()->role(UserRole::Manager)->withPin('1234')->create();
        $this->asPos($manager)->postJson('/api/cash-session/open', ['opening_float' => 15000])->assertSuccessful();
    }

    public function test_setting_the_clock_back_does_not_give_extra_days(): void
    {
        $this->activated($this->license(), ['last_local_seen' => now()->addDays(20)]);
        $this->assertSame('caducada', LicenseStatus::summary()['state']);
    }

    public function test_without_activation_seven_provisional_days(): void
    {
        $this->artisan('tpv:licencia:renovar')->assertSuccessful();
        $s = LicenseStatus::summary();
        $this->assertSame('sin_activar', $s['state']);
        $this->assertSame(now()->addDays(7)->toDateString(), $s['provisional_until']->toDateString());
        $this->assertStringContainsString('Quedan 7 días provisionales', LicenseStatus::notices()[0]['text']);

        $this->travel(7)->days();
        $this->assertSame('provisional_vencida', LicenseStatus::summary()['state']);
        Http::assertNothingSent();
    }

    public function test_disabled_does_nothing(): void
    {
        config(['licencia.mode' => 'no']);
        Http::fake();
        $this->artisan('tpv:licencia:renovar --ahora')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame(0, LicenseState::query()->count());
        $this->assertSame('desactivado', LicenseStatus::summary()['state']);
        $this->assertSame([], LicenseStatus::notices());
    }

    public function test_in_the_till_only_managers_see_it_while_observing(): void
    {
        $this->activated($this->license(['estado' => 'aviso_impago', 'mensaje' => 'Recibo pendiente']));
        $this->asWaiter()->getJson('/api/licencia')->assertOk()->assertExactJson(['notices' => []]);
        $manager = User::factory()->role(UserRole::Manager)->withPin('1234')->create();
        $this->asPos($manager)->getJson('/api/licencia')->assertOk()->assertJsonPath('notices.0.text', 'Aviso de iCOREBYTE: Recibo pendiente');
        $courier = User::factory()->role(UserRole::Courier)->withPin('4321')->create();
        $this->asPos($courier)->getJson('/api/licencia')->assertForbidden();
    }
}
