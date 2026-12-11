<?php

namespace App\Console\Commands;

use App\Services\Catalog\ImageLibrary;
use App\Services\Catalog\ProductImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * docs/image-library-pendientes.md: los ids del CSV que aún no tienen foto, por categoría y en
 * orden de importancia (lo más pedido en un bar primero), con el nombre exacto del archivo y el
 * prompt listo para copiar. Marca los que solo tienen una foto de marca (en _marcas/).
 * Tiene foto un id con <id>.png/.jpg/.webp en la raíz de --source o ya en la biblioteca.
 */
#[Signature('tpv:image-library:pendientes
    {--source=storage/image-library-raw : Carpeta de los originales}
    {--output=docs/image-library-pendientes.md : Archivo que se escribe}
    {--csv=docs/image-library-prompts.csv : Lista de productos y prompts}')]
#[Description('Escribe la lista de fotos que faltan en la biblioteca de imágenes')]
class ImageLibraryPendingCommand extends Command
{
    /**
     * Categorías de más a menos pedidas en un bar. Dentro de cada una manda el orden del CSV
     * (para subir un producto, súbelo en el CSV).
     */
    public const CATEGORY_ORDER = ['cafes', 'cervezas', 'refrescos', 'tapas', 'bocadillos', 'desayunos', 'vinos',
        'cocteles', 'entrantes', 'licores', 'postres', 'hamburguesas', 'ensaladas', 'carnes', 'pescados', 'pizzas',
        'arroces', 'pastas', 'cuchara', 'menus'];

    private const EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    public function handle(ImageLibrary $library): int
    {
        try {
            $rows = ImageLibrary::readCsv($this->path((string) $this->option('csv')));
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $source = rtrim($this->path((string) $this->option('source')), '/');

        $withPhoto = [];
        $lowRes = [];
        $sourcePx = array_column($library->entries(), 'source_px', 'id');
        foreach ($rows as $row) {
            $id = $row['id'];
            $px = null;
            foreach (self::EXTENSIONS as $ext) {
                if (is_file("{$source}/{$id}.{$ext}") && ($size = @getimagesize("{$source}/{$id}.{$ext}")) !== false) {
                    $px = max($size[0], $size[1]);
                    break;
                }
            }
            if ($px === null && is_file($library->imagesPath()."/{$id}.webp")) {
                $px = $sourcePx[$id] ?? ProductImage::SIZE;
            }
            if ($px !== null) {
                $withPhoto[$id] = true;
                if ($px < ProductImage::SIZE) {
                    $lowRes[] = $row + ['px' => $px];
                }
            }
        }
        $brands = $this->brandPhotos($source, $rows);

        $pending = array_values(array_filter($rows, fn (array $r) => ! isset($withPhoto[$r['id']])));
        $order = array_flip(self::CATEGORY_ORDER);
        $position = array_flip(array_column($rows, 'id'));
        usort($pending, fn ($a, $b) => [$order[$a['category']] ?? 99, $position[$a['id']]] <=> [$order[$b['category']] ?? 99, $position[$b['id']]]);

        $output = $this->path((string) $this->option('output'));
        usort($lowRes, fn ($a, $b) => [$a['px'], $order[$a['category']] ?? 99, $position[$a['id']]] <=> [$b['px'], $order[$b['category']] ?? 99, $position[$b['id']]]);
        file_put_contents($output, $this->markdown($pending, count($rows), count($withPhoto), $brands, $lowRes));

        $this->info(sprintf('%d de %d ids tienen foto; faltan %d (%d solo con foto de marca); %d con baja resolución. Escrito %s.',
            count($withPhoto), count($rows), count($pending),
            count(array_filter($pending, fn ($r) => isset($brands[$r['id']]))), count($lowRes), $this->option('output')));

        return self::SUCCESS;
    }

    /**
     * Fotos de marca apartadas en _marcas/: a qué id corresponderían (por el nombre, sin el
     * prefijo numérico).
     *
     * @return array<string, list<string>> id => archivos
     */
    private function brandPhotos(string $source, array $rows): array
    {
        $files = glob("{$source}/_marcas/*.{png,jpg,jpeg,webp}", GLOB_BRACE) ?: [];
        if ($files === []) {
            return [];
        }
        $matcher = (new ImageLibrary('/'))->useEntries(array_map(fn ($r) => $r + ['file' => "{$r['id']}.webp"], $rows));
        $found = [];
        foreach ($files as $file) {
            $name = str_replace(['_', '-'], ' ', (string) preg_replace('/^\d+[_-]/', '', pathinfo($file, PATHINFO_FILENAME)));
            $entry = $matcher->best($name, null, ImageLibrary::PROPOSE_SCORE);
            if ($entry !== null) {
                $found[$entry['id']][] = basename($file);
            }
        }

        return $found;
    }

    private function markdown(array $pending, int $total, int $done, array $brands, array $lowRes): string
    {
        $out = [
            '# Biblioteca de imágenes: fotos pendientes',
            '',
            '<!-- Lo genera `php artisan tpv:image-library:pendientes`: no lo edites a mano. -->',
            '',
            sprintf('**%d de %d** ids tienen foto; faltan **%d**. Ordenadas por categoría y, dentro de cada una, de lo más pedido en un bar a lo menos.', $done, $total, count($pending)),
            '',
            'Guarda cada foto con el nombre exacto que se indica en `storage/image-library-raw/` (PNG cuadrado, '
                .'mejor de 1024 px). ⚠ **de marca**: la foto que había era de una marca y está en `_marcas/`; '
                .'hace falta una genérica, sin logos ni etiquetas.',
        ];
        $current = null;
        foreach ($pending as $row) {
            if ($row['category'] !== $current) {
                $current = $row['category'];
                $count = count(array_filter($pending, fn ($r) => $r['category'] === $current));
                $out[] = '';
                $out[] = '## '.ImageLibrary::categoryLabel($current)." ({$count})";
            }
            $out[] = '';
            $line = "### `{$row['id']}.png` — {$row['name']}";
            if (isset($brands[$row['id']])) {
                $line .= ' ⚠ de marca ('.implode(', ', array_map(fn ($f) => "`_marcas/{$f}`", $brands[$row['id']])).')';
            }
            $out[] = $line;
            $out[] = '';
            $out[] = '```text';
            $out[] = $row['prompt'];
            $out[] = '```';
        }
        if ($pending === []) {
            $out[] = '';
            $out[] = 'No falta ninguna.';
        }

        $out[] = '';
        $out[] = '## Mejorar calidad ('.count($lowRes).')';
        $out[] = '';
        if ($lowRes === []) {
            $out[] = 'Todas las fotos miden '.ProductImage::SIZE.' px o más.';
        } else {
            $out[] = 'Fotos que ya están en la biblioteca, pero cuyo original mide menos de '.ProductImage::SIZE
                .' px de lado mayor (se amplían y pueden verse algo borrosas). Para sustituirlas, guarda una '
                .'foto mejor con el mismo nombre. De la más pequeña a la más grande.';
            $out[] = '';
            $out[] = '| Archivo | Producto | Lado mayor |';
            $out[] = '|---|---|---|';
            foreach ($lowRes as $row) {
                $out[] = "| `{$row['id']}.png` | {$row['name']} | {$row['px']} px |";
            }
            foreach ($lowRes as $row) {
                $out[] = '';
                $out[] = "### `{$row['id']}.png` — {$row['name']}";
                $out[] = '';
                $out[] = '```text';
                $out[] = $row['prompt'];
                $out[] = '```';
            }
        }

        return implode("\n", $out)."\n";
    }

    private function path(string $path): string
    {
        return str_starts_with($path, '/') ? $path : base_path($path);
    }
}
