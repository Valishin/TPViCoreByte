<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\About;
use App\Models\Setting;
use App\Models\User;
use App\Services\Verifactu\Verifactu;
use App\Support\Manufacturer;
use App\Support\ThirdPartyLicenses;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Feature\Pos\PosTestCase;

/** «Acerca de»: producto, fabricante, textos legales y licencias, para todos los roles. */
class AboutTest extends PosTestCase
{
    public function test_product_manufacturer_and_legal_texts(): void
    {
        config(['tpv.install_mode' => 'cliente', 'verifactu.system.version' => '1.1.5', 'app.release_date' => '2026-12-10']);
        $about = $this->asWaiter()->getJson('/api/about')->assertOk()
            ->assertJsonPath('product.name', 'iCOREBYTE TPV')->assertJsonPath('product.version', '1.1.5')->assertJsonPath('product.version_date', '10/12/2026')
            ->assertJsonPath('manufacturer.name', 'Alex Valishin Abubekirov')->assertJsonPath('manufacturer.nif', '49298273G')
            ->assertJsonPath('manufacturer.address', 'Carretera de Palamós, 57, bajos, local — 17220 Sant Feliu de Guíxols (Girona)')
            ->assertJsonPath('verifactu.status.text', 'No activo');
        $this->assertMatchesRegularExpression('/^tpv-[a-z0-9]{12}$/', $about->json('product.equipment'));
        $this->assertStringContainsString('productor y comercializador', $about->json('manufacturer_html'));
        $this->assertStringContainsString('29.2.j) y 201 bis', $about->json('manufacturer_html'));
        $this->assertStringContainsString('no se vende', $about->json('legal_html'));
        $this->assertStringContainsString('encargado del tratamiento', $about->json('privacy_html'));
        foreach (['manufacturer_html', 'legal_html', 'privacy_html'] as $text) {
            $this->assertStringNotContainsString('{{', $about->json($text));
        }
    }

    public function test_every_role_sees_it_and_nobody_without_a_session(): void
    {
        $this->getJson('/api/about')->assertUnauthorized();
        $this->get('/api/about/declaracion', ['Accept' => 'application/json'])->assertUnauthorized();
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->role($role)->withPin('1234')->create();
            $this->asPos($user)->getJson('/api/about')->assertOk();
            $this->getJson('/api/about/licencias')->assertOk();
            $this->actingAs($user, 'web');
            if ($role->canAccessBackoffice()) {
                Livewire::test(About::class)->assertOk()->assertSee('Fabricante y comercializador')->assertSee('Protección de datos');
            }
        }
    }

    public function test_it_shows_nothing_sensitive(): void
    {
        Setting::current()->update(['phone' => '972111222', 'email' => 'privado@local.test', 'address' => 'Calle Secreta 7']);
        $json = $this->asWaiter()->getJson('/api/about')->getContent();
        foreach (['972111222', 'privado@local.test', 'Calle Secreta', 'certificate', (string) config('app.key')] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
    }

    public function test_manufacturer_data_lives_in_one_place(): void
    {
        config(['fabricante.name' => 'Otra Persona', 'fabricante.nif' => '00000000t', 'fabricante.phone' => '600 000 000']);
        $this->assertSame(['Otra Persona', '00000000T'], [Verifactu::system()['producer_name'], Verifactu::system()['producer_nif']]);
        $about = $this->asWaiter()->getJson('/api/about');
        foreach (['manufacturer_html', 'legal_html', 'declaration.html'] as $text) {
            $this->assertStringNotContainsString('Valishin', $about->json($text));
            $this->assertStringContainsString('Otra Persona', $about->json($text));
        }
        $this->assertSame('600 000 000', Manufacturer::support()['phone']);
        foreach (File::allFiles(base_path('docs/legal')) as $file) {
            $this->assertStringNotContainsString('49298273G', $file->getContents(), "{$file->getFilename()}: usa {{fabricante.nif}}.");
        }
        // La pantalla «El TPV no arranca» funciona sin la app: su teléfono va aparte y tiene que ser el mismo.
        $phone = (require config_path('fabricante.php'))['phone'];
        $this->assertStringContainsString("TPV_SUPPORT_PHONE:-{$phone}}", File::get(base_path('docker-compose.prod.yml')));
        $this->assertStringContainsString("TPV_SUPPORT_PHONE:{$phone}}", File::get(base_path('docker/production/Caddyfile.puerta')));
    }

    public function test_third_party_licenses_come_from_what_is_installed(): void
    {
        $all = collect($this->asWaiter()->getJson('/api/about/licencias')->assertOk()->json('packages'));
        $this->assertContains('laravel/framework', $all->pluck('name'));
        $this->assertNotContains('phpunit/phpunit', $all->pluck('name'));   // solo de desarrollo
        foreach ($all->where('type', 'PHP') as $p) {
            $this->assertNotSame('sin indicar', $p['license'], $p['name']);
            $this->assertGreaterThan(200, strlen((string) ThirdPartyLicenses::text('PHP', $p['name'])), $p['name']);
        }
        $this->asWaiter()->getJson('/api/about/licencia?type=PHP&name=laravel/framework')->assertOk()->assertJsonPath('text', fn ($t) => str_contains($t, 'Taylor Otwell'));
        $this->asWaiter()->getJson('/api/about/licencia?type=PHP&name=../../.env')->assertNotFound();
        $this->assertStringContainsString('laravel/framework', ThirdPartyLicenses::document());
    }
}
