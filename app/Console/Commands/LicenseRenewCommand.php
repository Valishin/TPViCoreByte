<?php

namespace App\Console\Commands;

use App\Services\License\LicenseRenewer;
use App\Services\License\LicenseStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Cada minuto (scheduler): marca de hora y, cuando toca, renovación con icorebyte.com. */
#[Signature('tpv:licencia:renovar {--ahora : Renovar ya, aunque no toque}')]
#[Description('Renueva la licencia del equipo cuando toca y enseña su estado')]
class LicenseRenewCommand extends Command
{
    public function handle(LicenseRenewer $renewer): int
    {
        $result = $renewer->tick((bool) $this->option('ahora'));
        if ($this->option('ahora') || $this->output->isVerbose()) {
            $s = LicenseStatus::summary();
            $this->line("Resultado: {$result}");
            $this->line('Estado: '.LicenseStatus::label($s['state']).($s['enabled'] ? ' · modo observar (no se bloquea)' : ''));
            if ($s['license']) {
                $this->line('Caduca: '.LicenseStatus::date($s['license']->expiresAt()).' · serie '.$s['license']->serie());
            }
            foreach (LicenseStatus::notices() as $notice) {
                $this->warn($notice['text']);
            }
        }

        return self::SUCCESS;
    }
}
