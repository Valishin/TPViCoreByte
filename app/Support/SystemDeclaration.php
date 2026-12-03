<?php

namespace App\Support;

use App\Services\Verifactu\Verifactu;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Declaración responsable del sistema (RRSIF 13.2; OM 15.3: disponible dentro
 * del propio sistema de forma legible y accesible).
 *
 * Cada versión lleva la suya, firmada después de publicarla: la deja tpv-desplegar
 * en estado/declaraciones (X.Y.Z.md y X.Y.Z.pdf). Mientras no está (taller,
 * pruebas), se enseña el texto de la imagen, sin fecha de firma.
 */
final class SystemDeclaration
{
    public static function template(): string
    {
        return (string) @file_get_contents(config('verifactu.declaration.template'));
    }

    /** Texto (ya rellenado) aún sin revisar por el asesor, o con huecos: no se puede firmar. */
    public static function isDraft(string $markdown): bool
    {
        return trim($markdown) === '' || preg_match('/borrador|\{\{|\[(día|mes|año)\]/iu', $markdown) === 1;
    }

    public static function fill(string $markdown, string $version, ?Carbon $date = null): string
    {
        return strtr(Manufacturer::fill($markdown), [
            '{{version}}' => $version,
            '{{fecha}}' => $date ? $date->locale('es')->isoFormat('D [de] MMMM [de] YYYY') : '(pendiente de firma)',
        ]);
    }

    /** PDF con firma electrónica (PAdES): la lleva AutoFirma. Aquí solo se mira que la tenga, no su validez. */
    public static function isSignedPdf(string $path): bool
    {
        $pdf = is_file($path) ? (string) file_get_contents($path) : '';

        return str_starts_with($pdf, '%PDF-') && str_contains($pdf, '/ByteRange');
    }

    public static function toHtml(string $markdown): string
    {
        return Str::markdown($markdown, ['html_input' => 'escape']);
    }

    public static function render(string $markdown, string $version, ?string $watermark = null): string
    {
        return Pdf::loadView('pdf.declaration', ['html' => self::toHtml($markdown), 'version' => $version, 'watermark' => $watermark])
            ->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output();
    }

    /** Archivo (md o pdf) de la declaración firmada de una versión, si está en el equipo. */
    public static function signedFile(string $extension, ?string $version = null): ?string
    {
        $version ??= self::version();
        $file = self::stateDir()."/declaraciones/{$version}.{$extension}";

        return preg_match('/^\d+\.\d+\.\d+$/', $version) && is_file($file) ? $file : null;
    }

    public static function html(): string
    {
        $signed = self::signedFile('md');

        return self::toHtml($signed ? (string) file_get_contents($signed) : self::fill(self::template(), self::version()));
    }

    /**
     * PDF de la versión instalada (el firmado; si aún no lo hay, el texto con «SIN FIRMAR») o el
     * firmado de una anterior de este equipo. null = no está.
     */
    public static function pdf(?string $version = null): ?string
    {
        $version ??= self::version();
        if ($version !== self::version() && ! in_array($version, array_column(self::history(), 'version'), true)) {
            return null;
        }
        if ($file = self::signedFile('pdf', $version)) {
            return (string) file_get_contents($file);
        }

        return $version === self::version() ? self::render(self::fill(self::template(), $version), $version, 'SIN FIRMAR') : null;
    }

    public static function filename(?string $version = null): string
    {
        return 'declaracion-responsable-icorebyte-tpv-'.($version ?? self::version()).'.pdf';
    }

    /**
     * Versiones anteriores que ha tenido este equipo (estado/versiones.txt, lo escriben tpv-update y
     * el instalador desde la 1.1.5), la última primero.
     *
     * @return list<array{version: string, installed_at: string, signed: bool}>
     */
    public static function history(): array
    {
        $out = [];
        foreach (@file(self::stateDir().'/versiones.txt', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^(\d+\.\d+\.\d+) (\d{4}-\d\d-\d\d)/', $line, $m) && $m[1] !== self::version()) {
                unset($out[$m[1]]);
                $out[$m[1]] = ['version' => $m[1], 'installed_at' => $m[2], 'signed' => self::signedFile('pdf', $m[1]) !== null];
            }
        }

        return array_values(array_reverse($out));
    }

    private static function version(): string
    {
        return Verifactu::system()['version'];
    }

    private static function stateDir(): string
    {
        return rtrim((string) config('tpv.updates.state_dir'), '/');
    }
}
