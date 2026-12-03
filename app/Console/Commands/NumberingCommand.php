<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Tickets\NumberingRecovery;
use App\Support\DocumentNumber;
use App\Support\NumberingMarks;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Numeración de los documentos. La llama tpv-restore después de restaurar una copia
 * y antes de arrancar la app, para que no se repita ningún número.
 */
#[Signature('tpv:numeracion
    {--sincronizar : Anota en el equipo los últimos números emitidos (al arrancar la app)}
    {--tras-restaurar : Pone la numeración por delante de lo emitido después de la copia}')]
#[Description('Muestra el último número de cada serie y lo corrige tras restaurar una copia')]
class NumberingCommand extends Command
{
    public function handle(): int
    {
        if (! Setting::query()->exists()) {
            return self::SUCCESS;
        }
        if ($this->option('sincronizar')) {
            NumberingRecovery::sync();

            return self::SUCCESS;
        }
        if ($this->option('tras-restaurar')) {
            $this->afterRestore();
        }
        foreach (NumberingRecovery::counters() as $c) {
            $this->line(($c['last'] ? 'Último: '.self::full($c, $c['last']) : "Serie {$c['series']}: ninguno este año").' · próximo: '.self::full($c, $c['last'] + 1));
        }

        return self::SUCCESS;
    }

    private function afterRestore(): void
    {
        if (NumberingMarks::all() !== []) {
            $jumps = NumberingRecovery::fromMarks();
            foreach ($jumps as $j) {
                $this->warn("Serie {$j['series']} ({$j['year']}): la copia no tiene los números del {$j['from']} al {$j['to']}, ya emitidos en este equipo. No se repiten.");
            }
            if (! $jumps) {
                $this->info('La copia llega hasta el último número emitido en este equipo.');
            }
            NumberingRecovery::markPending(false);

            return;
        }
        if (! $this->input->isInteractive()) {
            NumberingRecovery::markPending(true);
            $this->warn('Este equipo no sabe cuál fue el último número emitido. Antes de vender: docker compose exec app php artisan tpv:numeracion --tras-restaurar');

            return;
        }

        $this->warn('Este equipo no sabe qué se emitió después de la copia. Mira los últimos tickets, facturas y cierres Z en papel.');
        foreach (NumberingRecovery::counters() as $c) {
            $last = $this->askLast($c);
            if ($last === null) {
                NumberingRecovery::markPending(true);
                $this->error('Sin confirmar: vuelve a lanzarlo antes de vender.');

                return;
            }
            if (NumberingRecovery::advance($c, $last, 'confirmado')) {
                $this->info('Continúa en '.self::full($c, $last + 1).'.');
            }
        }
        NumberingRecovery::markPending(false);
        NumberingRecovery::sync();
    }

    /** Último número emitido de verdad: «154», «T-26-000154» o Intro si la copia está completa. */
    private function askLast(array $c): ?int
    {
        for ($try = 0; $try < 10; $try++) {
            $answer = strtoupper(trim((string) $this->ask("Último número emitido de la serie {$c['series']} (Intro = el de la copia)", self::full($c, $c['last']))));
            $prefix = sprintf('%s-%02d-', strtoupper($c['series']), $c['year'] % 100);
            $digits = str_starts_with($answer, $prefix) ? substr($answer, strlen($prefix)) : $answer;
            if (! ctype_digit($digits) || (int) $digits > 10 ** $c['digits'] - 1) {
                $this->error("No es un número de la serie {$c['series']}.");
            } elseif ((int) $digits < $c['last']) {
                $this->error('Tiene que ser igual o mayor que el de la copia.');
            } elseif (($missing = (int) $digits - $c['last']) === 0 || $this->confirm("Se saltan {$missing} números que no están en la copia. ¿Es correcto?")) {
                return (int) $digits;
            }
        }

        return null;
    }

    private static function full(array $c, int $number): string
    {
        return DocumentNumber::format($c['series'], $c['year'], $number, $c['digits']);
    }
}
