<?php

namespace App\Support;

use App\Models\Setting;
use App\Services\Verifactu\Verifactu;
use Illuminate\Support\Carbon;

/**
 * «Acerca de» (caja, móviles y /admin): solo lectura y para todos los roles. Del local solo
 * enseña lo que ya sale en cualquier ticket (titular y NIF).
 */
final class AboutInfo
{
    /** @return array<string, mixed> */
    public static function data(): array
    {
        $s = Setting::current();
        $system = Verifactu::system();
        $date = config('app.release_date');

        return [
            'product' => [
                'name' => $system['name'], 'id' => $system['id'], 'version' => $system['version'],
                'version_date' => $date ? Carbon::parse($date)->format('d/m/Y') : null,
                'equipment' => EquipmentId::get(), 'installation' => $system['installation'],
            ],
            'manufacturer' => Manufacturer::data(),
            'manufacturer_html' => LegalText::html('fabricante'),
            'verifactu' => ['status' => self::verifactu($s), 'obliged' => ['name' => $s->legal_name, 'nif' => $s->tax_id]],
            'declaration' => [
                'html' => SystemDeclaration::html(),
                'signed' => SystemDeclaration::signedFile('pdf') !== null,
                'history' => SystemDeclaration::history(),
            ],
            'legal_html' => LegalText::html('aviso-legal'),
            'privacy_html' => LegalText::html('proteccion-datos'),
        ];
    }

    /** @return array{text: string, active: bool} */
    private static function verifactu(Setting $s): array
    {
        $day = fn ($at) => $at?->timezone('Europe/Madrid')->format('d/m/Y');
        $text = match (true) {
            InstallMode::isDemo() => 'No disponible: es una instalación de demostración',
            Verifactu::active($s) => 'Activo'.($s->verifactu_started_at ? ' desde el '.$day($s->verifactu_started_at) : ''),
            Verifactu::scheduledAt($s) !== null => 'No activo · se activará el '.$day(Verifactu::scheduledAt($s)),
            default => 'No activo',
        };

        return ['active' => Verifactu::active($s), 'text' => $text.(InstallMode::isTest() ? ' (entorno de pruebas de la AEAT)' : '')];
    }
}
