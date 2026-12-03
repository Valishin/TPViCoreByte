<?php

namespace App\Support;

/**
 * Tipo de instalación (TPV_INSTALL_MODE, en el .env de root: no se cambia desde /admin):
 *  - cliente: documentos reales; sin datos fiscales no se emite. VERI*FACTU, solo contra producción.
 *  - pruebas: como un cliente, pero VERI*FACTU solo contra el entorno de pruebas de la AEAT.
 *  - demo: datos de ejemplo; VERI*FACTU apagado, sin avisos ni bloqueos.
 */
final class InstallMode
{
    public static function isDemo(): bool
    {
        return config('tpv.install_mode') === 'demo';
    }

    public static function isTest(): bool
    {
        return config('tpv.install_mode') === 'pruebas';
    }

    public static function isClient(): bool
    {
        return ! self::isDemo() && ! self::isTest();
    }
}
