<?php

namespace App\Console\Commands;

use App\Support\Changelog;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** Comprueba el registro de cambios y, si se dice, que una versión tenga su entrada con cambios. */
#[Signature('tpv:changelog:check {version? : Versión que vas a publicar (1.2.0)}')]
#[Description('Comprueba resources/changelog/changelog.json antes de etiquetar una versión')]
class ChangelogCheckCommand extends Command
{
    public function handle(): int
    {
        try {
            $entries = Changelog::entries();
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $version = ltrim((string) $this->argument('version'), 'v');
        if ($version !== '') {
            if (in_array($version, array_column(Changelog::drafts(), 'version'), true)) {
                $this->error("La {$version} es un borrador (sin fecha): revisa sus cambios y publícala con php artisan tpv:changelog:new {$version}");

                return self::FAILURE;
            }
            $entry = Changelog::find($version);
            if ($entry === null) {
                $this->error("La {$version} no tiene entrada: php artisan tpv:changelog:new {$version}");

                return self::FAILURE;
            }
            if ($entry['changes'] === []) {
                $this->error("La entrada de la {$version} no tiene cambios: escríbelos antes de etiquetarla.");

                return self::FAILURE;
            }
            if ($entries[0]['version'] !== $version) {
                $this->error("La {$version} no es la más nueva del registro ({$entries[0]['version']}).");

                return self::FAILURE;
            }
        }
        foreach (Changelog::drafts() as $draft) {
            $this->line("Borrador sin publicar: {$draft['version']} (".count($draft['changes']).' cambios).');
        }
        $this->info('Registro de cambios correcto ('.count($entries).(count($entries) === 1 ? ' versión' : ' versiones').').');

        return self::SUCCESS;
    }
}
