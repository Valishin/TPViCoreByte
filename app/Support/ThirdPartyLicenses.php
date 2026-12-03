<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Librerías de código abierto que van en el programa, con su licencia y su texto (que es lo que
 * piden esas licencias). Se genera sola: las de PHP, de lo que hay instalado (vendor/composer);
 * las de JavaScript, de lo que entra de verdad en la compilación (resources/vite/licencias.js).
 */
final class ThirdPartyLicenses
{
    /** @return list<array{type: string, name: string, version: string, license: string, url: ?string}> */
    public static function all(): array
    {
        $list = [...array_map(fn (array $p) => [
            'type' => 'PHP', 'name' => $p['name'], 'version' => ltrim($p['version'], 'v'),
            'license' => implode(' o ', $p['license'] ?? []) ?: 'sin indicar',
            'url' => $p['homepage'] ?? preg_replace('/\.git$/', '', $p['source']['url'] ?? '') ?: null,
        ], self::composer()), ...array_map(fn (array $p) => [
            'type' => 'JavaScript', 'name' => $p['name'], 'version' => $p['version'], 'license' => $p['license'] ?: 'sin indicar', 'url' => $p['url'] ?? null,
        ], self::npm())];
        usort($list, fn ($a, $b) => [$b['type'], $a['name']] <=> [$a['type'], $b['name']]);

        return $list;
    }

    /** Texto de la licencia (y el aviso NOTICE, si lo hay). null = esa librería no está. */
    public static function text(string $type, string $name): ?string
    {
        if ($type === 'JavaScript') {
            $p = collect(self::npm())->firstWhere('name', $name);

            return $p ? ($p['text'] ?: self::standard($p['license'], $p['author'] ?? '', $p['name'])) : null;
        }
        if (! $p = collect(self::composer())->firstWhere('name', $name)) {
            return null;
        }
        $dir = base_path('vendor/composer/'.$p['install-path']);
        $texts = collect(is_dir($dir) ? File::files($dir) : [])
            ->filter(fn ($f) => preg_match('/^(licen[sc]e|copying|notice)/i', $f->getFilename()))
            ->sortBy(fn ($f) => $f->getFilename())->map(fn ($f) => trim($f->getContents()));

        return $texts->isNotEmpty() ? $texts->implode("\n\n----\n\n")
            : self::standard(implode(' o ', $p['license'] ?? []), implode(', ', array_column($p['authors'] ?? [], 'name')), $name);
    }

    /** Todos los textos en un solo documento. */
    public static function document(): string
    {
        $line = str_repeat('=', 78);

        return 'Licencias de las librerías de código abierto incluidas en '.config('verifactu.system.name').' '.config('verifactu.system.version')."\n\n"
            .implode("\n", array_map(fn ($p) => "{$line}\n{$p['name']} {$p['version']} ({$p['type']}) · {$p['license']}\n{$p['url']}\n{$line}\n\n"
                .self::text($p['type'], $p['name'])."\n", self::all()));
    }

    /** @return list<array<string, mixed>> sin las de desarrollo */
    private static function composer(): array
    {
        $installed = json_decode((string) @file_get_contents(base_path('vendor/composer/installed.json')), true) ?: [];
        $dev = array_flip($installed['dev-package-names'] ?? []);

        return array_values(array_filter($installed['packages'] ?? [], fn (array $p) => ! isset($dev[$p['name']]) && ($p['type'] ?? '') !== 'metapackage'));
    }

    /** @return list<array<string, mixed>> */
    private static function npm(): array
    {
        return json_decode((string) @file_get_contents(public_path('build/licencias-npm.json')), true) ?: [];
    }

    /** Algunos paquetes no traen el fichero: el texto normalizado de la MIT, con sus autores. */
    private static function standard(string $license, string $authors, string $name): string
    {
        $copyright = 'Copyright (c) '.($authors ?: "los autores de {$name}");
        if ($license !== 'MIT') {
            return "{$copyright}\n\nLicencia {$license}. El paquete no incluye el texto: https://spdx.org/licenses/";
        }

        return <<<TXT
            The MIT License (MIT)

            {$copyright}

            Permission is hereby granted, free of charge, to any person obtaining a copy
            of this software and associated documentation files (the "Software"), to deal
            in the Software without restriction, including without limitation the rights
            to use, copy, modify, merge, publish, distribute, sublicense, and/or sell
            copies of the Software, and to permit persons to whom the Software is
            furnished to do so, subject to the following conditions:

            The above copyright notice and this permission notice shall be included in
            all copies or substantial portions of the Software.

            THE SOFTWARE IS PROVIDED "AS IS", WITHOUT WARRANTY OF ANY KIND, EXPRESS OR
            IMPLIED, INCLUDING BUT NOT LIMITED TO THE WARRANTIES OF MERCHANTABILITY,
            FITNESS FOR A PARTICULAR PURPOSE AND NONINFRINGEMENT. IN NO EVENT SHALL THE
            AUTHORS OR COPYRIGHT HOLDERS BE LIABLE FOR ANY CLAIM, DAMAGES OR OTHER
            LIABILITY, WHETHER IN AN ACTION OF CONTRACT, TORT OR OTHERWISE, ARISING FROM,
            OUT OF OR IN CONNECTION WITH THE SOFTWARE OR THE USE OR OTHER DEALINGS IN
            THE SOFTWARE.
            TXT;
    }
}
