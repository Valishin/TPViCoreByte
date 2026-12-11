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

    private function csvCount(): int
    {
        return count(ImageLibrary::readCsv(base_path('docs/image-library-prompts.csv')));
    }

    private function photo(string $path, int $w = 500, int $h = 500): void
    {
        $img = imagecreatetruecolor($w, $h);
        for ($i = 0; $i < 300; $i++) {
            imagefilledellipse($img, random_int(0, $w), random_int(0, $h), 40, 40, imagecolorallocate($img, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
        }
        imagepng($img, $path);
    }

    /** Un «vaso» rojo de borde a borde (para ver si se recorta y dónde queda el blanco). */
    private function glass(string $path, int $w, int $h): void
    {
        $img = imagecreatetruecolor($w, $h);
        for ($x = 0; $x < $w; $x++) {
            for ($y = 0; $y < $h; $y++) {   // rojos con ruido: una foto lisa pesaría menos de 1 KB
                imagesetpixel($img, $x, $y, imagecolorallocate($img, random_int(170, 255), random_int(0, 50), random_int(0, 50)));
            }
        }
        imagepng($img, $path);
    }

    private function rgb(\GdImage $img, int $x, int $y): array
    {
        $c = imagecolorat($img, $x, $y);

        return [($c >> 16) & 255, ($c >> 8) & 255, $c & 255];
    }

    public function test_build_fits_small_vertical_photos_whole_in_a_white_400_square(): void
    {
        $this->glass("{$this->raw}/cana.png", 120, 240);      // vertical y pequeña: se amplía
        $this->glass("{$this->raw}/cerveza.png", 100, 140);   // lado mayor < 150: no se usa
        $this->photo("{$this->raw}/vino-tinto.png", 900, 600); // grande: se reduce y no avisa

        $this->artisan('tpv:image-library:build', ['--source' => $this->raw])
            ->expectsOutputToContain('cerveza: la foto mide 100×140; hace falta al menos 150 px de lado mayor')
            ->expectsOutputToContain('Baja resolución (origen de menos de 400 px, ampliada): 1 imágenes: cana (240 px)')
            ->assertSuccessful();

        $catalog = json_decode(File::get("{$this->lib}/catalog.json"), true);
        $this->assertSame(['cana' => 240, 'vino-tinto' => 900], array_column($catalog['entries'], 'source_px', 'id'));

        $img = imagecreatefromwebp("{$this->lib}/images/cana.webp");
        $this->assertSame([400, 400], [imagesx($img), imagesy($img)]);
        // Entera y centrada: el rojo llega casi arriba y abajo (margen de 16 px) y los lados son blancos.
        $red = fn (array $c) => $c[0] > 150 && $c[1] < 80 && $c[2] < 80;
        $white = fn (array $c) => min($c) > 235;
        $this->assertTrue($red($this->rgb($img, 200, 20)) && $red($this->rgb($img, 200, 380)));
        $this->assertTrue($white($this->rgb($img, 200, 5)) && $white($this->rgb($img, 200, 395)));
        $this->assertTrue($white($this->rgb($img, 60, 200)) && $white($this->rgb($img, 340, 200)));
        $this->assertTrue($red($this->rgb($img, 130, 200)) && $red($this->rgb($img, 270, 200)));
    }

    public function test_check_rejects_a_catalog_source_under_150_px(): void
    {
        $this->photo("{$this->raw}/cana.png");
        $this->artisan('tpv:image-library:build', ['--source' => $this->raw])->assertSuccessful();
        $catalog = json_decode(File::get("{$this->lib}/catalog.json"), true);
        $catalog['entries'][0]['source_px'] = 120;
        File::put("{$this->lib}/catalog.json", json_encode($catalog));
        $this->app->forgetInstance(ImageLibrary::class);

        $this->artisan('tpv:image-library:check')
            ->expectsOutputToContain('cana: la foto de origen mide 120 px (mínimo 150)')
            ->assertFailed();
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
            ->expectsOutputToContain(sprintf('1 de %d ids tienen foto; faltan %d (1 solo con foto de marca); 0 con baja resolución', $this->csvCount(), $this->csvCount() - 1))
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
        $this->assertStringContainsString("## Mejorar calidad (0)\n\nTodas las fotos miden 400 px o más.", $md);
    }

    public function test_pending_lists_low_resolution_photos_to_improve(): void
    {
        $this->glass("{$this->raw}/cana.png", 120, 240);
        $this->glass("{$this->raw}/mojito.png", 160, 200);
        $this->photo("{$this->raw}/cafe-solo.png");
        $out = "{$this->raw}/pendientes.md";

        $this->artisan('tpv:image-library:pendientes', ['--source' => $this->raw, '--output' => $out])
            ->expectsOutputToContain(sprintf('3 de %d ids tienen foto; faltan %d (0 solo con foto de marca); 2 con baja resolución', $this->csvCount(), $this->csvCount() - 3))
            ->assertSuccessful();

        $md = File::get($out);
        $section = substr($md, strpos($md, '## Mejorar calidad (2)'));
        $this->assertStringContainsString("| `mojito.png` | Mojito | 200 px |\n| `cana.png` | Caña | 240 px |", $section);
        $this->assertStringNotContainsString('cafe-solo', $section);
        $this->assertStringContainsString("### `cana.png` — Caña\n\n```text\nProfessional", $section);
    }
}
