<?php

namespace App\Services\License;

use App\Support\InstallMode;

/**
 * Claves públicas en las que confía este equipo y servidor con el que habla. El simulado y su clave
 * solo valen en demo, pruebas y desarrollo: en un cliente, TPV_LICENCIA_URL=simulada no sirve para
 * fabricarse una licencia.
 */
final class LicenseKeys
{
    public static function simulatedRequested(): bool
    {
        return config('licencia.url') === 'simulada';
    }

    public static function simulatedAllowed(): bool
    {
        return ! InstallMode::isClient() || app()->environment(['local', 'testing']);
    }

    /** @return array<string, string> */
    public static function all(): array
    {
        $keys = array_filter((array) config('licencia.keys'), 'is_string');
        if (self::simulatedRequested() && self::simulatedAllowed()) {
            $keys[SimulatedLicenseServer::KID] = SimulatedLicenseServer::publicKey();
        }

        return $keys;
    }

    /** @throws LicenseServerError */
    public static function api(): LicenseApi
    {
        if (self::simulatedRequested()) {
            if (! self::simulatedAllowed()) {
                throw new LicenseServerError('simulada_no_permitida', 'El servidor de licencias simulado no se puede usar en una instalación de cliente (TPV_LICENCIA_URL).');
            }

            return new SimulatedLicenseServer;
        }

        return new HttpLicenseApi(rtrim((string) config('licencia.url'), '/'));
    }
}
