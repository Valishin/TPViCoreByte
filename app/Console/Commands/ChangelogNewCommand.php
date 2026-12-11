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
        $date = (string) ($this->option('fecha') ?: Carbon::now('Europe/Madrid')->toDateString());
        try {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                throw new InvalidArgumentException('La fecha va como AAAA-MM-DD.');
            }
            Changelog::addEmpty($version, $date, $this->option('beta') ? 'beta' : 'estable');
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Entrada {$version} creada en resources/changelog/changelog.json.");
        $this->line('Ahora:');
        $this->line('  1. Escribe sus cambios en «changes» (type: nuevo, mejorado o corregido; text: para el cliente).');
        $this->line("  2. Comprueba: php artisan tpv:changelog:check {$version}");
        $this->line("  3. Commit y etiqueta (la versión la fija la etiqueta): git tag v{$version} && git push --tags");

        return self::SUCCESS;
    }
}
