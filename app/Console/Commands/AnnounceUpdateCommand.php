<?php

namespace App\Console\Commands;

use App\Events\Pos\UpdateStarting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/** Lo llama tpv-update antes de parar la app: las pantallas abiertas pasan a «Actualizando». */
#[Signature('tpv:avisar-actualizacion {version : Versión a la que se actualiza}')]
#[Description('Avisa a las pantallas del TPV de que empieza una actualización')]
class AnnounceUpdateCommand extends Command
{
    public function handle(): int
    {
        try {
            event(new UpdateStarting((string) $this->argument('version')));
        } catch (Throwable $e) {
            // Sin tiempo real (Reverb caído), las pantallas llegan igual por el 503 de «puerta».
            $this->warn('No se ha podido avisar a las pantallas: '.$e->getMessage());
        }

        return self::SUCCESS;
    }
}
