<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\Backup\BackupService;
use App\Services\Backup\BackupSets;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Retención de las copias (la misma en el equipo, el disco aparte y el remoto): todas las
 * de las últimas 48 h, 7 diarias, 4 semanales y 12 mensuales (configurable en /admin), la
 * previa a cada actualización hasta la siguiente correcta, y cada copia con sus tres ficheros.
 */
class BackupRetentionTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $state;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSettings();
        $this->dir = sys_get_temp_dir().'/tpv-ret-'.uniqid();
        $this->state = sys_get_temp_dir().'/tpv-ret-estado-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        File::ensureDirectoryExists($this->state);
        config(['backup.path' => $this->dir, 'tpv.updates.state_dir' => $this->state, 'app.timezone' => 'Europe/Madrid']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->state);
        parent::tearDown();
    }

    /** Una copia completa (los tres ficheros) con fecha y motivo. */
    private function set(string $at, string $reason = 'diaria'): string
    {
        $prefix = 'tpv-'.CarbonImmutable::parse($at, 'Europe/Madrid')->format('Ymd-His')."-{$reason}";
        foreach (BackupSets::names($prefix) as $name) {
            file_put_contents("{$this->dir}/{$name}", 'cifrado');
        }

        return $prefix;
    }

    /** Prefijos que quedan en el equipo. @return list<string> */
    private function left(): array
    {
        return collect(BackupSets::group(BackupService::listDir($this->dir)))->pluck('prefix')->sort()->values()->all();
    }

    private function rotateAt(string $now): array
    {
        $this->travelTo(CarbonImmutable::parse($now, 'Europe/Madrid'));

        return app(BackupService::class)->rotate();
    }

    private function updateOk(string $inicio): void
    {
        file_put_contents("{$this->state}/ultima-ok.json", json_encode(['version' => '1.1.0', 'inicio' => CarbonImmutable::parse($inicio, 'Europe/Madrid')->toIso8601String()]));
    }

    public function test_same_day_update_and_z_close_both_survive(): void
    {
        // Lo de la prueba del taller: actualización a las 16:23 y cierre Z a las 16:36, el mismo día.
        $update = $this->set('2026-12-02 16:23:00', 'actualizacion');
        $z = $this->set('2026-12-02 16:36:01', 'cierre_z');

        $this->rotateAt('2026-12-02 16:37');

        $this->assertSame([$update, $z], $this->left());
    }

    public function test_all_backups_of_the_last_48_hours_then_one_per_day(): void
    {
        $sets = [];
        foreach (['2026-11-28 05:00', '2026-11-28 23:30', '2026-11-29 05:00', '2026-11-29 23:30', '2026-11-30 05:00', '2026-11-30 23:30',
            '2026-12-01 05:00', '2026-12-01 23:30'] as $at) {
            $sets[$at] = $this->set($at, str_ends_with($at, '05:00') ? 'diaria' : 'cierre_z');
        }

        $this->rotateAt('2026-12-02 08:00');   // 48 h atrás: 2026-11-30 08:00

        $left = $this->left();
        foreach (['2026-11-30 23:30', '2026-12-01 05:00', '2026-12-01 23:30'] as $at) {
            $this->assertContains($sets[$at], $left, "{$at}: dentro de las 48 h.");
        }
        // Antes de las 48 h, solo la última de cada día.
        $this->assertContains($sets['2026-11-29 23:30'], $left);
        $this->assertNotContains($sets['2026-11-29 05:00'], $left);
        $this->assertNotContains($sets['2026-11-28 05:00'], $left);
        $this->assertNotContains($sets['2026-11-30 05:00'], $left, 'Fuera de las 48 h y no es la última del día.');
    }

    public function test_daily_weekly_and_monthly_with_the_default_7_4_12(): void
    {
        // Una copia al día durante 400 días.
        $end = CarbonImmutable::parse('2026-12-02 05:00', 'Europe/Madrid');
        foreach (range(0, 399) as $d) {
            $this->set($end->subDays($d)->toDateTimeString());
        }

        $this->rotateAt('2026-12-02 06:00');

        $left = collect($this->left());
        $this->assertGreaterThanOrEqual(12, $left->count());
        $this->assertLessThanOrEqual(7 + 4 + 12, $left->count());
        // Los 7 últimos días…
        foreach (range(0, 6) as $d) {
            $this->assertContains('tpv-'.$end->subDays($d)->format('Ymd-His').'-diaria', $left->all());
        }
        // …y la más antigua, la del mes 12 contando el actual (la última de enero de 2026).
        $this->assertSame('tpv-20260131-050000-diaria', $left->first());
        // Cada copia con sus tres ficheros.
        $this->assertCount($left->count() * 3, BackupService::listDir($this->dir));
    }

    public function test_retention_is_configurable_in_admin(): void
    {
        Setting::current()->update(['backup_keep_daily' => 2, 'backup_keep_weekly' => 1, 'backup_keep_monthly' => 1]);
        $end = CarbonImmutable::parse('2026-12-20 05:00', 'Europe/Madrid');
        foreach (range(0, 30) as $d) {
            $this->set($end->subDays($d)->toDateTimeString());
        }

        $this->rotateAt('2026-12-25 06:00');   // nada en las últimas 48 h

        // 2 diarias (20 y 19), 1 semanal (la de la semana del 20, ya contada) y 1 mensual (diciembre, ya contada).
        $this->assertSame(['tpv-20261219-050000-diaria', 'tpv-20261220-050000-diaria'], $this->left());
        $this->assertSame(['daily' => 2, 'weekly' => 1, 'monthly' => 1], BackupSets::keep());
    }

    public function test_update_backup_is_kept_until_the_next_successful_update(): void
    {
        $u1 = $this->set('2026-11-10 03:10', 'actualizacion');
        $this->updateOk('2026-11-10 03:09');
        // Muchos cierres después (una copia al día hasta hoy)…
        foreach (range(11, 30) as $day) {
            $this->set("2026-11-{$day} 23:30", 'cierre_z');
        }
        $this->rotateAt('2026-12-01 08:00');
        $this->assertContains($u1, $this->left(), 'Previa a la última actualización correcta: se queda (no es la última del día ni de la semana…).');

        // Otra actualización que FALLA: las dos se quedan.
        $u2 = $this->set('2026-12-01 03:10', 'actualizacion');
        $this->rotateAt('2026-12-04 08:00');
        $this->assertContains($u1, $this->left());
        $this->assertContains($u2, $this->left());

        // Una correcta: la de la 1.ª se libera (vuelve a la regla normal y ya no es la última de nada).
        $u3 = $this->set('2026-12-04 03:10', 'actualizacion');
        $this->updateOk('2026-12-04 03:09');
        $this->set('2026-12-04 23:00', 'cierre_z');
        $this->rotateAt('2026-12-07 08:00');
        $left = $this->left();
        $this->assertNotContains($u1, $left);
        $this->assertContains($u3, $left, 'La previa a la nueva actualización correcta.');
    }

    public function test_without_any_successful_update_the_last_update_backup_is_kept(): void
    {
        $u = $this->set('2026-11-01 03:10', 'actualizacion');
        $this->set('2026-11-01 23:30', 'cierre_z');

        $this->rotateAt('2026-12-01 08:00');

        $this->assertContains($u, $this->left());
    }

    public function test_old_undated_keys_and_files_are_removed_once_there_is_a_complete_dated_backup(): void
    {
        file_put_contents("{$this->dir}/tpv-claves.env.age", 'x');
        file_put_contents("{$this->dir}/tpv-archivos.tar.age", 'x');
        file_put_contents("{$this->dir}/tpv-20261101-050000-diaria.dump.age", 'x');   // copia antigua, solo la base de datos
        file_put_contents("{$this->dir}/otra-cosa.txt", 'x');

        $this->rotateAt('2026-11-01 06:00');
        $this->assertFileExists("{$this->dir}/tpv-claves.env.age", 'Sin una copia completa con fecha, se quedan.');

        $this->set('2026-11-01 23:30', 'cierre_z');
        $this->rotateAt('2026-11-02 06:00');
        $this->assertFileDoesNotExist("{$this->dir}/tpv-claves.env.age");
        $this->assertFileDoesNotExist("{$this->dir}/tpv-archivos.tar.age");
        $this->assertFileExists("{$this->dir}/otra-cosa.txt", 'Solo se tocan ficheros de copias del TPV.');
    }

    public function test_a_backup_is_kept_or_deleted_whole(): void
    {
        $old = $this->set('2026-10-01 05:00');
        $this->set('2026-10-01 23:00', 'cierre_z');   // la última del 1/10 (la de las 05:00 sobra)

        $this->rotateAt('2026-10-10 06:00');

        foreach (BackupSets::names($old) as $name) {
            $this->assertFileDoesNotExist("{$this->dir}/{$name}");
        }
    }
}
