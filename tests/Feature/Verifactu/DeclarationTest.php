<?php

namespace Tests\Feature\Verifactu;

use App\Enums\UserRole;
use App\Filament\Pages\About;
use App\Models\User;
use App\Support\SystemDeclaration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Feature\Pos\PosTestCase;

/** Declaración responsable de cada versión: se prepara, se firma y se ve en la TPV (RRSIF 13; OM 15). */
class DeclarationTest extends PosTestCase
{
    private string $dir;

    private const SIGNED = "%PDF-1.7\n<< /Type /Sig /ByteRange [0 1 2 3] >>";

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/declaracion-'.getmypid();
        File::deleteDirectory($this->dir);
        File::makeDirectory($this->dir);
        File::put("{$this->dir}/texto.md", "# DECLARACIÓN\n\n{{version}}\n\n{{fecha}}, en Sant Feliu de Guíxols (España).\n");
        config(['verifactu.declaration' => ['template' => "{$this->dir}/texto.md", 'signed_dir' => "{$this->dir}/firmadas", 'output_dir' => "{$this->dir}/dist"],
            'tpv.updates.state_dir' => "{$this->dir}/estado"]);
        Carbon::setTestNow('2026-12-10 10:00:00');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_prepares_the_version_with_date_and_never_redoes_a_signed_one(): void
    {
        $this->artisan('tpv:declaracion', ['version' => 'v1.1.5'])->assertSuccessful();
        $this->assertSame("# DECLARACIÓN\n\n1.1.5\n\n10 de diciembre de 2026, en Sant Feliu de Guíxols (España).\n", File::get("{$this->dir}/firmadas/1.1.5.md"));
        $this->assertStringStartsWith('%PDF-', File::get("{$this->dir}/firmadas/1.1.5-sin-firmar.pdf"));
        $this->assertFalse(SystemDeclaration::isSignedPdf("{$this->dir}/firmadas/1.1.5-sin-firmar.pdf"));

        File::put("{$this->dir}/firmadas/1.1.5.pdf", self::SIGNED);
        $this->artisan('tpv:declaracion', ['version' => '1.1.5', '--fecha' => '2026-12-09'])->expectsOutputToContain('ya tiene su declaración firmada')->assertFailed();
        $this->assertStringContainsString('10 de diciembre', File::get("{$this->dir}/firmadas/1.1.5.md"));
    }

    public function test_a_draft_cannot_be_signed_but_can_be_sent_to_the_adviser(): void
    {
        File::prepend("{$this->dir}/texto.md", "> **Borrador pendiente de revisión por el asesor.**\n\n");
        $this->artisan('tpv:declaracion', ['version' => '1.1.5'])->expectsOutputToContain('sigue siendo un borrador')->assertFailed();
        $this->assertDirectoryDoesNotExist("{$this->dir}/firmadas");
        $this->artisan('tpv:declaracion', ['version' => '1.1.5', '--borrador' => true])->assertSuccessful();
        $this->assertFileExists("{$this->dir}/dist/declaracion-1.1.5-borrador.pdf");
    }

    public function test_it_rejects_wrong_versions_and_dates(): void
    {
        foreach ([['version' => '1.1'], ['version' => 'dev'], [], ['version' => '1.1.5', '--fecha' => '10/12/2026'],
            ['version' => '1.1.5', '--fecha' => '2026-02-31'], ['version' => '1.1.5', '--fecha' => '2026-12-11']] as $args) {
            $this->artisan('tpv:declaracion', $args)->assertFailed();
        }
        $this->assertDirectoryDoesNotExist("{$this->dir}/firmadas");
    }

    public function test_the_web_page_lists_only_signed_versions_newest_first(): void
    {
        $this->artisan('tpv:declaracion', ['--web' => true])->assertFailed();
        foreach (['1.1.9', '1.1.10', '1.2.0'] as $v) {
            $this->artisan('tpv:declaracion', ['version' => $v])->assertSuccessful();
            File::put("{$this->dir}/firmadas/{$v}.pdf", $v === '1.2.0' ? '%PDF-1.7 sin firma' : self::SIGNED);
        }
        $this->artisan('tpv:declaracion', ['--web' => true])->assertSuccessful();
        $out = "{$this->dir}/dist/web/tpv/declaracion-responsable";
        $html = File::get("{$out}/index.html");
        $this->assertStringNotContainsString('1.2.0', $html);
        $this->assertLessThan(strpos($html, 'tpv-1.1.9.pdf'), strpos($html, 'tpv-1.1.10.pdf'));
        $this->assertCount(2, File::glob("{$out}/*.pdf"));
    }

    public function test_the_tpv_shows_and_downloads_the_signed_one_of_its_version(): void
    {
        config(['verifactu.system.version' => '1.1.5']);
        $about = fn () => $this->asWaiter()->getJson('/api/about')->assertOk();
        $this->assertStringContainsString('(pendiente de firma)', $about()->json('declaration.html'));
        $about()->assertJsonPath('declaration.signed', false);
        $this->asWaiter()->get('/api/about/declaracion')->assertOk()->assertHeader('Content-Type', 'application/pdf');   // el texto, con «SIN FIRMAR»

        $this->deliver('1.1.5');
        $about()->assertJsonPath('declaration.signed', true);
        $this->assertStringContainsString('texto firmado de la 1.1.5', $about()->json('declaration.html'));
        $pdf = $this->asWaiter()->get('/api/about/declaracion?descargar=1')->assertOk();
        $this->assertSame(self::SIGNED.'1.1.5', $pdf->getContent());
        $this->assertStringContainsString('attachment; filename="declaracion-responsable-icorebyte-tpv-1.1.5.pdf"', $pdf->headers->get('Content-Disposition'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create());
        Livewire::test(About::class)->assertSee('Firmada')->callAction('declaration')->assertFileDownloaded('declaracion-responsable-icorebyte-tpv-1.1.5.pdf');
    }

    public function test_it_keeps_the_declarations_of_the_previous_versions_of_this_machine(): void
    {
        config(['verifactu.system.version' => '1.2.0']);
        foreach (['1.1.5', '1.1.7', '1.2.0'] as $v) {
            $this->deliver($v);   // la 1.1.7 llegó pero no se instaló
        }
        File::put("{$this->dir}/estado/versiones.txt", "1.1.5 2026-12-10T10:00:00+01:00\n1.1.6 2026-12-20T10:00:00+01:00\nbasura\n1.2.0 2027-01-09T10:00:00+01:00\n");

        $this->asWaiter()->getJson('/api/about')->assertJsonPath('declaration.history', [
            ['version' => '1.1.6', 'installed_at' => '2026-12-20', 'signed' => false],
            ['version' => '1.1.5', 'installed_at' => '2026-12-10', 'signed' => true],
        ]);
        $this->assertSame(self::SIGNED.'1.1.5', $this->asWaiter()->get('/api/about/declaracion/1.1.5')->assertOk()->getContent());
        foreach (['1.1.6', '1.1.7', '9.9.9', '..%2F..%2F.env'] as $bad) {
            $this->asWaiter()->get("/api/about/declaracion/{$bad}")->assertNotFound();
        }
        $this->actingAs(User::factory()->role(UserRole::Manager)->create());
        Livewire::test(About::class)->assertSee('instalada el 10/12/2026')
            ->call('downloadDeclaration', '1.1.5')->assertFileDownloaded('declaracion-responsable-icorebyte-tpv-1.1.5.pdf');
        Livewire::test(About::class)->call('downloadDeclaration', '../../x')->assertNotFound();
    }

    private function deliver(string $version): void
    {
        File::ensureDirectoryExists("{$this->dir}/estado/declaraciones");
        File::put("{$this->dir}/estado/declaraciones/{$version}.md", "texto firmado de la {$version}");
        File::put("{$this->dir}/estado/declaraciones/{$version}.pdf", self::SIGNED.$version);
    }

    /** Orden HAC/1177/2024, art. 15.1 (a-l, en ese orden y con su texto) y 15.2 (anexo recomendado). */
    public function test_the_real_text_has_everything_the_order_requires_and_no_gaps(): void
    {
        $real = File::get(base_path('docs/verifactu/declaracion-responsable.md'));
        $text = SystemDeclaration::fill($real, '1.1.5', Carbon::parse('2026-12-10'));
        $this->assertStringStartsWith("# DECLARACIÓN RESPONSABLE DEL SISTEMA INFORMÁTICO DE FACTURACIÓN\n", $text);
        $at = 0;
        foreach ([...array_map(fn ($l) => "**1.{$l})", range('a', 'l')), '**2.a)', '**2.b)', '**2.c)', '**2.d)'] as $item) {
            $this->assertNotFalse($next = strpos($text, $item, $at), "Falta {$item} o está desordenado.");
            $at = $next;
        }
        foreach (["\niCOREBYTE TPV\n", "\nIC\n", "\n1.1.5\n", "\nAlex Valishin Abubekirov\n", "\n49298273G\n",
            'Carretera de Palamós, 57, bajos, local — 17220 Sant Feliu de Guíxols (Girona). España.',
            'Fecha: 10 de diciembre de 2026.', 'Lugar: Sant Feliu de Guíxols (Girona), España.',
            'artículo 29.2.j) de la Ley 58/2003', 'Real Decreto 1007/2023', 'Orden HAC/1177/2024', 'info@icorebyte.com'] as $needed) {
            $this->assertStringContainsString($needed, $text);
        }
        $this->assertStringNotContainsString('{{', $text);
    }
}
