<?php

namespace App\Support;

use App\Services\Verifactu\Verifactu;

/** Datos del fabricante y comercializador del software (config/fabricante.php), en las formas en que se usan. */
final class Manufacturer
{
    public static function name(): string
    {
        return (string) config('fabricante.name');
    }

    public static function nif(): string
    {
        return strtoupper((string) config('fabricante.nif'));
    }

    /** «Calle… — 17220 Localidad (Provincia)» */
    public static function address(): string
    {
        $c = config('fabricante');

        return "{$c['street']} — {$c['postal_code']} {$c['city']} ({$c['province']})";
    }

    /** Contacto de soporte: lo usan la TPV (meta tpv-support) y /admin. @return array{name: string, phone: string, email: string, web: string} */
    public static function support(): array
    {
        $c = config('fabricante');

        return ['name' => $c['trade_name'], 'phone' => $c['phone'], 'email' => $c['email'], 'web' => $c['web']];
    }

    /** @return array<string, string> */
    public static function data(): array
    {
        return ['name' => self::name(), 'trade_name' => (string) config('fabricante.trade_name'), 'nif' => self::nif(), 'address' => self::address()];
    }

    /** Sustituye {{fabricante.…}} y {{sistema.…}} en los textos editables (docs/legal y la declaración responsable). */
    public static function fill(string $markdown): string
    {
        $c = config('fabricante');
        $system = Verifactu::system();

        return strtr($markdown, [
            '{{fabricante.nombre}}' => $c['name'],
            '{{fabricante.marca}}' => $c['trade_name'],
            '{{fabricante.nif}}' => self::nif(),
            '{{fabricante.domicilio}}' => self::address(),
            '{{fabricante.localidad}}' => $c['city'],
            '{{fabricante.provincia}}' => $c['province'],
            '{{fabricante.pais}}' => $c['country'],
            '{{fabricante.telefono}}' => $c['phone'],
            '{{fabricante.email}}' => $c['email'],
            '{{fabricante.web}}' => $c['web'],
            '{{sistema.nombre}}' => $system['name'],
            '{{sistema.codigo}}' => $system['id'],
        ]);
    }
}
