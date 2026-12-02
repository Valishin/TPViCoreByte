<?php

namespace App\Services\Backup;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Copias completas y su retención (la misma en el equipo, el disco aparte y el remoto).
 *
 * Una copia = tres ficheros con el mismo prefijo (fecha, hora y motivo):
 *   tpv-AAAAMMDD-HHMMSS-motivo.dump.age          base de datos
 *   tpv-AAAAMMDD-HHMMSS-motivo.claves.env.age    claves de la instalación de ese momento
 *   tpv-AAAAMMDD-HHMMSS-motivo.archivos.tar.age  archivos (logo, fondos de las salas…) de ese momento
 * Se conservan o se borran juntos. Se conservan:
 *   - todas las de las últimas 48 h;
 *   - la más reciente de cada uno de los últimos N días, N semanas y N meses (/admin);
 *   - las previas a una actualización («actualizacion») desde la última actualización
 *     correcta: la de esa actualización hasta la siguiente correcta, aunque haya cierres Z
 *     entremedio (y las de actualizaciones posteriores que fallaron).
 * Los antiguos tpv-claves.env.age / tpv-archivos.tar.age (sin fecha) se borran en cuanto hay
 * una copia completa con fecha en ese mismo destino.
 */
final class BackupSets
{
    public const FILE = '/^tpv-(\d{8})-(\d{6})-([a-z_]+)\.(dump|claves\.env|archivos\.tar)\.age$/';

    public const LEGACY = ['tpv-claves.env.age', 'tpv-archivos.tar.age'];

    public const PARTS = ['dump' => 'dump.age', 'claves' => 'claves.env.age', 'archivos' => 'archivos.tar.age'];

    public const RECENT_HOURS = 48;

    /** Nombres de los tres ficheros de una copia. @return array{dump: string, claves: string, archivos: string} */
    public static function names(string $prefix): array
    {
        return array_map(fn ($suffix) => "{$prefix}.{$suffix}", self::PARTS);
    }

    /** ¿Es un fichero de copia que gestiona el TPV (y solo esos se borran)? */
    public static function managed(string $name): bool
    {
        return (bool) preg_match(self::FILE, $name) || in_array($name, self::LEGACY, true);
    }

    /** Retención configurada en /admin (o en el .env). @return array{daily: int, weekly: int, monthly: int} */
    public static function keep(?Setting $s = null): array
    {
        $s ??= Setting::query()->first();
        $pick = fn (string $tier, ?int $value) => max(1, (int) ($value ?: config("backup.keep.{$tier}")));

        return [
            'daily' => $pick('daily', $s?->backup_keep_daily),
            'weekly' => $pick('weekly', $s?->backup_keep_weekly),
            'monthly' => $pick('monthly', $s?->backup_keep_monthly),
        ];
    }

    /** Inicio de la última actualización correcta (la deja tpv-update en ultima-ok.json). */
    public static function lastOkUpdate(): ?CarbonImmutable
    {
        $file = rtrim((string) config('tpv.updates.state_dir'), '/').'/ultima-ok.json';
        $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        try {
            return isset($data['inicio']) ? CarbonImmutable::parse($data['inicio']) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Agrupa ficheros (nombre => tamaño) en copias, de la más reciente a la más antigua.
     *
     * @param  array<string, int>  $files
     * @return list<array{prefix: string, at: CarbonImmutable, reason: string, files: array<string, int>, size: int, complete: bool}>
     */
    public static function group(array $files): array
    {
        $sets = [];
        foreach ($files as $name => $size) {
            if (! preg_match(self::FILE, $name, $m)) {
                continue;
            }
            $prefix = "tpv-{$m[1]}-{$m[2]}-{$m[3]}";
            $sets[$prefix] ??= [
                'prefix' => $prefix, 'at' => CarbonImmutable::createFromFormat('Ymd His', "{$m[1]} {$m[2]}", config('app.timezone')),
                'reason' => $m[3], 'files' => [], 'size' => 0, 'complete' => false,
            ];
            $sets[$prefix]['files'][$name] = (int) $size;
            $sets[$prefix]['size'] += (int) $size;
        }
        foreach ($sets as &$set) {
            $set['complete'] = count(array_intersect(array_keys($set['files']), self::names($set['prefix']))) === 3;
        }
        unset($set);
        usort($sets, fn ($a, $b) => strcmp($b['prefix'], $a['prefix']));

        return $sets;
    }

    /**
     * Qué copias se conservan y cuáles lo hacen por ser previas a una actualización.
     *
     * @param  list<array{prefix: string, at: CarbonImmutable, reason: string}>  $sets  de la más reciente a la más antigua
     * @return array{keep: list<string>, pinned: list<string>}
     */
    public static function retain(array $sets, CarbonImmutable $now, array $keep, ?CarbonImmutable $lastOkUpdate): array
    {
        $kept = [];
        foreach ($sets as $set) {
            if ($set['at']->greaterThanOrEqualTo($now->subHours(self::RECENT_HOURS))) {
                $kept[$set['prefix']] = true;
            }
        }
        foreach ([['daily', 'Y-m-d'], ['weekly', 'o-W'], ['monthly', 'Y-m']] as [$tier, $format]) {
            $periods = [];
            foreach ($sets as $set) {       // de la más reciente a la más antigua: la primera de cada periodo
                $period = $set['at']->format($format);
                if (! isset($periods[$period]) && count($periods) < $keep[$tier]) {
                    $periods[$period] = true;
                    $kept[$set['prefix']] = true;
                }
            }
        }

        // Previas a una actualización: desde la última correcta (sin ninguna, la más reciente).
        $updates = array_values(array_filter($sets, fn ($s) => $s['reason'] === 'actualizacion'));
        $pinned = $lastOkUpdate
            ? array_filter($updates, fn ($s) => $s['at']->greaterThanOrEqualTo($lastOkUpdate->subMinute()))
            : array_slice($updates, 0, 1);
        if ($lastOkUpdate && ! $pinned && $updates) {
            $pinned = array_slice($updates, 0, 1);   // la actualización correcta no dejó copia con su fecha
        }
        $pinned = array_values(array_map(fn ($s) => $s['prefix'], $pinned));
        foreach ($pinned as $prefix) {
            $kept[$prefix] = true;
        }

        return ['keep' => array_keys($kept), 'pinned' => $pinned];
    }

    /**
     * Ficheros que hay que borrar en un destino (nombre => tamaño): los de las copias que no se
     * conservan y los antiguos sin fecha si ya hay una copia completa. Solo ficheros del TPV.
     *
     * @param  array<string, int>  $files
     * @return list<string>
     */
    public static function toDelete(array $files, ?CarbonImmutable $now = null, ?array $keep = null, ?CarbonImmutable $lastOkUpdate = null, bool $useLastOk = true): array
    {
        $sets = self::group($files);
        $now ??= CarbonImmutable::now();
        $result = self::retain($sets, $now, $keep ?? self::keep(), $useLastOk ? ($lastOkUpdate ?? self::lastOkUpdate()) : $lastOkUpdate);
        $kept = array_flip($result['keep']);

        $delete = [];
        foreach ($sets as $set) {
            if (! isset($kept[$set['prefix']])) {
                array_push($delete, ...array_keys($set['files']));
            }
        }
        $hasComplete = (bool) array_filter($sets, fn ($s) => $s['complete'] && isset($kept[$s['prefix']]));
        if ($hasComplete) {
            foreach (self::LEGACY as $legacy) {
                if (array_key_exists($legacy, $files)) {
                    $delete[] = $legacy;
                }
            }
        }

        return $delete;
    }
}
