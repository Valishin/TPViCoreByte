<?php

namespace App\Console\Commands;

use App\Services\License\InvalidLicense;
use App\Services\License\LicenseRenewer;
use App\Services\License\LicenseServerError;
use App\Services\License\LicenseStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Alta del equipo con el código de activación del panel de iCOREBYTE (también en /admin → Licencia). */
#[Signature('tpv:licencia:activar {codigo : Código de activación (XXXX-XXXX-XXXX)}')]
#[Description('Activa la licencia de este equipo con un código de iCOREBYTE')]
class LicenseActivateCommand extends Command
{
    public function handle(LicenseRenewer $renewer): int
    {
        if (config('licencia.mode') === 'no') {
            $this->error('Las licencias están desactivadas en este equipo (TPV_LICENCIA=no en /opt/tpv/.env).');

            return self::FAILURE;
        }
        try {
            $license = $renewer->activate((string) $this->argument('codigo'));
        } catch (LicenseServerError|InvalidLicense $e) {
            $this->error('No se ha podido activar: '.$e->getMessage());

            return self::FAILURE;
        }
        $customer = $license->customer();
        $this->info('Licencia activada: '.LicenseStatus::label(LicenseStatus::summary()['state'])
            .(isset($customer['local']) ? ' · '.$customer['local'] : '').' · caduca el '.LicenseStatus::date($license->expiresAt()).'.');

        return self::SUCCESS;
    }
}
