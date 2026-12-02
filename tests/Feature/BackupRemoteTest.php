<?php

namespace Tests\Feature;

use App\Models\BackupRun;
use App\Services\Backup\BackupService;
use App\Services\Backup\BackupSets;
use App\Support\BackupStatus;
use App\Support\EquipmentId;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Destino remoto: sube con rclone copy (nunca sync), aplica la retención a lo que hay allí,
 * solo borra ficheros tpv-*.age de su carpeta, y la carpeta es de un solo equipo (equipo.json).
 * rclone se simula sobre una carpeta real ($this->remote).
 */
class BackupRemoteTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private string $remote;

    private bool $offline = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createSettings();
        $this->dir = sys_get_temp_dir().'/tpv-rem-'.uniqid();
        $this->remote = sys_get_temp_dir().'/tpv-rem-destino-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        config(['backup.path' => $this->dir, 'backup.age_recipient' => 'age1'.str_repeat('q', 58), 'backup.remote' => 'copias:bella',
            'tpv.updates.state_dir' => $this->dir.'/estado', 'app.timezone' => 'Europe/Madrid']);
        $this->fake();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory($this->remote);
        @unlink(EquipmentId::path());
        parent::tearDown();
    }

    private function path(string $remote): string
    {
        return $this->remote.substr($remote, strlen('copias:bella'));
    }

    /** pg_dump/age escriben su salida; rclone trabaja sobre $this->remote. */
    private function fake(): void
    {
        Process::fake(function (PendingProcess $p) {
            $cmd = $p->command;
            if (is_array($cmd) && $cmd[0] === 'rclone') {
                if ($this->offline) {
                    return Process::result('', 'Failed to create file system: dial tcp: no such host', 1);
                }
                [$op, $target] = [$cmd[1], $cmd[2]];
                switch ($op) {
                    case 'lsf':
                        return is_dir($this->remote)
                            ? Process::result(implode("\n", array_map(fn ($f) => $f->getFilename(), File::files($this->remote))))
                            : Process::result('', 'error listing: directory not found', 3);
                    case 'cat':
                        return Process::result((string) @file_get_contents($this->path($target)));
                    case 'rcat':
                        File::ensureDirectoryExists($this->remote);
                        file_put_contents($this->path($target), (string) $p->input);

                        return Process::result('');
                    case 'copy':
                        File::ensureDirectoryExists($this->remote);
                        foreach (File::files($target) as $f) {
                            if (fnmatch('tpv-*.age', $f->getFilename())) {
                                File::copy($f->getPathname(), "{$this->remote}/{$f->getFilename()}");
                            }
                        }

                        return Process::result('');
                    case 'lsjson':
                        $list = is_dir($this->remote) ? collect(File::files($this->remote))->filter(fn ($f) => fnmatch('tpv-*.age', $f->getFilename()))
                            ->map(fn ($f) => ['Name' => $f->getFilename(), 'Size' => $f->getSize()])->values()->all() : [];

                        return Process::result(json_encode($list));
                    case 'deletefile':
                        @unlink($this->path($target));

                        return Process::result('');
                }

                return Process::result('', "operación no simulada: {$op}", 1);
            }
            $command = is_array($cmd) ? implode(' ', $cmd) : $cmd;
            if (preg_match("/-o '([^']+)'/", $command, $m) || preg_match('/-o (\S+)/', $command, $m)) {
                file_put_contents($m[1], 'cifrado');
            }

            return Process::result('');
        });
    }

    private function remoteSets(): array
    {
        return collect(BackupSets::group(BackupService::listDir($this->remote)))->pluck('prefix')->sort()->values()->all();
    }

    private function set(string $dir, string $at, string $reason = 'diaria'): string
    {
        File::ensureDirectoryExists($dir);
        $prefix = 'tpv-'.CarbonImmutable::parse($at, 'Europe/Madrid')->format('Ymd-His')."-{$reason}";
        foreach (BackupSets::names($prefix) as $name) {
            file_put_contents("{$dir}/{$name}", 'cifrado');
        }

        return $prefix;
    }

    public function test_first_upload_creates_the_folder_with_equipo_json_and_uses_copy_not_sync(): void
    {
        $run = app(BackupService::class)->run('cierre_z');

        $this->assertSame('subida', $run->remote_status);
        $prefix = substr($run->file, 0, -strlen('.dump.age'));
        $this->assertSame([$prefix], $this->remoteSets(), 'La copia completa: base de datos, claves y archivos.');
        $this->assertSame(EquipmentId::get(), json_decode(file_get_contents("{$this->remote}/equipo.json"), true)['id']);
        Process::assertRan(fn (PendingProcess $p) => $p->command[0] === 'rclone' && $p->command[1] === 'copy');
        Process::assertNotRan(fn (PendingProcess $p) => is_array($p->command) && $p->command[0] === 'rclone' && $p->command[1] === 'sync');
    }

    public function test_the_remote_keeps_its_own_history_even_if_the_equipment_is_empty(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00', 'Europe/Madrid'));
        $older = $this->set($this->remote, '2026-11-20 23:30', 'cierre_z');   // historial que solo está en el remoto
        file_put_contents("{$this->remote}/equipo.json", EquipmentId::manifest());

        app(BackupService::class)->run('arranque');   // equipo reinstalado: /backups vacío

        $this->assertContains($older, $this->remoteSets(), 'Con sync se habría borrado.');
        $this->assertCount(2, $this->remoteSets());
    }

    public function test_retention_on_the_remote_deletes_only_tpv_backups_of_its_folder(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:00', 'Europe/Madrid'));
        File::ensureDirectoryExists($this->remote);
        file_put_contents("{$this->remote}/equipo.json", EquipmentId::manifest());
        $keep = $this->set($this->remote, '2026-11-25 23:30', 'cierre_z');
        $drop = $this->set($this->remote, '2026-11-25 05:00');   // no es la última del día
        file_put_contents("{$this->remote}/notas-del-gestor.pdf", 'x');
        file_put_contents("{$this->remote}/tpv-claves.env.age", 'antigua sin fecha');

        app(BackupService::class)->run('cierre_z');

        $sets = $this->remoteSets();
        $this->assertContains($keep, $sets);
        $this->assertNotContains($drop, $sets);
        $this->assertFileExists("{$this->remote}/notas-del-gestor.pdf", 'Solo se borran ficheros tpv-*.age.');
        $this->assertFileDoesNotExist("{$this->remote}/tpv-claves.env.age", 'La antigua sin fecha, fuera: ya hay copias completas.');
        Process::assertRan(fn (PendingProcess $p) => $p->command[0] === 'rclone' && $p->command[1] === 'deletefile'
            && str_ends_with($p->command[2], "{$drop}.dump.age"));
    }

    public function test_folder_of_another_equipment_is_not_touched_and_warns(): void
    {
        File::ensureDirectoryExists($this->remote);
        file_put_contents("{$this->remote}/equipo.json", json_encode(['id' => 'tpv-otroequipo01', 'nombre' => 'Bar Y']));
        $theirs = $this->set($this->remote, '2026-01-01 05:00');

        $run = app(BackupService::class)->run('cierre_z');

        $this->assertSame('error', $run->remote_status);
        $this->assertStringContainsString('es del equipo tpv-otroequipo01 («Bar Y»)', $run->error);
        $this->assertSame([$theirs], $this->remoteSets(), 'Ni se sube ni se borra nada.');
        $this->assertStringContainsString('es del equipo tpv-otroequipo01', BackupService::conflict('remoto'));
        $this->assertStringContainsString('es del equipo tpv-otroequipo01', BackupStatus::warning());
        Process::assertNotRan(fn (PendingProcess $p) => is_array($p->command) && $p->command[0] === 'rclone' && in_array($p->command[1], ['copy', 'deletefile'], true));
    }

    public function test_offline_then_uploaded_when_the_connection_comes_back(): void
    {
        $this->offline = true;
        $run = app(BackupService::class)->run('cierre_z');
        $this->assertSame('error', $run->remote_status);

        $this->offline = false;
        $this->assertTrue(app(BackupService::class)->upload());
        $this->assertSame('subida', $run->refresh()->remote_status);
        $this->assertCount(1, $this->remoteSets());
        $this->assertNull(BackupService::conflict('remoto'));
        $this->assertSame(1, BackupRun::query()->count());
    }
}
