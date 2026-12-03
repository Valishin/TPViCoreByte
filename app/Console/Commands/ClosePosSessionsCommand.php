<?php

namespace App\Console\Commands;

use App\Services\Pos\PosSessions;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Lo lanza el arranque del servicio «app» (docker/production/entrypoint.sh). */
#[Signature('tpv:cerrar-sesiones')]
#[Description('Cierra todas las sesiones de la TPV (caja y móviles): hay que volver a entrar con PIN')]
class ClosePosSessionsCommand extends Command
{
    public function handle(): int
    {
        PosSessions::invalidateAll();
        $this->info('Sesiones de la TPV cerradas.');

        return self::SUCCESS;
    }
}
