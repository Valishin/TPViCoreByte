<?php

namespace App\Support;

use App\Services\Backup\BackupDestination;
use App\Services\Backup\BackupDisk;
use App\Services\Backup\BackupService;
use App\Services\Backup\BackupSets;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Copias disponibles en cada destino para /admin → Copias de seguridad: fecha, motivo,
 * tamaño, si está completa (base de datos, claves y archivos) y si se conserva por ser la
 * previa a una actualización. El remoto se consulta a petición (puede tardar) y se guarda.
 */
final class BackupListing
{
    public const REASONS = [
        'cierre_z' => 'Cierre Z', 'diaria' => 'Diaria', 'actualizacion' => 'Antes de actualizar',
        'arranque' => 'Al arrancar', 'prueba' => 'Prueba', 'manual' => 'Manual',
    ];

    private const CACHE = 'backup.listado.remoto';

    /** @return array<string, int>|null */
    public static function local(): array
    {
        return BackupService::listDir(config('backup.path'));
    }

    /** @return array<string, int>|null null si no hay disco elegido o no está conectado */
    public static function disk(): ?array
    {
        $target = BackupDisk::chosen() ? BackupDisk::target() : null;

        return $target ? BackupService::listDir($target) : null;
    }

    /** Consulta el remoto ahora y lo guarda. */
    public static function refreshRemote(): array
    {
        try {
            $data = ['at' => now()->toIso8601String(), 'files' => app(BackupService::class)->remoteFiles(), 'error' => null];
        } catch (Throwable $e) {
            $data = ['at' => now()->toIso8601String(), 'files' => null, 'error' => $e->getMessage()];
        }
        Cache::forever(self::CACHE, $data);

        return $data;
    }

    /** Última consulta del remoto (o null). */
    public static function remote(): ?array
    {
        return Cache::get(self::CACHE);
    }

    /**
     * Filas de una carpeta.
     *
     * @param  array<string, int>  $files
     * @return list<array{at: string, reason: string, size: string, complete: bool, missing: list<string>, pinned: bool}>
     */
    public static function rows(array $files): array
    {
        $sets = BackupSets::group($files);
        $pinned = array_flip(BackupSets::retain($sets, CarbonImmutable::now(), BackupSets::keep(), BackupSets::lastOkUpdate())['pinned']);

        return array_map(fn ($s) => [
            'at' => $s['at']->format('d/m/Y H:i'),
            'reason' => self::REASONS[$s['reason']] ?? $s['reason'],
            'size' => BackupDisk::bytes($s['size']),
            'complete' => $s['complete'],
            'missing' => array_keys(array_diff_key(array_flip(array_map(fn ($n) => $n, BackupSets::names($s['prefix']))), $s['files'])),
            'pinned' => isset($pinned[$s['prefix']]),
        ], $sets);
    }

    /** Tabla HTML (escapada) para /admin. */
    public static function html(?array $files, string $empty): string
    {
        if ($files === null) {
            return '<p>'.e($empty).'</p>';
        }
        $rows = self::rows($files);
        if (! $rows) {
            return '<p>No hay copias.</p>';
        }
        $html = '<table style="width:100%;border-collapse:collapse;font-size:.9rem"><thead><tr>'
            .'<th style="text-align:left;padding:.25rem .5rem">Fecha</th><th style="text-align:left;padding:.25rem .5rem">Motivo</th>'
            .'<th style="text-align:right;padding:.25rem .5rem">Tamaño</th><th style="text-align:left;padding:.25rem .5rem">Estado</th></tr></thead><tbody>';
        foreach ($rows as $r) {
            $state = $r['complete'] ? 'Completa' : 'Incompleta (falta '.implode(', ', array_map(fn ($n) => str_contains($n, 'claves') ? 'claves' : (str_contains($n, 'archivos') ? 'archivos' : 'base de datos'), $r['missing'])).')';
            if ($r['pinned']) {
                $state .= ' · se conserva hasta la próxima actualización correcta';
            }
            $html .= '<tr style="border-top:1px solid rgba(127,127,127,.25)">'
                .'<td style="padding:.25rem .5rem">'.e($r['at']).'</td><td style="padding:.25rem .5rem">'.e($r['reason']).'</td>'
                .'<td style="padding:.25rem .5rem;text-align:right">'.e($r['size']).'</td><td style="padding:.25rem .5rem">'.e($state).'</td></tr>';
        }

        return $html.'</tbody></table>';
    }

    public static function remoteHtml(): string
    {
        if (! BackupDestination::remote()) {
            return '<p>Sin destino remoto.</p>';
        }
        $data = self::remote();
        if (! $data) {
            return '<p>Pulsa «Ver copias del destino remoto» para consultarlo (puede tardar unos segundos).</p>';
        }
        $when = '<p style="opacity:.75">Consultado el '.e(CarbonImmutable::parse($data['at'])->format('d/m/Y H:i')).'.</p>';

        return $data['error'] ? $when.'<p>No se ha podido consultar: '.e($data['error']).'</p>' : $when.self::html($data['files'], 'Sin copias.');
    }
}
