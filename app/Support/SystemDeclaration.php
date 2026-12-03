<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\Verifactu\Verifactu;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Declaración responsable del sistema (RRSIF 13.2; OM 15.3: disponible dentro
 * del propio sistema de forma legible y accesible) y datos de identificación
 * del sistema y del obligado (OM 2.d).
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

    /** Texto aún sin revisar por el asesor, o con huecos: no se puede firmar. */
    public static function isDraft(string $markdown): bool
    {
        return trim($markdown) === '' || preg_match('/borrador|\{\{|\[(día|mes|año)\]/iu', $markdown) === 1;
    }

    public static function fill(string $markdown, string $version, ?Carbon $date = null): string
    {
        return strtr($markdown, [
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

    /** Archivo (md o pdf) de la declaración firmada de la versión instalada, si ha llegado. */
    public static function signedFile(string $extension): ?string
    {
        $version = Verifactu::system()['version'];
        $file = rtrim((string) config('tpv.updates.state_dir'), '/')."/declaraciones/{$version}.{$extension}";

        return preg_match('/^\d+\.\d+\.\d+$/', $version) && is_file($file) ? $file : null;
    }

    public static function html(): string
    {
        $signed = self::signedFile('md');

        return self::toHtml($signed ? (string) file_get_contents($signed) : self::fill(self::template(), Verifactu::system()['version']));
    }

    /** @return array<string, mixed> */
    public static function data(): array
    {
        $s = Setting::current();
        $system = Verifactu::system();

        return [
            'obliged' => ['name' => $s->legal_name, 'trade_name' => $s->trade_name, 'nif' => $s->tax_id],
            'system' => [
                'name' => $system['name'], 'id' => $system['id'], 'version' => $system['version'],
                'installation' => $system['installation'], 'producer' => $system['producer_name'], 'producer_nif' => $system['producer_nif'],
                'producer_address' => $system['producer_address'],
                'only_verifactu' => true,
            ],
            'verifactu' => ['active' => Verifactu::active($s), 'environment' => Verifactu::environment()],
            'support' => config('tpv.support'),
            'declaration_html' => self::html(),
            'declaration_signed' => self::signedFile('md') !== null,
        ];
    }
}
