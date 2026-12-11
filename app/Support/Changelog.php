<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Novedades de cada versión, para el cliente (resources/changelog/changelog.json).
 *
 * La versión instalada sale de la etiqueta git vX.Y.Z (APP_VERSION, config('app.version')): este
 * fichero solo cuenta qué trae cada una. tpv-publicar no publica una versión sin su entrada, y
 * `tpv:changelog:new` la crea vacía. Funciona sin internet: todo sale del fichero de la imagen.
 */
final class Changelog
{
    /** Tipos de cambio, en el orden en que se enseñan. */
    public const TYPES = ['nuevo' => 'Nuevo', 'mejorado' => 'Mejorado', 'corregido' => 'Corregido'];

    public const CHANNELS = ['estable', 'beta'];

    /** @var array<string, list<array<string, mixed>>> */
    private static array $cache = [];

    public static function path(): string
    {
        return (string) config('app.changelog');
    }

    /**
     * Entradas publicadas (con fecha) y validadas, de la más nueva a la más antigua.
     *
     * @return list<array{version: string, date: string, channel: string, changes: list<array{type: string, text: string}>}>
     *
     * @throws InvalidArgumentException si el fichero no existe o no es válido
     */
    public static function entries(): array
    {
        return array_values(array_filter(self::all(), fn (array $e) => $e['date'] !== null));
    }

    /**
     * Borradores: versiones preparadas sin fecha («date»: null) que aún no se publican. No salen
     * en «Acerca de» ni en el aviso, y tpv:changelog:check / tpv-publicar no dejan etiquetarlas
     * hasta ponerles fecha (tpv:changelog:new X.Y.Z).
     *
     * @return list<array{version: string, date: null, channel: string, changes: list<array{type: string, text: string}>}>
     */
    public static function drafts(): array
    {
        return array_values(array_filter(self::all(), fn (array $e) => $e['date'] === null));
    }

    /** Todas las entradas, borradores incluidos, de la más nueva a la más antigua. */
    public static function all(): array
    {
        $path = self::path();
        if (! is_file($path)) {
            throw new InvalidArgumentException("No está el registro de cambios ({$path}).");
        }
        $key = $path.'@'.filemtime($path).'@'.filesize($path);
        if (isset(self::$cache[$key])) {
            return self::$cache[$key];
        }
        $data = json_decode((string) file_get_contents($path), true);
        if (! is_array($data)) {
            throw new InvalidArgumentException('El registro de cambios no es un JSON válido: '.json_last_error_msg().'.');
        }
        $errors = self::errors($data);
        if ($errors !== []) {
            throw new InvalidArgumentException("El registro de cambios tiene errores:\n- ".implode("\n- ", $errors));
        }
        $entries = array_map(fn (array $e) => $e + ['date' => null], $data['versions']);
        usort($entries, fn ($a, $b) => version_compare($b['version'], $a['version']));

        self::$cache = [$key => $entries];

        return $entries;
    }

    /**
     * Qué tiene mal el contenido del fichero (vacío si está bien).
     *
     * @return list<string>
     */
    public static function errors(array $data): array
    {
        if (! isset($data['versions']) || ! is_array($data['versions']) || ! array_is_list($data['versions'])) {
            return ['Falta la lista «versions».'];
        }
        $errors = [];
        $seen = [];
        foreach ($data['versions'] as $i => $entry) {
            $where = 'Entrada '.($i + 1).(is_array($entry) && is_string($entry['version'] ?? null) ? " ({$entry['version']})" : '');
            if (! is_array($entry)) {
                $errors[] = "{$where}: no es un objeto.";

                continue;
            }
            $version = $entry['version'] ?? null;
            if (! is_string($version) || ! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
                $errors[] = "{$where}: «version» tiene que ser X.Y.Z.";
            } elseif (isset($seen[$version])) {
                $errors[] = "{$where}: la versión está repetida.";
            } else {
                $seen[$version] = true;
            }
            $date = $entry['date'] ?? null;
            if ($date !== null && (! is_string($date) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)))) {
                $errors[] = "{$where}: «date» tiene que ser una fecha AAAA-MM-DD (o null en un borrador).";
            }
            if (! in_array($entry['channel'] ?? null, self::CHANNELS, true)) {
                $errors[] = "{$where}: «channel» tiene que ser ".implode(' o ', self::CHANNELS).'.';
            }
            if (! isset($entry['changes']) || ! is_array($entry['changes']) || ! array_is_list($entry['changes'])) {
                $errors[] = "{$where}: falta la lista «changes».";

                continue;
            }
            foreach ($entry['changes'] as $j => $change) {
                $n = $j + 1;
                if (! is_array($change) || ! isset(self::TYPES[$change['type'] ?? ''])) {
                    $errors[] = "{$where}, cambio {$n}: «type» tiene que ser ".implode(', ', array_keys(self::TYPES)).'.';
                } elseif (! is_string($change['text'] ?? null) || trim($change['text']) === '') {
                    $errors[] = "{$where}, cambio {$n}: falta el texto.";
                }
            }
        }

        return $errors;
    }

    /** La entrada de una versión, o null si no la tiene. */
    public static function find(string $version): ?array
    {
        foreach (self::entries() as $entry) {
            if ($entry['version'] === $version) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Lo que enseña «Acerca de»: la versión instalada (con su fecha y canal), sus novedades y las
     * de las versiones anteriores. En desarrollo (versión «dev») la actual es la más nueva del fichero.
     *
     * @return array<string, mixed>
     */
    public static function forInstalled(?string $installed = null): array
    {
        $installed ??= (string) config('app.version');
        $entries = self::entries();
        $release = (bool) preg_match('/^\d+\.\d+\.\d+$/', $installed);

        if ($release) {
            $current = self::find($installed);
            $previous = array_values(array_filter($entries, fn ($e) => version_compare($e['version'], $installed, '<')));
        } else {
            $current = $entries[0] ?? null;
            $previous = array_slice($entries, 1);
        }
        $date = $current['date'] ?? config('app.release_date');

        return [
            'installed' => [
                'version' => $installed,
                'date' => $date ? Carbon::parse($date)->format('d/m/Y') : null,
                'channel' => $release ? ($current['channel'] ?? null) : 'desarrollo',
                'development' => ! $release,
            ],
            'current' => $current ? self::present($current) : null,
            'previous' => array_map(self::present(...), $previous),
        ];
    }

    /**
     * Una entrada lista para enseñar: fecha dd/mm/aaaa y cambios agrupados por tipo (en el orden de TYPES).
     *
     * @return array{version: string, date: string, channel: string, count: int, groups: list<array{type: string, label: string, changes: list<string>}>}
     */
    public static function present(array $entry): array
    {
        $groups = [];
        foreach (self::TYPES as $type => $label) {
            $texts = array_values(array_map(fn ($c) => trim($c['text']), array_filter($entry['changes'], fn ($c) => $c['type'] === $type)));
            if ($texts !== []) {
                $groups[] = ['type' => $type, 'label' => $label, 'changes' => $texts];
            }
        }

        return [
            'version' => $entry['version'],
            'date' => Carbon::parse($entry['date'])->format('d/m/Y'),
            'channel' => $entry['channel'],
            'count' => count($entry['changes']),
            'groups' => $groups,
        ];
    }

    /**
     * Añade la entrada vacía de una versión (arriba del todo) y guarda el fichero. Con $date null
     * queda como borrador. Si la versión ya es un borrador, le pone la fecha (se publica con lo que
     * tenga) y devuelve sus cambios para revisarlos.
     *
     * @return list<array{type: string, text: string}>|null los cambios del borrador publicado
     *
     * @throws InvalidArgumentException si la versión no es válida, ya está o no es la más nueva
     */
    public static function addEmpty(string $version, ?string $date, string $channel): ?array
    {
        if (! preg_match('/^\d+\.\d+\.\d+$/', $version)) {
            throw new InvalidArgumentException("Versión no válida: {$version} (X.Y.Z).");
        }
        if (! in_array($channel, self::CHANNELS, true)) {
            throw new InvalidArgumentException("Canal no válido: {$channel}.");
        }
        $entries = is_file(self::path()) ? self::all() : [];
        foreach ($entries as $i => $entry) {
            if ($entry['version'] !== $version) {
                continue;
            }
            if ($entry['date'] !== null || $date === null) {
                throw new InvalidArgumentException("La {$version} ya tiene su entrada.");
            }
            $entries[$i]['date'] = $date;
            $entries[$i]['channel'] = $channel;
            self::write($entries);

            return $entry['changes'];
        }
        $newest = self::entries()[0]['version'] ?? null;
        if ($newest !== null && version_compare($version, $newest, '<')) {
            throw new InvalidArgumentException("La {$version} es anterior a la última del registro ({$newest}).");
        }
        array_unshift($entries, ['version' => $version, 'date' => $date, 'channel' => $channel, 'changes' => []]);
        usort($entries, fn ($a, $b) => version_compare($b['version'], $a['version']));
        self::write($entries);

        return null;
    }

    /** @param  list<array<string, mixed>>  $entries */
    private static function write(array $entries): void
    {
        $json = json_encode(['versions' => $entries], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        file_put_contents(self::path(), $json."\n");
        self::$cache = [];
    }
}
