<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Tickets\NumberingRecovery;
use App\Support\DocumentNumber;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Numeración de los documentos. La llama tpv-restore después de restaurar una copia
 * y antes de arrancar la app: si termina con error, la TPV no arranca.
 */
#[Signature('tpv:numeracion
    {--sincronizar : Anota en el equipo los últimos números emitidos (al arrancar la app)}
    {--tras-restaurar : Pone la numeración por delante de lo emitido después de la copia}
    {--ultimo=* : Con --tras-restaurar en otro equipo, sin preguntar: último número de cada serie (T=154, Z=12…)}')]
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
        if ($this->option('tras-restaurar') && ! $this->afterRestore()) {
            return self::FAILURE;
        }
        foreach (NumberingRecovery::counters() as $c) {
            $this->line(($c['last'] ? 'Último: '.self::full($c, $c['last']) : "Serie {$c['series']}: ninguno este año").' · próximo: '.self::full($c, $c['last'] + 1));
        }

        return self::SUCCESS;
    }

    private function afterRestore(): bool
    {
        // Lo que este equipo sepa va siempre por delante, también si hay que preguntar.
        $jumps = NumberingRecovery::fromMarks();
        foreach ($jumps as $j) {
            $this->warn("Serie {$j['series']} ({$j['year']}): la copia no tiene los números del {$j['from']} al {$j['to']}, ya emitidos en este equipo. No se repiten.");
        }
        if (NumberingRecovery::sameMachine()) {
            if (! $jumps) {
                $this->info('La copia llega hasta el último número emitido en este equipo.');
            }

            return true;
        }

        $counters = NumberingRecovery::counters();
        $answers = $this->option('ultimo') || ! $this->input->isInteractive() ? $this->given($counters) : $this->askAll($counters);
        if ($answers === null) {
            $this->error('Falta el último número emitido de cada serie: la TPV no puede vender con esta copia.');

            return false;
        }
        NumberingRecovery::confirm($counters, $answers);

        return true;
    }

    /**
     * Números indicados con --ultimo: los de todas las series, y todos válidos.
     *
     * @return array<string, int>|null
     */
    private function given(array $counters): ?array
    {
        $given = [];
        foreach ($this->option('ultimo') as $option) {
            [$series, $number] = array_pad(explode('=', $option, 2), 2, '');
            $given[strtoupper(trim($series))] = $number;
        }
        $answers = [];
        $ok = true;
        foreach ($counters as $c) {
            $error = null;
            $answers[$c['series']] = self::parse($c, $given[strtoupper($c['series'])] ?? '', $error);
            if ($error) {
                $this->error("Serie {$c['series']}: {$error}");
                $ok = false;
            }
            unset($given[strtoupper($c['series'])]);
        }
        foreach (array_keys($given) as $unknown) {
            $this->error("La copia no tiene ninguna serie «{$unknown}».");
            $ok = false;
        }

        return $ok ? $answers : null;
    }

    /** @return array<string, int>|null */
    private function askAll(array $counters): ?array
    {
        $this->warn('Esta copia viene de otro equipo: aquí no se sabe qué se emitió después de hacerla.');
        $this->line('Mira los últimos tickets, facturas y cierres Z en papel y escribe el último número de cada serie (0 si no hay ninguno este año).');
        $answers = [];
        foreach ($counters as $c) {
            if (($answers[$c['series']] = $this->askLast($c)) === null) {
                return null;
            }
        }

        return $answers;
    }

    private function askLast(array $c): ?int
    {
        for ($try = 0; $try < 10; $try++) {
            $error = null;
            $number = self::parse($c, (string) $this->ask("Último número emitido de la serie {$c['series']} (en la copia: ".($c['last'] ? self::full($c, $c['last']) : 'ninguno').')'), $error);
            if ($error) {
                $this->error($error);
            } elseif (($missing = $number - $c['last']) === 0 || $this->confirm("Se saltan {$missing} números que no están en la copia. ¿Es correcto?")) {
                return $number;
            }
        }

        return null;
    }

    /** «154» o «T-26-000154», nunca menor que el de la copia. Sin respuesta no vale. */
    private static function parse(array $c, string $answer, ?string &$error): int
    {
        $answer = strtoupper(trim($answer));
        $prefix = sprintf('%s-%02d-', strtoupper($c['series']), $c['year'] % 100);
        $digits = str_starts_with($answer, $prefix) ? substr($answer, strlen($prefix)) : $answer;
        $error = match (true) {
            $digits === '' => 'falta el último número emitido.',
            ! ctype_digit($digits) || (int) $digits > 10 ** $c['digits'] - 1 => "«{$answer}» no es un número de la serie {$c['series']}.",
            (int) $digits < $c['last'] => 'no puede ser menor que '.self::full($c, $c['last']).'.',
            default => null,
        };

        return $error ? 0 : (int) $digits;
    }

    private static function full(array $c, int $number): string
    {
        return DocumentNumber::format($c['series'], $c['year'], $number, $c['digits']);
    }
}
