<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Trabajos que quedan en la cola (impresión, VERI*FACTU, correos…) listos o en marcha. Lo usa
 * tpv-energia para esperar a que terminen antes de apagar o reiniciar el equipo.
 */
#[Signature('tpv:cola-pendiente')]
#[Description('Cuántos trabajos de la cola quedan por hacer ahora (para apagar el equipo en orden)')]
class QueuePendingCommand extends Command
{
    public function handle(): int
    {
        $this->line((string) DB::table('jobs')->where('available_at', '<=', now()->getTimestamp())->count());

        return self::SUCCESS;
    }
}
