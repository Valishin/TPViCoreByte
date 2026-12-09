<?php

namespace App\Services\Backup;

use App\Models\BackupRun;
use App\Services\Tickets\NumberingRecovery;
use App\Services\Updates\UpdateStatus;
use App\Support\EquipmentId;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use RuntimeException;
use Throwable;

/**
 * Copias de seguridad (todo lo necesario para levantar el TPV en otro equipo). Cada copia,
 * tres ficheros cifrados con age (clave pública) y el mismo prefijo (BackupSets):
 *   tpv-AAAAMMDD-HHMMSS-motivo.dump.age          pg_dump -Fc (sin pasar sin cifrar por el disco)
 *   tpv-AAAAMMDD-HHMMSS-motivo.claves.env.age    APP_KEY y demás claves (sin ellas no se leen
 *                                                los datos cifrados de la base de datos)
 *   tpv-AAAAMMDD-HHMMSS-motivo.archivos.tar.age  storage/app (logo, fondos de las salas…)
 * → retención en el equipo → disco aparte (USB) si se ha elegido uno → destino remoto
 * (rclone). Cada destino aplica la misma retención a lo que TIENE (no es un espejo: un equipo
 * vacío o reinstalado no borra el historial de los demás destinos).
 * La clave privada no está en el equipo: si lo roban, las copias no se pueden leer.
 */
class BackupService
{
    public const PATTERN = '/^tpv-(\d{8})-(\d{6})-[a-z_]+\.dump\.age$/';

    /** Lo que va al disco aparte y al destino remoto: copias de la base de datos, claves y archivos. */
    public const ALL_PATTERN = '/^tpv-.+\.age$/';

    /** Copias a mano (/admin, tpv:backup --reason=manual|prueba): no con una actualización pedida o en marcha. */
    public const MANUAL_REASONS = ['manual', 'prueba'];

    public function run(string $reason): BackupRun
    {
        if (in_array($reason, self::MANUAL_REASONS, true)) {
            app(UpdateStatus::class)->assertNotInProgress();
        }
        $recipient = BackupDestination::recipient();
        $dir = config('backup.path');
        $prefix = 'tpv-'.now()->format('Ymd-His')."-{$reason}";
        $names = BackupSets::names($prefix);
        $file = $names['dump'];
        $run = BackupRun::create(['reason' => $reason, 'file' => $file, 'status' => 'error', 'remote_status' => 'pendiente',
            'disk_status' => BackupDisk::chosen() ? 'pendiente' : 'sin_disco']);

        try {
            if (! $recipient || ! str_starts_with($recipient, 'age1')) {
                throw new RuntimeException('Falta la clave pública age (/admin → Copias de seguridad): las copias no se guardan sin cifrar.');
            }
            File::ensureDirectoryExists($dir);
            $db = config('database.connections.pgsql');
            $target = "{$dir}/{$file}";

            rescue(fn () => NumberingRecovery::claim());   // de qué equipo es la copia: al restaurarla en otro, se pregunta la numeración

            // pg_dump | age: el volcado sin cifrar nunca toca el disco.
            // bash (no sh/dash): pipefail para que un fallo de pg_dump no deje una copia vacía.
            $result = Process::timeout(900)
                ->env(['PGPASSWORD' => $db['password']])
                ->run(['bash', '-c', sprintf(
                    'set -o pipefail; pg_dump -h %s -p %s -U %s -d %s -Fc --no-owner --no-acl | age -r %s -o %s',
                    escapeshellarg($db['host']), escapeshellarg((string) $db['port']), escapeshellarg($db['username']),
                    escapeshellarg($db['database']), escapeshellarg($recipient), escapeshellarg($target),
                )]);
            if (! $result->successful()) {
                File::delete($target);
                throw new RuntimeException(trim($result->errorOutput()) ?: 'pg_dump o age han fallado.');
            }

            // Las claves y los archivos de ESTE momento, con el mismo prefijo que la base de datos.
            $this->saveKeys($recipient, $dir, $names['claves']);
            $this->saveFiles($recipient, $dir, $names['archivos']);

            $run->update(['status' => 'ok', 'size' => File::size($target), 'remote_status' => BackupDestination::remote() ? 'pendiente' : 'sin_destino']);
            $this->rotate();
        } catch (Throwable $e) {
            $run->update(['error' => $e->getMessage()]);

            return $run;
        }

        $this->copyToDisk();
        $this->upload();

        return $run->refresh();
    }

    /** Claves de la instalación (las del .env), cifradas: sin la APP_KEY no se leen los datos cifrados de la copia. */
    private function saveKeys(string $recipient, string $dir, string $name): void
    {
        $values = [
            'APP_KEY' => config('app.key'),
            'DB_PASSWORD' => config('database.connections.pgsql.password'),
            'REVERB_APP_ID' => config('broadcasting.connections.reverb.app_id'),
            'REVERB_APP_KEY' => config('broadcasting.connections.reverb.key'),
            'REVERB_APP_SECRET' => config('broadcasting.connections.reverb.secret'),
            'TPV_INSTALL_MODE' => config('tpv.install_mode'),
        ];
        $text = '# Claves del TPV ('.now()->format('d/m/Y H:i')."): van en /opt/tpv/.env al restaurar en otro equipo.\n";
        foreach ($values as $key => $value) {
            $text .= "{$key}={$value}\n";
        }
        // Solo informativo: en otro equipo, el número de instalación es el nuevo (no se puede repetir nunca, FAQ 4 de la AEAT).
        $text .= '# Número de instalación de VERI*FACTU de aquel equipo (NO copiarlo a otro): '.config('verifactu.installation_number')."\n";
        $this->encrypt(['age', '-r', $recipient, '-o', "{$dir}/{$name}.tmp"], $text, 'las claves');
        File::move("{$dir}/{$name}.tmp", "{$dir}/{$name}");
    }

    /** Archivos de la app (logo…), sin impresiones simuladas, exportaciones ni temporales. */
    private function saveFiles(string $recipient, string $dir, string $name): void
    {
        $out = "{$dir}/{$name}.tmp";
        $this->encrypt(['bash', '-c', sprintf(
            'set -o pipefail; tar -C %s -cf - --exclude=./private/prints --exclude=./private/exports --exclude=./private/livewire-tmp --exclude=./private/numeracion --exclude=./private/instalacion . | age -r %s -o %s',
            escapeshellarg(storage_path('app')), escapeshellarg($recipient), escapeshellarg($out),
        )], null, 'los archivos');
        File::move($out, "{$dir}/{$name}");
    }

    private function encrypt(array $command, ?string $input, string $what): void
    {
        $process = Process::timeout(300);
        $result = ($input === null ? $process : $process->input($input))->run($command);
        if (! $result->successful()) {
            throw new RuntimeException("No se han podido cifrar {$what}: ".(trim($result->errorOutput()) ?: 'error desconocido'));
        }
    }

    /**
     * Disco aparte (USB): copia las copias que le falten y aplica en él la misma retención
     * (BackupSets) a lo que TIENE: no es un espejo, así que un equipo vacío o reinstalado no
     * borra su historial. La carpeta lleva equipo.json: si es de otro equipo, no se copia ni
     * se borra nada y se avisa. Sin disco conectado, las copias quedan «no_conectado» y se
     * copian en cuanto se conecte (tpv:backup --disk-only cada 15 min).
     *
     * @return bool|null null si no hay disco elegido
     */
    public function copyToDisk(): ?bool
    {
        if (! BackupDisk::chosen()) {
            return null;
        }
        $pending = BackupRun::query()->where('status', 'ok')->whereIn('disk_status', ['pendiente', 'error', 'no_conectado', 'sin_disco']);
        $target = BackupDisk::target();
        if (! $target) {
            (clone $pending)->update(['disk_status' => 'no_conectado']);

            return false;
        }

        try {
            File::ensureDirectoryExists($target);
            $owner = EquipmentId::owner(is_file("{$target}/equipo.json") ? (string) File::get("{$target}/equipo.json") : null);
            if (is_string($owner)) {
                throw new BackupFolderConflict("La carpeta del disco de copias ({$target}) es {$owner}: no se copia ni se borra nada. Elige otro disco o carpeta.");
            }
            if ($owner === null) {
                File::put("{$target}/equipo.json", EquipmentId::manifest());
            }

            $local = self::listDir(config('backup.path'));
            $onDisk = self::listDir($target);
            $needed = array_filter($local, fn ($size, $name) => ($onDisk[$name] ?? null) !== $size, ARRAY_FILTER_USE_BOTH);
            $free = @disk_free_space($target);
            if ($free !== false && array_sum($needed) > $free) {
                throw new RuntimeException('El disco de copias está lleno: libera espacio o cambia de disco.');
            }
            foreach (array_keys($needed) as $name) {
                // Primero a un temporal y luego se renombra: nunca queda una copia a medias con su nombre.
                File::copy(config('backup.path')."/{$name}", "{$target}/.{$name}.tmp");
                File::move("{$target}/.{$name}.tmp", "{$target}/{$name}");
            }
            foreach (BackupSets::toDelete(self::listDir($target)) as $name) {
                File::delete("{$target}/{$name}");
            }
            File::put("{$target}/LEEME.txt", self::readme());
            self::setConflict('disco', null);
            (clone $pending)->update(['disk_status' => 'copiada', 'disk_at' => now(), 'error' => null]);

            return true;
        } catch (Throwable $e) {
            if ($e instanceof BackupFolderConflict) {
                self::setConflict('disco', $e->getMessage());
            }
            (clone $pending)->update(['disk_status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            return false;
        }
    }

    /** Aviso de carpeta de otro equipo («disco» o «remoto»), o null. */
    public static function conflict(string $where): ?string
    {
        return Cache::get("backup.conflicto.{$where}");
    }

    private static function setConflict(string $where, ?string $message): void
    {
        $message ? Cache::forever("backup.conflicto.{$where}", $message) : Cache::forget("backup.conflicto.{$where}");
    }

    private static function readme(): string
    {
        return <<<'TXT'
            Copias de seguridad del TPV (iCOREBYTE). Todo va cifrado con age: sin la
            clave privada (la que se guardó fuera del equipo) no se pueden leer.

            Cada copia son tres ficheros con la misma fecha, hora y motivo:
              tpv-AAAAMMDD-HHMMSS-motivo.dump.age          base de datos
              tpv-AAAAMMDD-HHMMSS-motivo.claves.env.age    claves de la instalación (APP_KEY…)
              tpv-AAAAMMDD-HHMMSS-motivo.archivos.tar.age  archivos (logo, fondos de las salas…)
            equipo.json: de qué equipo es esta carpeta (no la uses para otro).

            Restaurar en un equipo nuevo: instalar el TPV, poner APP_KEY y REVERB_*
            del …claves.env.age de esa copia en /opt/tpv/.env (DB_PASSWORD no) y,
            con la clave privada:
              sudo tpv-restore tpv-…dump.age --identity clave-privada-age.txt
            (restaura también los archivos de esa misma copia si están al lado)
            Guía completa: docs/instalacion-minipc.md (Copias de seguridad).
            Soporte: iCOREBYTE · 678 758 210 · info@icorebyte.com
            TXT;
    }

    /** ¿La última copia correcta tiene más de $hours horas (o no hay ninguna)? */
    public function isOlderThan(int $hours): bool
    {
        $last = BackupRun::query()->where('status', 'ok')->latest('id')->first();

        return ! $last || $last->created_at->lt(now()->subHours($hours));
    }

    /**
     * Destino remoto: comprueba que la carpeta es de este equipo (equipo.json), sube con
     * `rclone copy` (nunca borra) lo que falte y aplica la retención a lo que HAY allí,
     * borrando uno a uno solo ficheros tpv-*.age de esta carpeta. Un equipo vacío o
     * reinstalado no borra el historial. Sin internet falla y se reintenta cada hora.
     */
    public function upload(): bool
    {
        $remote = BackupDestination::remote();
        if (! $remote) {
            return false;
        }
        $pending = BackupRun::query()->where('status', 'ok')->whereIn('remote_status', ['pendiente', 'error']);
        if (! (clone $pending)->exists()) {
            return true;
        }

        try {
            // La primera vez la carpeta aún no existe: vacía (la crea rclone copy).
            $names = $this->rclone(['lsf', $remote, '--files-only', '--max-depth', '1'], 'No se puede leer el destino remoto', missingOk: true);
            $hasManifest = in_array('equipo.json', preg_split('/\R/', trim($names)), true);
            $owner = $hasManifest ? EquipmentId::owner($this->rclone(['cat', "{$remote}/equipo.json"], 'No se puede leer equipo.json del destino')) : null;
            if (is_string($owner)) {
                throw new BackupFolderConflict("La carpeta remota ({$remote}) es {$owner}: no se sube ni se borra nada. Revisa la carpeta en /admin → Copias de seguridad.");
            }

            $this->rclone(['copy', config('backup.path'), $remote, '--include', 'tpv-*.age',
                '--retries', '3', '--low-level-retries', '5', '--contimeout', '20s'], 'No se ha podido subir', 1800);
            if ($owner === null) {
                $this->rclone(['rcat', "{$remote}/equipo.json"], 'No se ha podido dejar equipo.json en el destino', 120, EquipmentId::manifest());
            }

            $cleanup = null;
            try {
                foreach (BackupSets::toDelete($this->remoteFiles($remote)) as $name) {
                    $this->rclone(['deletefile', "{$remote}/{$name}"], "No se ha podido borrar {$name}");
                }
            } catch (Throwable $e) {
                $cleanup = 'Subida bien, pero no se han podido borrar las copias antiguas del destino: '.$e->getMessage();
            }
            self::setConflict('remoto', null);
            (clone $pending)->update(['remote_status' => 'subida', 'remote_at' => now(), 'error' => $cleanup ? mb_substr($cleanup, 0, 1000) : null]);

            return true;
        } catch (Throwable $e) {
            if ($e instanceof BackupFolderConflict) {
                self::setConflict('remoto', $e->getMessage());
            }
            (clone $pending)->update(['remote_status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 1000)]);

            return false;
        }
    }

    /** Copias del destino remoto (nombre => tamaño). @return array<string, int> */
    public function remoteFiles(?string $remote = null): array
    {
        $remote ??= BackupDestination::remote();
        $json = $this->rclone(['lsjson', $remote, '--files-only', '--max-depth', '1', '--include', 'tpv-*.age'], 'No se pueden listar las copias del destino', missingOk: true);
        $files = [];
        foreach ((array) json_decode($json, true) as $f) {
            if (isset($f['Name']) && BackupSets::managed($f['Name'])) {
                $files[$f['Name']] = (int) ($f['Size'] ?? 0);
            }
        }

        return $files;
    }

    /** rclone con el destino de /admin; devuelve la salida o lanza con el error. */
    private function rclone(array $args, string $what, int $timeout = 120, ?string $input = null, bool $missingOk = false): string
    {
        $process = Process::timeout($timeout)->env(BackupDestination::env());
        $result = ($input === null ? $process : $process->input($input))->run(['rclone', ...$args]);
        // rclone: código 3 = la carpeta no existe.
        if ($missingOk && ($result->exitCode() === 3 || str_contains(strtolower($result->errorOutput()), 'directory not found'))) {
            return '';
        }
        if (! $result->successful()) {
            throw new RuntimeException($what.': '.(trim($result->errorOutput()) ?: 'error de rclone'));
        }

        return $result->output();
    }

    /** Ficheros de copias de una carpeta (nombre => tamaño). @return array<string, int> */
    public static function listDir(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }

        return collect(File::files($dir))->filter(fn ($f) => BackupSets::managed($f->getFilename()))
            ->mapWithKeys(fn ($f) => [$f->getFilename() => $f->getSize()])->all();
    }

    /**
     * Retención en el equipo (BackupSets): 48 h, diarias, semanales, mensuales y la previa a
     * la actualización. Solo borra ficheros de copias del TPV.
     *
     * @return list<string> ficheros borrados
     */
    public function rotate(): array
    {
        $dir = config('backup.path');
        $deleted = BackupSets::toDelete(self::listDir($dir));
        foreach ($deleted as $name) {
            File::delete("{$dir}/{$name}");
        }

        return $deleted;
    }
}
