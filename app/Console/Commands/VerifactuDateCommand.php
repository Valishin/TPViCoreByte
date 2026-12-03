<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Verifactu\ActivationDate;
use App\Services\Verifactu\Verifactu;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use LogicException;

/** Fecha de activación de VERI*FACTU: solo la pone el productor, desde la línea de órdenes del equipo. */
#[Signature('tpv:verifactu:fecha {fecha? : AAAA-MM-DD, o «ninguna» para quitarla. Sin nada, la muestra}')]
#[Description('Muestra o cambia la fecha de activación de VERI*FACTU (una vez activo no se puede desactivar)')]
class VerifactuDateCommand extends Command
{
    public function handle(): int
    {
        $date = $this->argument('fecha');
        if ($date !== null) {
            try {
                ActivationDate::set($date === 'ninguna' ? null : $date);
            } catch (LogicException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }
        $settings = Setting::current();
        $this->line(match (true) {
            Verifactu::active($settings) => 'VERI*FACTU activo desde el '.$settings->verifactu_started_at->timezone('Europe/Madrid')->format('d/m/Y H:i').'.',
            ($at = Verifactu::scheduledAt($settings)) !== null => 'VERI*FACTU se activará el '.$at->timezone('Europe/Madrid')->format('d/m/Y').'. Desde ese día no se podrá desactivar.',
            default => 'VERI*FACTU no está activo y no tiene fecha de activación.',
        });

        return self::SUCCESS;
    }
}
