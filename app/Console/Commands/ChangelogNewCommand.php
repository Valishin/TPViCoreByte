<?php

namespace App\Console\Commands;

use App\Support\Changelog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/** Entrada vacía de una versión en el registro de cambios, antes de etiquetarla (docs/actualizar-a-mano.md). */
#[Signature('tpv:changelog:new
    {version : Versión que vas a publicar (1.2.0)}
    {--beta : Versión del canal beta}
    {--borrador : Sin fecha: se va rellenando y no se publica hasta ponerle fecha}
    {--fecha= : Fecha de la versión, AAAA-MM-DD (por defecto, hoy)}')]
#[Description('Crea la entrada vacía de una versión en resources/changelog/changelog.json')]
class ChangelogNewCommand extends Command
{
    public function handle(): int
    {
        if (app()->isProduction()) {
            $this->error('Esto se hace en el Mac, no en un equipo.');

            return self::FAILURE;
        }
        $version = ltrim((string) $this->argument('version'), 'v');
        $date = $this->option('borrador') ? null : (string) ($this->option('fecha') ?: Carbon::now('Europe/Madrid')->toDateString());
        $channel = $this->option('beta') ? 'beta' : 'estable';
        try {
            if ($date !== null && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new InvalidArgumentException('La fecha va como AAAA-MM-DD.');
            }
            $draft = collect(Changelog::drafts())->firstWhere('version', $version);
            if ($draft !== null && $date !== null) {
                // Publicar un borrador: que se vea lo que lleva antes de ponerle fecha.
                $this->warn("La {$version} es un borrador con estos cambios:");
                foreach ($draft['changes'] as $change) {
                    $this->line("  · [{$change['type']}] {$change['text']}");
                }
                if (! $this->confirm("¿Se publican todos en la {$version} con fecha {$date}?")) {
                    $this->line('No se ha cambiado nada. Quita del borrador lo que no vaya en esta versión.');

                    return self::FAILURE;
                }
            }
            Changelog::addEmpty($version, $date, $channel);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($date === null) {
            $this->info("Borrador {$version} creado (sin fecha): no sale en «Acerca de» ni se puede etiquetar.");
            $this->line("Cuando vaya a salir: php artisan tpv:changelog:new {$version}");

            return self::SUCCESS;
        }

        $this->info("Entrada {$version} creada en resources/changelog/changelog.json.");
        $this->line('Ahora:');
        $this->line('  1. Escribe sus cambios en «changes» (type: nuevo, mejorado o corregido; text: para el cliente).');
        $this->line("  2. Comprueba: php artisan tpv:changelog:check {$version}");
        $this->line("  3. Commit y etiqueta (la versión la fija la etiqueta): git tag v{$version} && git push --tags");

        return self::SUCCESS;
    }
}
