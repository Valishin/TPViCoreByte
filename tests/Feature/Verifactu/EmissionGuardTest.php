<?php

namespace Tests\Feature\Verifactu;

use App\Models\FiscalRecord;
use App\Models\FiscalRecordState;
use App\Models\Setting;
use App\Services\Verifactu\ActivationDate;
use App\Services\Verifactu\CertificateStore;
use App\Services\Verifactu\EmissionGuard;
use App\Services\Verifactu\Verifactu;
use App\Services\Verifactu\VerifactuSender;
use App\Services\Verifactu\VerifactuStatus;
use App\Support\FiscalSetup;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Pos\InvoiceTestCase;

/**
 * Tipo de instalación y bloqueos de emisión (EmissionGuard):
 *  - demo: se vende siempre, sin avisos de VERI*FACTU;
 *  - cliente: sin datos fiscales no se emite. VERI*FACTU nunca lo impide.
 */
class EmissionGuardTest extends InvoiceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['tpv.install_mode' => 'cliente']);   // VERI*FACTU solo en instalaciones reales
        Queue::fake();
        $this->openCash();
    }

    private function asClient(array $settings = []): Setting
    {
        config(['tpv.install_mode' => 'cliente']);
        $s = Setting::current();
        $s->update($settings + ['tax_id' => 'B12345674', 'legal_name' => 'Pizzeria Bella Napoli SL', 'corporate_tax' => false, 'vat_regime_key' => '01']);

        return $s->fresh();
    }

    private function sell()
    {
        return $this->checkout($this->orderWith([[$this->pizza, 1]]), [['method' => 'efectivo', 'amount' => 1000]]);
    }

    private function notices(string $audience): string
    {
        return implode("\n", array_column(VerifactuStatus::notices(audience: $audience), 'text'));
    }

    public function test_demo_sells_with_example_data_and_shows_no_verifactu_notices(): void
    {
        config(['tpv.install_mode' => 'demo']);
        Setting::current()->update(['tax_id' => 'PENDIENTE', 'corporate_tax' => null]);
        $this->travelTo(Carbon::parse('2027-08-01', 'Europe/Madrid'));

        $this->sell()->assertCreated();
        $this->assertNull(EmissionGuard::blocker());
        $this->assertSame('', $this->notices('admin'));
        $this->assertSame('', $this->notices('pos'));
    }

    public function test_client_without_fiscal_data_cannot_issue_and_both_screens_say_why(): void
    {
        $this->asClient(['tax_id' => 'PENDIENTE', 'address' => null, 'corporate_tax' => null]);

        $response = $this->sell()->assertStatus(423)->assertJsonPath('code', 'fiscal_data_required');
        $this->assertStringContainsString('NIF válido, dirección', $response->json('message'));
        $this->assertStringContainsString('Puesta en marcha', $this->notices('pos'));
        $this->assertStringContainsString('faltan los datos fiscales', $this->notices('admin'));

        Setting::current()->update(['tax_id' => 'B12345674', 'address' => 'Carrer Major, 1']);
        $this->assertSame([], FiscalSetup::missing());
        $this->sell()->assertCreated();
    }

    /** Ninguna fecha legal en el código: sin fecha configurada no se activa, ni avisa, ni bloquea, en ningún año. */
    public function test_without_a_configured_date_nothing_happens_ever(): void
    {
        foreach (['2027-01-01 00:00' => true, '2027-07-01 00:00' => false, '2028-10-06 09:00' => null, '2031-03-01 12:00' => true] as $at => $corporateTax) {
            $this->asClient(['corporate_tax' => $corporateTax]);
            $this->travelTo(Carbon::parse($at, 'Europe/Madrid'));
            $this->assertNull(EmissionGuard::blocker());
            $this->assertSame('', $this->notices('admin').$this->notices('pos'));
            $this->sell()->assertCreated();
        }
        $this->assertFalse(Verifactu::active());
        $this->assertSame(0, FiscalRecord::query()->count());
    }

    /** Llega la fecha configurada sin certificado: se activa, se vende, los registros quedan en cola y se avisa. */
    public function test_activation_without_certificate_keeps_selling_and_queues(): void
    {
        $this->asClient();
        $this->travelTo(Carbon::parse('2028-03-01 10:00', 'Europe/Madrid'));
        ActivationDate::set('2028-05-02');
        $this->assertStringContainsString('se activa el 02/05/2028 (faltan 62 días)', $this->notices('admin'));
        $this->assertSame('', $this->notices('pos'));
        $this->travelTo(Carbon::parse('2028-04-20 10:00', 'Europe/Madrid'));
        $this->assertStringContainsString('faltan 12 días', $this->notices('pos'));
        $this->sell()->assertCreated();
        $this->assertSame(0, FiscalRecord::query()->count());

        $this->travelTo(Carbon::parse('2028-05-02 00:00', 'Europe/Madrid'));
        $this->sell()->assertCreated();
        $this->sell()->assertCreated();
        $this->assertSame(2, VerifactuSender::pendingQuery()->count());
        $this->assertSame('Sin certificado: los registros siguen pendientes.', app(VerifactuSender::class)->run());
        $this->assertStringContainsString('faltan 2 registros por enviar', $this->notices('pos'));
    }

    public function test_expired_certificate_no_connection_and_rejections_never_stop_sales(): void
    {
        $this->asClient(['verifactu_enabled' => true, 'verifactu_started_at' => now()->subHour()]);
        app(CertificateStore::class)->import(CertificateTest::p12(['organizationIdentifier' => 'VATES-B12345674'], days: 5), 'secreto');
        $this->sell()->assertCreated();

        Http::fake(fn () => throw new ConnectionException('cURL error 6'));   // sin internet
        app(VerifactuSender::class)->run(force: true);
        $this->sell()->assertCreated();

        FiscalRecordState::query()->update(['status' => FiscalRecordState::REJECTED, 'needs_correction' => true]);   // rechazados
        $this->sell()->assertCreated();

        $this->travel(30)->days();   // caducado
        $this->assertFalse(EmissionGuard::certificateValid(Setting::current()));
        $this->sell()->assertCreated();
        $this->assertSame(4, FiscalRecord::query()->count());
        $this->assertStringContainsString('ha caducado', $this->notices('pos'));
    }
}
