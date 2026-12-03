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

    public function test_the_tpv_shows_the_signed_one_of_its_version(): void
    {
        config(['verifactu.system.version' => '1.1.5']);
        $about = fn () => $this->asWaiter()->getJson('/api/about')->assertOk();
        $this->assertStringContainsString('(pendiente de firma)', $about()->json('declaration_html'));
        $about()->assertJsonPath('declaration_signed', false);
        $admin = User::factory()->role(UserRole::Admin)->create();
        $this->actingAs($admin);
        Livewire::test(About::class)->assertActionHidden('declaration');

        File::ensureDirectoryExists("{$this->dir}/estado/declaraciones");
        File::put("{$this->dir}/estado/declaraciones/1.1.4.md", 'la de otra versión');
        $about()->assertJsonPath('declaration_signed', false);
        File::put("{$this->dir}/estado/declaraciones/1.1.5.md", "1.1.5\n\n5 de diciembre de 2026");
        File::put("{$this->dir}/estado/declaraciones/1.1.5.pdf", self::SIGNED);
        $about()->assertJsonPath('declaration_signed', true);
        $this->assertStringContainsString('5 de diciembre de 2026', $about()->json('declaration_html'));
        $this->actingAs($admin);
        Livewire::test(About::class)->assertActionVisible('declaration')->callAction('declaration')->assertFileDownloaded('declaracion-responsable-1.1.5.pdf');
    }

    public function test_the_real_text_has_the_producer_data(): void
    {
        $text = File::get(base_path('docs/verifactu/declaracion-responsable.md'));
        $this->assertStringContainsString('Carretera de Palamós 57, bajos, local. 17220 Sant Feliu de Guíxols (Girona). España.', $text);
        $this->assertStringContainsString("\n{{version}}\n", $text);
        $this->assertStringContainsString('{{fecha}}, en Sant Feliu de Guíxols', $text);
    }
}
