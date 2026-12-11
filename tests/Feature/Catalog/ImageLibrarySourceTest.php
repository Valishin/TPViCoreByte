<?php

namespace Tests\Feature\Catalog;

use App\Services\Catalog\ImageLibrary;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Carpeta de originales: solo cuenta la raíz (no _descartes, _marcas…), y la lista de pendientes. */
class ImageLibrarySourceTest extends TestCase
{
    private string $lib;

    private string $raw;

    protected function setUp(): void
    {
        parent::setUp();
        $this->lib = sys_get_temp_dir().'/biblioteca-'.uniqid();
        $this->raw = sys_get_temp_dir().'/raw-'.uniqid();
        File::ensureDirectoryExists("{$this->raw}/_descartes");
        File::ensureDirectoryExists("{$this->raw}/_marcas");
        config(['tpv.image_library' => $this->lib]);
        $this->app->forgetInstance(ImageLibrary::class);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->lib);
        File::deleteDirectory($this->raw);
        parent::tearDown();
    }

    private function photo(string $path): void
    {
        $img = imagecreatetruecolor(500, 500);
        for ($i = 0; $i < 300; $i++) {
            imagefilledellipse($img, random_int(0, 500), random_int(0, 500), 40, 40, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        imagepng($img, $path);
    }

    public function test_build_and_check_only_read_the_root_of_the_folders(): void
    {
        $this->photo("{$this->raw}/cana.png");
        $this->photo("{$this->raw}/_descartes/cerveza.png");          // mismo nombre que un id: no cuenta
        $this->photo("{$this->raw}/_marcas/refresco-cola.png");
        $this->photo("{$this->raw}/07_cana_cerveza.png");             // sin renombrar: no es un id

        $this->artisan('tpv:image-library:build', ['--source' => $this->raw])->assertSuccessful();

        $catalog = json_decode(File::get("{$this->lib}/catalog.json"), true);
        $this->assertSame(['cana'], array_column($catalog['entries'], 'id'));
        $this->assertSame(['cana.webp'], array_map('basename', glob("{$this->lib}/images/*")));

        // Una subcarpeta dentro de images/ tampoco es «imagen sin entrada».
        File::ensureDirectoryExists("{$this->lib}/images/_viejas");
        $this->photo("{$this->lib}/images/_viejas/otra.png");
        $this->artisan('tpv:image-library:check')->assertSuccessful();
    }

    public function test_pending_list_by_importance_with_filename_prompt_and_brand_marks(): void
    {
        $this->photo("{$this->raw}/cana.png");
        $this->photo("{$this->raw}/_marcas/09_botellin_mahou.png");
        $this->photo("{$this->raw}/_descartes/cafe-solo.png");
        $out = "{$this->raw}/pendientes.md";

        $this->artisan('tpv:image-library:pendientes', ['--source' => $this->raw, '--output' => $out])
            ->expectsOutputToContain('1 de 305 ids tienen foto; faltan 304 (1 solo con foto de marca)')
            ->assertSuccessful();

        $md = File::get($out);
        $this->assertStringNotContainsString('`cana.png`', $md);
        $this->assertStringContainsString('### `cafe-solo.png` — Café solo', $md);       // un descarte no cuenta
        $this->assertStringContainsString('### `cerveza-tercio.png` — Tercio ⚠ de marca (`_marcas/09_botellin_mahou.png`)', $md);
        $this->assertStringContainsString("```text\nProfessional drink photography of espresso coffee", $md);
        // Cafés antes que cervezas, cervezas antes que tapas, menús al final.
        $cafes = strpos($md, '## Cafés e infusiones');
        $this->assertTrue($cafes < strpos($md, '## Cervezas') && strpos($md, '## Cervezas') < strpos($md, '## Tapas y raciones'));
        $this->assertGreaterThan(strpos($md, '## Pizzas'), strpos($md, '## Menús'));
        // Dentro de la categoría, el orden del CSV: el solo antes que el cortado.
        $this->assertLessThan(strpos($md, '`cafe-cortado.png`'), strpos($md, '`cafe-solo.png`'));
    }
}
