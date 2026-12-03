<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Último número emitido en ESTE equipo por serie y año, guardado fuera de la base
 * de datos (storage/app/private/numeracion) y fuera de las copias: al restaurar una
 * copia antigua, la base de datos vuelve atrás y esto no, así que se sabe por dónde
 * iba la numeración y no se repite ningún número (TicketNumberService).
 *
 * Va por NIF del emisor: la copia de otro cliente restaurada en el taller no se
 * mezcla. Apagado en demo y fuera de producción (config tpv.numbering_marks).
 * Se escribe después de confirmar la emisión: nunca va por delante de ella, y un
 * fallo del disco aquí no impide vender.
 */
final class NumberingMarks
{
    private static function base(): ?string
    {
        return InstallMode::isDemo() ? null : (config('tpv.numbering_marks') ?: null);
    }

    /**
     * Identificador de este equipo (aleatorio, no viaja en las copias): dice si una
     * copia restaurada se hizo aquí. null = apagado. Si el disco falla, lanza el error.
     */
    public static function machine(): ?string
    {
        if (! $base = self::base()) {
            return null;
        }
        $file = "{$base}/equipo";
        if (! is_file($file)) {
            File::ensureDirectoryExists($base, 0700);
            $tmp = "{$file}.".bin2hex(random_bytes(4));
            File::put($tmp, bin2hex(random_bytes(16)));
            @link($tmp, $file);   // si otro proceso se ha adelantado, vale el suyo
            File::delete($tmp);
        }

        return trim(File::get($file));
    }

    private static function dir(): ?string
    {
        if (! $base = self::base()) {
            return null;
        }
        $nif = preg_replace('/[^A-Z0-9]/', '', strtoupper((string) Setting::query()->value('tax_id')));

        return $nif === '' ? null : "{$base}/{$nif}";
    }

    /** Último número conocido de una serie en un año (0 = ninguno). */
    public static function get(string $series, int $year): int
    {
        $dir = self::dir();
        $file = $dir ? "{$dir}/".rawurlencode($series)."@{$year}" : null;

        return $file && is_file($file) ? (int) @file_get_contents($file) : 0;
    }

    /** @return list<array{series: string, year: int, number: int}> */
    public static function all(): array
    {
        $dir = self::dir();
        $out = [];
        foreach ($dir ? (glob("{$dir}/*@*") ?: []) : [] as $file) {
            if (preg_match('/^(.+)@(\d{4})$/', basename($file), $m)) {
                $out[] = ['series' => rawurldecode($m[1]), 'year' => (int) $m[2], 'number' => (int) @file_get_contents($file)];
            }
        }

        return $out;
    }

    /** Anota un número emitido (solo hacia delante). */
    public static function put(string $series, int $year, int $number): void
    {
        try {
            if (! $dir = self::dir()) {
                return;
            }
            if (! is_dir($dir) && ! @mkdir($dir, 0700, true) && ! is_dir($dir)) {
                throw new \RuntimeException("No se puede crear {$dir}.");
            }
            $lock = fopen("{$dir}/.lock", 'c');
            flock($lock, LOCK_EX);
            try {
                if ($number <= self::get($series, $year)) {
                    return;
                }
                // Temporal, a disco y renombrar: un corte de luz no deja el número a medias.
                $file = "{$dir}/".rawurlencode($series)."@{$year}";
                $tmp = fopen("{$file}.tmp", 'w');
                fwrite($tmp, (string) $number);
                fsync($tmp);
                fclose($tmp);
                rename("{$file}.tmp", $file);
            } finally {
                fclose($lock);
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
