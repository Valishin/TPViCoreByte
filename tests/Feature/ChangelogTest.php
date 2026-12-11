<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Filament\Pages\About;
use App\Models\User;
use App\Support\Changelog;
use Livewire\Livewire;
use Tests\Feature\Pos\PosTestCase;

/** Novedades de cada versión (resources/changelog/changelog.json): «Acerca de», el aviso y los comandos. */
class ChangelogTest extends PosTestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = tempnam(sys_get_temp_dir(), 'changelog');
        config(['app.changelog' => $this->file]);
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function write(array $versions): void
    {
        file_put_contents($this->file, json_encode(['versions' => $versions]));
        clearstatcache();
    }

    private static function entry(string $version, string $date, array $changes, string $channel = 'estable'): array
    {
        return ['version' => $version, 'date' => $date, 'channel' => $channel, 'changes' => array_map(fn ($c) => ['type' => $c[0], 'text' => $c[1]], $changes)];
    }

    public function test_the_real_changelog_is_valid_and_every_version_has_changes(): void
    {
        config(['app.changelog' => resource_path('changelog/changelog.json')]);
        $entries = Changelog::entries();
        $this->assertNotEmpty($entries);
        foreach ($entries as $entry) {
            $this->assertNotEmpty($entry['changes'], "La {$entry['version']} no tiene cambios.");
        }
    }

    public function test_installed_version_first_grouped_by_type_and_the_older_ones_after(): void
    {
        $this->write([
            self::entry('1.1.0', '2026-11-02', [['nuevo', 'Antigua']]),
            self::entry('1.2.0', '2026-12-10', [['corregido', 'Arreglo'], ['nuevo', 'Novedad'], ['mejorado', 'Mejora'], ['nuevo', 'Otra']], 'beta'),
            self::entry('1.10.0', '2027-01-15', [['nuevo', 'Futura']]),
        ]);
        config(['app.version' => '1.2.0']);

        $this->asWaiter()->getJson('/api/about/novedades')->assertOk()
            ->assertJsonPath('installed', ['version' => '1.2.0', 'date' => '10/12/2026', 'channel' => 'beta', 'development' => false])
            ->assertJsonPath('current.version', '1.2.0')
            ->assertJsonPath('current.count', 4)
            ->assertJsonPath('current.groups', [
                ['type' => 'nuevo', 'label' => 'Nuevo', 'changes' => ['Novedad', 'Otra']],
                ['type' => 'mejorado', 'label' => 'Mejorado', 'changes' => ['Mejora']],
                ['type' => 'corregido', 'label' => 'Corregido', 'changes' => ['Arreglo']],
            ])
            // Ordenadas como versiones (1.10.0 > 1.2.0) y sin las posteriores a la instalada.
            ->assertJsonPath('previous.*.version', ['1.1.0']);
    }

    public function test_development_and_a_version_without_entry(): void
    {
        $this->write([self::entry('1.1.0', '2026-11-02', [['nuevo', 'A']]), self::entry('1.2.0', '2026-12-10', [['nuevo', 'B']])]);

        $dev = Changelog::forInstalled('dev');
        $this->assertSame(['version' => 'dev', 'date' => '10/12/2026', 'channel' => 'desarrollo', 'development' => true], $dev['installed']);
        $this->assertSame('1.2.0', $dev['current']['version']);
        $this->assertSame(['1.1.0'], array_column($dev['previous'], 'version'));

        config(['app.release_date' => '2026-12-20']);
        $missing = Changelog::forInstalled('1.3.0');
        $this->assertNull($missing['current']);
        $this->assertSame('20/12/2026', $missing['installed']['date']);
        $this->assertNull($missing['installed']['channel']);
        $this->assertSame(['1.2.0', '1.1.0'], array_column($missing['previous'], 'version'));
    }

    public function test_every_role_sees_it_and_nobody_without_a_session(): void
    {
        $this->write([self::entry('1.2.0', '2026-12-10', [['nuevo', 'Novedad para el cliente']])]);
        config(['app.version' => '1.2.0']);
        $this->getJson('/api/about/novedades')->assertUnauthorized();
        foreach (UserRole::cases() as $role) {
            $user = User::factory()->role($role)->withPin('1234')->create();
            $this->asPos($user)->getJson('/api/about/novedades')->assertOk()->assertJsonPath('current.version', '1.2.0');
            if ($role->canAccessBackoffice()) {
                $this->actingAs($user, 'web');
                Livewire::test(About::class)->assertOk()->assertSee('Novedades')->assertSee('Qué trae la versión 1.2.0')->assertSee('Novedad para el cliente');
            }
        }
    }

    public function test_validation_says_what_is_wrong(): void
    {
        $this->assertSame(['Falta la lista «versions».'], Changelog::errors([]));
        $errors = Changelog::errors(['versions' => [
            ['version' => '1.2', 'date' => '2026-02-30', 'channel' => 'alfa', 'changes' => [['type' => 'arreglado', 'text' => 'x'], ['type' => 'nuevo', 'text' => ' ']]],
            self::entry('1.1.0', '2026-11-02', []),
            self::entry('1.1.0', '2026-11-02', []),
        ]]);
        $this->assertSame([
            'Entrada 1 (1.2): «version» tiene que ser X.Y.Z.',
            'Entrada 1 (1.2): «date» tiene que ser una fecha AAAA-MM-DD (o null en un borrador).',
            'Entrada 1 (1.2): «channel» tiene que ser estable o beta.',
            'Entrada 1 (1.2), cambio 1: «type» tiene que ser nuevo, mejorado, corregido.',
            'Entrada 1 (1.2), cambio 2: falta el texto.',
            'Entrada 3 (1.1.0): la versión está repetida.',
        ], $errors);

        file_put_contents($this->file, '{"versions": [');
        $this->asWaiter()->getJson('/api/about/novedades')->assertUnprocessable()->assertJsonPath('message', fn ($m) => str_contains($m, 'no es un JSON válido'));
        $this->actingAs(User::factory()->role(UserRole::Admin)->create(), 'web');
        Livewire::test(About::class)->assertOk()->assertDontSee('Qué trae la versión')->assertSee('Fabricante y comercializador');
    }

    public function test_new_creates_the_empty_entry_on_top_and_check_wants_its_changes(): void
    {
        $this->write([self::entry('1.1.6', '2026-12-10', [['nuevo', 'A']])]);

        $this->artisan('tpv:changelog:new', ['version' => 'v1.2.0', '--fecha' => '2027-01-09'])
            ->expectsOutputToContain('Entrada 1.2.0 creada')->expectsOutputToContain('git tag v1.2.0')->assertSuccessful();
        $saved = json_decode(file_get_contents($this->file), true);
        $this->assertSame(['version' => '1.2.0', 'date' => '2027-01-09', 'channel' => 'estable', 'changes' => []], $saved['versions'][0]);
        $this->assertSame('1.1.6', $saved['versions'][1]['version']);
        $this->assertStringContainsString("\n    \"versions\": [", file_get_contents($this->file));   // legible para editarlo a mano

        $this->artisan('tpv:changelog:check', ['version' => '1.2.0'])->expectsOutputToContain('no tiene cambios')->assertFailed();
        $this->artisan('tpv:changelog:check', ['version' => '1.3.0'])->expectsOutputToContain('tpv:changelog:new 1.3.0')->assertFailed();
        $this->artisan('tpv:changelog:check', ['version' => '1.1.6'])->expectsOutputToContain('no es la más nueva')->assertFailed();
        $this->artisan('tpv:changelog:check')->expectsOutputToContain('correcto (2 versiones)')->assertSuccessful();

        $this->artisan('tpv:changelog:new', ['version' => '1.2.0'])->expectsOutputToContain('ya tiene su entrada')->assertFailed();
        $this->artisan('tpv:changelog:new', ['version' => '1.1.9'])->expectsOutputToContain('anterior a la última')->assertFailed();
        $this->artisan('tpv:changelog:new', ['version' => '1.3'])->expectsOutputToContain('Versión no válida')->assertFailed();
        $this->artisan('tpv:changelog:new', ['version' => '1.3.0', '--beta' => true])->assertSuccessful();
        $this->assertSame('beta', Changelog::entries()[0]['channel']);
    }

    public function test_drafts_are_not_shown_nor_tagged_until_they_get_a_date(): void
    {
        $this->write([
            ['version' => '1.2.0', 'date' => null, 'channel' => 'estable', 'changes' => [['type' => 'nuevo', 'text' => 'Biblioteca de imágenes']]],
            self::entry('1.1.0', '2026-12-01', [['corregido', 'Uno']]),
        ]);

        // No sale en «Acerca de» ni en el aviso (ni siquiera en desarrollo).
        $this->assertSame('1.1.0', Changelog::forInstalled('dev')['current']['version']);
        $this->assertSame(['1.1.0'], array_column(Changelog::entries(), 'version'));
        $this->assertSame(['1.2.0'], array_column(Changelog::drafts(), 'version'));
        $this->artisan('tpv:changelog:check', ['version' => '1.2.0'])->expectsOutputToContain('es un borrador')->assertFailed();
        $this->artisan('tpv:changelog:check')->expectsOutputToContain('Borrador sin publicar: 1.2.0')->assertSuccessful();

        // Publicarlo enseña lo que lleva y pide confirmación.
        $this->artisan('tpv:changelog:new', ['version' => '1.2.0', '--fecha' => '2027-01-09'])
            ->expectsOutputToContain('Biblioteca de imágenes')
            ->expectsConfirmation('¿Se publican todos en la 1.2.0 con fecha 2027-01-09?', 'no')
            ->assertFailed();
        $this->assertSame(['1.2.0'], array_column(Changelog::drafts(), 'version'));   // sigue siendo borrador
        $this->artisan('tpv:changelog:new', ['version' => '1.2.0', '--fecha' => '2027-01-09'])
            ->expectsConfirmation('¿Se publican todos en la 1.2.0 con fecha 2027-01-09?', 'yes')
            ->assertSuccessful();
        $this->assertSame('2027-01-09', Changelog::find('1.2.0')['date']);
        $this->artisan('tpv:changelog:check', ['version' => '1.2.0'])->assertSuccessful();

        // Y se crean con --borrador.
        $this->artisan('tpv:changelog:new', ['version' => '1.3.0', '--borrador' => true])->expectsOutputToContain('Borrador 1.3.0')->assertSuccessful();
        $this->assertSame(['1.3.0'], array_column(Changelog::drafts(), 'version'));
        $this->assertSame('1.2.0', Changelog::forInstalled('dev')['current']['version']);
    }
}
