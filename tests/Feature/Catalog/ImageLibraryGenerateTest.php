<?php

namespace Tests\Feature\Catalog;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/** tpv:image-library:generate con las APIs simuladas (Http::fake): nunca llama a nadie de verdad. */
class ImageLibraryGenerateTest extends TestCase
{
    private const KEY = 'sk-secreta-de-prueba-123';

    private string $out;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
        $this->out = sys_get_temp_dir().'/raw-'.uniqid();
        config([
            'image_generation.output' => $this->out,
            'image_generation.provider' => 'openai',
            'image_generation.model' => null,
            'image_generation.quality' => 'medium',
            'image_generation.cost_per_image' => null,
            'image_generation.providers.openai.key' => self::KEY,
            'image_generation.providers.replicate.key' => self::KEY,
            'image_generation.providers.fal.key' => self::KEY,
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->out);
        parent::tearDown();
    }

    private static function png(): string
    {
        $img = imagecreatetruecolor(8, 8);
        ob_start();
        imagepng($img);

        return (string) ob_get_clean();
    }

    private function fakeOpenAi(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['data' => [['b64_json' => base64_encode(self::png())]]])]);
    }

    public function test_openai_saves_png_per_id_with_the_prompt_and_logs_id_result_and_cost(): void
    {
        $this->fakeOpenAi();

        $this->artisan('tpv:image-library:generate', ['--ids' => 'cana,patatas-bravas'])->assertSuccessful();

        $this->assertFileExists("{$this->out}/cana.png");
        $this->assertFileExists("{$this->out}/patatas-bravas.png");
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.openai.com/v1/images/generations'
            && $r->hasHeader('Authorization', 'Bearer '.self::KEY)
            && $r['model'] === 'gpt-image-1' && $r['quality'] === 'medium' && $r['size'] === '1024x1024'
            && str_contains($r['prompt'], 'draft lager beer') && str_contains($r['prompt'], 'no logos'));
        $log = array_map(fn ($l) => json_decode($l, true), file("{$this->out}/generate.log"));
        $this->assertSame(['patatas-bravas', 'cana'], array_column($log, 'id'));
        $this->assertSame(['ok', 'ok'], array_column($log, 'result'));
        $this->assertSame(0.042, $log[0]['cost_usd']);
    }

    public function test_existing_ones_are_skipped_unless_force_and_filters_and_limit_apply(): void
    {
        $this->fakeOpenAi();
        File::ensureDirectoryExists($this->out);
        File::put("{$this->out}/cana.png", 'ya estaba');

        $this->artisan('tpv:image-library:generate', ['--only' => 'cervezas', '--limit' => 2])
            ->expectsOutputToContain('2 por generar (1 ya hechas: se saltan)')
            ->assertSuccessful();
        Http::assertSentCount(2);
        $this->assertSame('ya estaba', File::get("{$this->out}/cana.png"));
        $this->assertCount(3, glob("{$this->out}/*.png"));

        $this->artisan('tpv:image-library:generate', ['--ids' => 'cana', '--force' => true])->assertSuccessful();
        $this->assertNotSame('ya estaba', File::get("{$this->out}/cana.png"));
    }

    public function test_dry_run_estimates_without_calling_nor_needing_a_key(): void
    {
        config(['image_generation.providers.fal.key' => null]);

        $this->artisan('tpv:image-library:generate', ['--dry-run' => true, '--provider' => 'fal', '--ids' => 'cana,cafe-cortado'])
            ->expectsOutputToContain('modelo fal-ai/flux/dev')
            ->expectsOutputToContain('2 por generar · ≈ 0,025 USD cada una, ≈ 0,050 USD en total')
            ->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDirectoryDoesNotExist($this->out);
    }

    public function test_429_and_5xx_are_retried_with_waits_and_other_errors_are_logged_without_the_key(): void
    {
        Http::fake(['api.openai.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Rate limit']], 429, ['Retry-After' => '7'])
            ->push('caído', 503)
            ->push(['data' => [['b64_json' => base64_encode(self::png())]]])
            ->push(['error' => ['message' => 'Prompt rechazado ('.self::KEY.')']], 400)]);

        $this->artisan('tpv:image-library:generate', ['--ids' => 'cana,cafe-cortado'])
            ->expectsOutputToContain('HTTP 429: reintento 1 en 7 s')
            ->assertFailed();

        Sleep::assertSequence([Sleep::for(7)->seconds(), Sleep::for(4)->seconds()]);
        $log = File::get("{$this->out}/generate.log");
        $this->assertStringContainsString('"result":"ok"', $log);
        $this->assertStringContainsString('Prompt rechazado ([clave])', $log);
        $this->assertStringNotContainsString(self::KEY, $log);
    }

    public function test_a_bad_key_stops_the_run(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key']], 401)]);

        $this->artisan('tpv:image-library:generate', ['--only' => 'cervezas'])
            ->expectsOutputToContain('La clave no vale')
            ->assertFailed();
        Http::assertSentCount(1);
    }

    public function test_missing_key_says_which_variable(): void
    {
        config(['image_generation.providers.openai.key' => null]);

        $this->artisan('tpv:image-library:generate', ['--ids' => 'cana'])
            ->expectsOutputToContain('Falta IMAGE_GEN_OPENAI_KEY en el .env')
            ->assertFailed();
        Http::assertNothingSent();
    }

    public function test_replicate_flux_waits_for_the_prediction_and_downloads_it(): void
    {
        Http::fake([
            'api.replicate.com/v1/models/*' => Http::response(['status' => 'processing', 'urls' => ['get' => 'https://api.replicate.com/v1/predictions/abc']]),
            'api.replicate.com/v1/predictions/abc' => Http::sequence()
                ->push(['status' => 'processing', 'urls' => ['get' => 'https://api.replicate.com/v1/predictions/abc']])
                ->push(['status' => 'succeeded', 'output' => ['https://replicate.delivery/x/out.png']]),
            'replicate.delivery/*' => Http::response(self::png()),
        ]);

        $this->artisan('tpv:image-library:generate', ['--provider' => 'replicate', '--ids' => 'paella-valenciana'])->assertSuccessful();

        $this->assertFileExists("{$this->out}/paella-valenciana.png");
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.replicate.com/v1/models/black-forest-labs/flux-dev/predictions'
            && $r['input']['aspect_ratio'] === '1:1' && str_contains($r['input']['prompt'], 'paella pan'));
    }

    public function test_fal_flux_and_non_png_answers_are_converted_to_png(): void
    {
        $img = imagecreatetruecolor(8, 8);
        ob_start();
        imagejpeg($img);
        $jpeg = (string) ob_get_clean();
        Http::fake([
            'fal.run/*' => Http::response(['images' => [['url' => 'https://v3.fal.media/files/out.jpg']]]),
            'v3.fal.media/*' => Http::response($jpeg),
        ]);

        $this->artisan('tpv:image-library:generate', ['--provider' => 'fal', '--quality' => 'high', '--ids' => 'cerveza-tercio'])->assertSuccessful();

        $this->assertStringStartsWith("\x89PNG", File::get("{$this->out}/cerveza-tercio.png"));
        Http::assertSent(fn (Request $r) => $r->url() === 'https://fal.run/fal-ai/flux-pro/v1.1'
            && $r->hasHeader('Authorization', 'Key '.self::KEY) && $r['image_size'] === ['width' => 1024, 'height' => 1024]);
    }

    public function test_options_are_validated(): void
    {
        $this->artisan('tpv:image-library:generate', ['--only' => 'sushi'])->expectsOutputToContain('Categoría desconocida')->assertFailed();
        $this->artisan('tpv:image-library:generate', ['--ids' => 'cana,no-existe'])->expectsOutputToContain('no-existe')->assertFailed();
        $this->artisan('tpv:image-library:generate', ['--provider' => 'midjourney'])->expectsOutputToContain('Proveedor desconocido')->assertFailed();
        Http::assertNothingSent();
    }
}
