<?php

namespace Tests\Feature\Filament;

use App\Enums\PrinterType;
use App\Filament\Pages\SetupWizard;
use App\Models\Printer;
use App\Models\Setting;
use App\Support\SetupProgress;
use Livewire\Livewire;

/** Asistente «Puesta en marcha»: pasos, validaciones, guardar paso a paso y retomar. */
class SetupWizardTest extends FilamentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Instalación nueva: datos por rellenar.
        Setting::current()->update(['tax_id' => 'PENDIENTE', 'legal_name' => 'Mi local', 'address' => null, 'corporate_tax' => null, 'setup_steps' => null, 'setup_seen_at' => null]);
    }

    public function test_first_visit_to_the_panel_opens_the_wizard_once(): void
    {
        $this->get('/admin')->assertRedirect(SetupWizard::getUrl());
        $this->get(SetupWizard::getUrl())->assertOk()->assertSee('Datos de la empresa');
        $this->assertNotNull(Setting::current()->setup_seen_at);
        $this->get('/admin')->assertOk()->assertSee('Puesta en marcha: 1 de 7 pasos', false);   // VERI*FACTU no aplica en demo
    }

    public function test_company_step_validates_the_nif_and_saves_on_next(): void
    {
        $wizard = Livewire::test(SetupWizard::class)->assertWizardCurrentStep(1)
            ->fillForm(['trade_name' => 'Bella Napoli', 'legal_name' => 'Bella Napoli SL', 'tax_id' => 'B12345678',
                'address' => 'Carrer Major, 1', 'postal_code' => '17220', 'city' => 'Sant Feliu de Guíxols'])
            ->goToNextWizardStep()
            ->assertHasFormErrors(['tax_id'])
            ->assertWizardCurrentStep(1);
        $this->assertSame('PENDIENTE', Setting::current()->tax_id);

        $wizard->fillForm(['tax_id' => 'b-12345674'])->goToNextWizardStep()->assertHasNoFormErrors()->assertWizardCurrentStep(2);
        $s = Setting::current();
        $this->assertSame(['B12345674', 'Bella Napoli SL', '17220'], [$s->tax_id, $s->legal_name, $s->postal_code]);
        $this->assertTrue(SetupProgress::steps()['empresa']['complete']);
    }

    public function test_fiscal_step_sets_regime(): void
    {
        Setting::current()->update(['tax_id' => 'B12345674', 'address' => 'Carrer Major, 1']);

        Livewire::test(SetupWizard::class)->assertWizardCurrentStep(2)
            ->assertDontSee('Impuesto sobre Sociedades')
            ->fillForm(['vat_regime_key' => '20'])
            ->goToNextWizardStep()->assertHasNoFormErrors()->assertWizardCurrentStep(3);

        $this->assertSame('20', Setting::current()->vat_regime_key);
        $this->assertTrue(SetupProgress::steps()['fiscal']['complete']);
    }

    public function test_resumes_at_the_first_pending_step_and_counts_progress(): void
    {
        Setting::current()->update(['tax_id' => 'B12345674', 'address' => 'Carrer Major, 1', 'corporate_tax' => false]);
        Livewire::test(SetupWizard::class)->assertWizardCurrentStep(3)
            ->fillForm(['enabled_order_types' => ['mesa', 'barra']])
            ->goToNextWizardStep()->assertHasNoFormErrors();
        $this->assertSame(['mesa', 'barra'], Setting::current()->enabled_order_types->map->value->all());

        // A medias: al volver, empieza en Impresoras.
        Livewire::test(SetupWizard::class)->assertWizardCurrentStep(4);
        Printer::factory()->create(['type' => PrinterType::Ticket]);
        Livewire::test(SetupWizard::class)->assertWizardCurrentStep(5);

        $this->assertSame(5, SetupProgress::completed());   // empresa, fiscal, pedidos, impresoras y VERI*FACTU (demo)
        $this->assertSame('5/7', SetupWizard::getNavigationBadge());
    }

    public function test_remote_access_can_be_skipped(): void
    {
        config(['tpv.tailscale_bridge' => '/no/existe']);
        Livewire::test(SetupWizard::class)->fillForm(['skip_remote' => true])->goToWizardStep(7);
        $this->assertTrue(SetupProgress::steps()['remoto']['skipped']);
        $this->assertTrue(SetupProgress::steps()['remoto']['complete']);
    }

    /** «Omitir este paso»: pasa al siguiente sin validar; el paso obligatorio sigue pendiente. */
    public function test_any_step_can_be_skipped_and_stays_pending(): void
    {
        config(['tpv.tailscale_bridge' => '/no/existe']);
        Setting::current()->update(['tax_id' => 'B12345674', 'address' => 'Carrer Major, 1', 'corporate_tax' => false, 'setup_steps' => ['pedidos' => 'done']]);
        Printer::factory()->create(['type' => PrinterType::Ticket]);

        $page = Livewire::test(SetupWizard::class)->assertWizardCurrentStep(5)   // Copias de seguridad
            ->assertSee('Omitir este paso')
            ->call('skipStep', 'copias')
            ->assertHasNoFormErrors()
            ->assertDispatched('next-wizard-step', fn ($name, $params) => $params['step'] === 'form.puesta-en-marcha.remoto'
                && $params['currentStep'] === 'form.puesta-en-marcha.copias' && $params['key'] === 'form.puesta-en-marcha')
            ->assertNotified('Copias de seguridad: omitido');
        // Las claves coinciden con las del asistente en la página (Alpine las compara).
        $page->assertSeeHtml('step-form.puesta-en-marcha.remoto');

        $this->assertFalse(SetupProgress::steps()['copias']['complete']);
        $this->assertSame(5, SetupProgress::firstPending());

        // El acceso remoto es opcional: omitirlo lo da por hecho.
        $page->call('skipStep', 'remoto');
        $this->assertTrue(SetupProgress::steps()['remoto']['skipped']);

        // El último paso no tiene «siguiente».
        $page->call('skipStep', 'verifactu')->assertNotDispatched('next-wizard-step');
    }

    public function test_verifactu_step_is_pending_only_with_a_date_and_no_certificate(): void
    {
        $this->assertTrue(SetupProgress::steps()['verifactu']['complete']);   // tests en demo
        config(['tpv.install_mode' => 'cliente']);
        $this->assertTrue(SetupProgress::steps()['verifactu']['complete']);   // sin fecha: nada que hacer
        Setting::current()->update(['verifactu_enabled' => true, 'verifactu_started_at' => now()->addMonth()]);
        $this->assertFalse(SetupProgress::steps()['verifactu']['complete']);
    }

    public function test_only_admin(): void
    {
        $this->actingAsManager();
        $this->get(SetupWizard::getUrl())->assertForbidden();
    }
}
