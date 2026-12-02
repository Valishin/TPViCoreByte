<?php

namespace App\Console\Commands;

use App\Services\Updates\UpdateStatus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Lo pregunta tpv-vigilante (systemd, en el equipo) cada minuto: «instalar»,
 * «pospuesta<TAB>motivo» o «nada». Toda la decisión está en UpdateStatus::decide().
 */
#[Signature('tpv:vigilar')]
#[Description('¿Toca instalar la actualización pendiente? (lo usa tpv-vigilante)')]
class WatchUpdateCommand extends Command
{
    public function handle(UpdateStatus $status): int
    {
        [$action, $reason] = $status->decide();
        $this->line($reason !== '' ? "{$action}\t{$reason}" : $action);

        return self::SUCCESS;
    }
}
