<?php

namespace App\Console\Commands;

use App\Services\Catalog\ImageLibrary;
use App\Services\Catalog\ProductImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

/**
 * Construye la biblioteca de imágenes (resources/image-library) a partir del CSV de
 * productos y de una carpeta con las fotos generadas (<id>.png/.jpg/.webp): las pasa a
 * WebP cuadrado de 400 px y escribe catalog.json. Ver docs/biblioteca-imagenes.md.
 */
#[Signature('tpv:image-library:build
    {--csv=docs/image-library-prompts.csv : Lista de productos (id, nombre, categoria, keywords, prompt_generacion)}
    {--source= : Carpeta con las fotos originales, una por id (calamares-romana.png…)}')]
#[Description('Convierte las fotos de la biblioteca a WebP y genera resources/image-library/catalog.json')]
class ImageLibraryBuildCommand extends Command
{
    private const SOURCE_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp'];

    public function handle(ImageLibrary $library, ProductImage $images): int
    {
        try {
            $rows = ImageLibrary::readCsv(base_path((string) $this->option('csv')));
            $this->validateRows($rows);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $source = $this->option('source') ? rtrim((string) $this->option('source'), '/') : null;
        if ($source !== null && ! is_dir($source)) {
            $this->error("No existe la carpeta {$source}.");

            return self::FAILURE;
        }
        if (! is_dir($library->imagesPath())) {
            mkdir($library->imagesPath(), 0775, true);
        }

        $entries = [];
        $converted = 0;
        $missing = [];
        foreach ($rows as $row) {
            $target = $library->imagesPath()."/{$row['id']}.webp";
            $original = $source !== null ? $this->sourceFile($source, $row['id']) : null;
            if ($original !== null) {
                try {
                    file_put_contents($target, $images->webp((string) file_get_contents($original)));
                    $converted++;
                } catch (RuntimeException $e) {
                    $this->warn("{$row['id']}: {$e->getMessage()}");

                    continue;
                }
            }
            if (! is_file($target)) {
                $missing[] = $row['id'];

                continue;
            }
            $entries[] = [
                'id' => $row['id'],
                'file' => "{$row['id']}.webp",
                'name' => $row['name'],
                'category' => $row['category'],
                'keywords' => $row['keywords'],
            ];
        }

        file_put_contents($library->catalogPath(), json_encode(
            ['entries' => $entries],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
        )."\n");

        $this->info(sprintf('Catálogo: %d imágenes (%d convertidas ahora). Sin foto todavía: %d de %d.',
            count($entries), $converted, count($missing), count($rows)));
        if ($missing !== [] && $this->output->isVerbose()) {
            $this->line('Sin foto: '.implode(', ', $missing));
        } elseif ($missing !== []) {
            $this->line('Sin foto: '.implode(', ', array_slice($missing, 0, 15)).(count($missing) > 15 ? '… (-v para verlas todas)' : ''));
        }

        return $this->call('tpv:image-library:check');
    }

    /**
     * El original de un id: solo <id>.png/.jpg/.webp en la raíz de --source. Las subcarpetas
     * (_descartes, _marcas, _sin_id…) no se leen nunca.
     */
    private function sourceFile(string $dir, string $id): ?string
    {
        foreach (self::SOURCE_EXTENSIONS as $ext) {
            foreach ([$ext, strtoupper($ext)] as $e) {
                if (is_file("{$dir}/{$id}.{$e}")) {
                    return "{$dir}/{$id}.{$e}";
                }
            }
        }

        return null;
    }

    private function validateRows(array $rows): void
    {
        $seen = [];
        foreach ($rows as $i => $row) {
            $line = $i + 2;
            if (! preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $row['id'])) {
                throw new InvalidArgumentException("Línea {$line}: el id «{$row['id']}» solo puede llevar minúsculas, cifras y guiones.");
            }
            if (isset($seen[$row['id']])) {
                throw new InvalidArgumentException("Línea {$line}: el id «{$row['id']}» está repetido (línea {$seen[$row['id']]}).");
            }
            if (! isset(ImageLibrary::CATEGORIES[$row['category']])) {
                throw new InvalidArgumentException("Línea {$line}: categoría desconocida «{$row['category']}».");
            }
            if ($row['name'] === '' || $row['keywords'] === []) {
                throw new InvalidArgumentException("Línea {$line}: faltan el nombre o las palabras clave.");
            }
            $seen[$row['id']] = $line;
        }
    }
}
