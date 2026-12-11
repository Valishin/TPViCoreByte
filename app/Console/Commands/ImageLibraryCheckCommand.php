<?php

namespace App\Console\Commands;

use App\Services\Catalog\ImageLibrary;
use App\Services\Catalog\ProductImage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Valida la biblioteca de imágenes: ids repetidos, categorías desconocidas, archivos que
 * faltan, imágenes sin entrada en el catálogo y tamaños o pesos fuera de rango.
 */
#[Signature('tpv:image-library:check')]
#[Description('Comprueba resources/image-library (catálogo e imágenes)')]
class ImageLibraryCheckCommand extends Command
{
    /** Por encima, error: la imagen no se ha procesado con tpv:image-library:build. */
    public const MAX_BYTES = 60 * 1024;

    /** Por debajo, error: imagen vacía o casi lisa. */
    public const MIN_BYTES = 1024;

    public function handle(ImageLibrary $library): int
    {
        try {
            $entries = $library->entries();
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $errors = [];
        $warnings = [];
        $lowRes = [];
        $ids = [];
        $files = [];
        foreach ($entries as $entry) {
            $id = $entry['id'];
            if (isset($ids[$id])) {
                $errors[] = "Id repetido: {$id}.";
            }
            $ids[$id] = true;
            $files[basename($entry['file'])] = true;
            if (! isset(ImageLibrary::CATEGORIES[$entry['category']])) {
                $errors[] = "{$id}: categoría desconocida «{$entry['category']}».";
            }
            if ($entry['keywords'] === []) {
                $warnings[] = "{$id}: no tiene palabras clave.";
            }
            $path = $library->imageFile($entry);
            if (! is_file($path)) {
                $errors[] = "{$id}: falta el archivo images/{$entry['file']}.";

                continue;
            }
            $bytes = filesize($path);
            $size = @getimagesize($path);
            if ($size === false || ($size['mime'] ?? '') !== 'image/webp') {
                $errors[] = "{$id}: images/{$entry['file']} no es un WebP.";
            } elseif ($size[0] !== ProductImage::SIZE || $size[1] !== ProductImage::SIZE) {
                $errors[] = "{$id}: mide {$size[0]}×{$size[1]} (debe ser ".ProductImage::SIZE.'×'.ProductImage::SIZE.').';
            }
            if ($entry['source_px'] !== null && $entry['source_px'] < ImageLibraryBuildCommand::MIN_SOURCE_PX) {
                $errors[] = "{$id}: la foto de origen mide {$entry['source_px']} px (mínimo ".ImageLibraryBuildCommand::MIN_SOURCE_PX.').';
            } elseif ($entry['source_px'] !== null && $entry['source_px'] < ProductImage::SIZE) {
                $lowRes[] = "{$id} ({$entry['source_px']} px)";
            }
            if ($bytes > self::MAX_BYTES || $bytes < self::MIN_BYTES) {
                $errors[] = sprintf('%s: pesa %.1f KB (entre %d y %d KB).', $id, $bytes / 1024, self::MIN_BYTES / 1024, self::MAX_BYTES / 1024);
            } elseif ($bytes > ProductImage::TARGET_BYTES) {
                $warnings[] = sprintf('%s: pesa %.1f KB (lo ideal, 40 KB o menos).', $id, $bytes / 1024);
            }
        }

        // Solo los archivos de la raíz de images/: las subcarpetas no son de la biblioteca.
        foreach (array_filter(glob($library->imagesPath().'/*') ?: [], 'is_file') as $file) {
            if (! isset($files[basename($file)])) {
                $errors[] = 'Imagen sin entrada en el catálogo: images/'.basename($file).'.';
            }
        }

        if ($lowRes !== []) {
            $warnings[] = sprintf('Baja resolución (origen de menos de %d px, ampliada): %d imágenes: %s.',
                ProductImage::SIZE, count($lowRes), implode(', ', $lowRes));
        }
        foreach ($warnings as $warning) {
            $this->warn($warning);
        }
        foreach ($errors as $error) {
            $this->error($error);
        }
        if ($errors !== []) {
            $this->error(count($errors).' errores en la biblioteca de imágenes.');

            return self::FAILURE;
        }
        $this->info('Biblioteca de imágenes correcta ('.count($entries).' imágenes).');

        return self::SUCCESS;
    }
}
