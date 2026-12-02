<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\BackupSettings;
use App\Models\Setting;
use App\Services\Backup\BackupSets;
use App\Support\BackupStatus;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use Tests\Feature\Filament\FilamentTestCase;

/** /admin → Copias de seguridad: copias de cada destino, retención configurable y avisos. */
class BackupListingTest extends FilamentTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/tpv-list-'.uniqid();
        File::ensureDirectoryExists($this->dir);
        config(['backup.path' => $this->dir, 'backup.remote' => null, 'tpv.updates.state_dir' => $this->dir.'/estado', 'app.timezone' => 'Europe/Madrid']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function set(string $at, string $reason, bool $complete = true): void
    {
        $prefix = 'tpv-'.CarbonImmutable::parse($at, 'Europe/Madrid')->format('Ymd-His')."-{$reason}";
        foreach (BackupSets::names($prefix) as $part => $name) {
            if ($complete || $part === 'dump') {
                file_put_contents("{$this->dir}/{$name}", str_repeat('x', 2000));
            }
        }
    }

    public function test_lists_the_backups_of_this_equipment_with_date_reason_size_and_state(): void
    {
        $this->set('2026-12-02 16:23:00', 'actualizacion');
        $this->set('2026-12-02 16:36:01', 'cierre_z');
        $this->set('2026-11-01 05:00:00', 'diaria', complete: false);

        Livewire::test(BackupSettings::class)
            ->assertSee('Copias disponibles')
            ->assertSee(['02/12/2026 16:36', 'Cierre Z', '02/12/2026 16:23', 'Antes de actualizar', '6 KB'])
            ->assertSee('se conserva hasta la próxima actualización correcta')
            ->assertSee('Incompleta (falta claves, archivos)');
    }

    public function test_remote_listing_on_demand(): void
    {
        config(['backup.remote' => 'copias:bella']);
        Process::fake(fn (PendingProcess $p) => Process::result(json_encode([
            ['Name' => 'tpv-20261202-163601-cierre_z.dump.age', 'Size' => 3000],
            ['Name' => 'tpv-20261202-163601-cierre_z.claves.env.age', 'Size' => 100],
            ['Name' => 'tpv-20261202-163601-cierre_z.archivos.tar.age', 'Size' => 900],
        ])));

        Livewire::test(BackupSettings::class)
            ->assertSee('Pulsa «Ver copias del destino remoto»')
            ->callAction(TestAction::make('listRemote')->schemaComponent('backup-list', 'form'))
            ->assertSee(['02/12/2026 16:36', 'Cierre Z', 'Completa']);
        Process::assertRan(fn (PendingProcess $p) => $p->command[0] === 'rclone' && $p->command[1] === 'lsjson');
    }

    public function test_retention_fields_are_saved(): void
    {
        Setting::current()->update(['backup_age_recipient' => 'age1ql3z7hjy54pw3hyww5ayyfg7zqgvc7w3j2elw8zmrj2kg5sfn9aqmcac8p', 'backup_remote_type' => 's3',
            'backup_s3_endpoint' => 'https://s3.example.com', 'backup_s3_bucket' => 'copias', 'backup_s3_access_key' => 'AK', 'backup_s3_secret_key' => 'SK']);
        Livewire::test(BackupSettings::class)
            ->assertFormSet(['backup_keep_daily' => 7, 'backup_keep_weekly' => 4, 'backup_keep_monthly' => 12])
            ->fillForm(['backup_keep_daily' => 10, 'backup_keep_weekly' => 6, 'backup_keep_monthly' => 24])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['daily' => 10, 'weekly' => 6, 'monthly' => 24], BackupSets::keep());
    }

    public function test_low_disk_space_warns_in_admin_and_in_tpv_estado(): void
    {
        config(['backup.min_free_percent' => 101]);   // siempre por debajo
        $this->assertStringContainsString('Queda poco espacio en el disco del equipo', BackupStatus::warning());

        Artisan::call('tpv:estado', ['--json' => true]);
        $json = json_decode(trim(Artisan::output()), true);
        $this->assertIsInt($json['disco_libre_pct']);
        $this->assertStringContainsString('Queda poco espacio', $json['aviso_copias']);
    }
}
