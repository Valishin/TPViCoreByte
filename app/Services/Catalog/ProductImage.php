<?php

namespace App\Services\Catalog;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Foto de un producto. Al subirla se recorta cuadrada por el centro, se reduce a
 * 400 × 400 (pantallas de alta densidad) y se guarda en WebP de unos 30-40 KB en el
 * disco public (storage/app/public/productos, entra en las copias de seguridad).
 * La original no se guarda. Todo con GD, que ya va en la imagen del equipo: sin
 * internet ni servicios externos.
 */
class ProductImage
{
    public const DIRECTORY = 'productos';

    public const SIZE = 400;

    /** Margen blanco alrededor de las fotos de la biblioteca (encajadas, no recortadas). */
    public const LIBRARY_MARGIN = 16;

    /** Peso al que se apunta; se baja la calidad hasta quedar por debajo (sin pasar de MIN_QUALITY). */
    public const TARGET_BYTES = 40 * 1024;

    private const QUALITIES = [80, 72, 64, 56, 50];

    /** Procesa la imagen subida y devuelve su ruta en el disco public. */
    public function store(UploadedFile|string $source): string
    {
        $path = $source instanceof UploadedFile ? $source->getRealPath() : $source;
        $bytes = $path !== false ? @file_get_contents($path) : false;
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('No se ha podido leer la imagen.');
        }

        $file = self::DIRECTORY.'/'.Str::uuid().'.webp';
        Storage::disk('public')->put($file, $this->webp($bytes));

        return $file;
    }

    /** JPG/PNG/WebP → WebP cuadrado de 400 px y ≤ 40 KB (también la biblioteca de imágenes). */
    public function webp(string $bytes): string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new RuntimeException('El archivo no es una imagen válida (JPG, PNG o WebP).');
        }

        return $this->encode($this->squareCrop($this->orient($image, $bytes)));
    }

    /**
     * Foto de la biblioteca: la imagen entera encajada (sin recortar) y centrada en un cuadrado
     * blanco de 400 px con un margen pequeño. Si es más pequeña se amplía con Lanczos (Imagick;
     * sin Imagick, bicúbico de GD), sin pasar de 400.
     */
    public function libraryWebp(string $bytes, int $margin = self::LIBRARY_MARGIN): string
    {
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            throw new RuntimeException('El archivo no es una imagen válida (JPG, PNG o WebP).');
        }
        $w = imagesx($image);
        $h = imagesy($image);
        $box = self::SIZE - 2 * $margin;
        $scale = $box / max($w, $h);
        $tw = max(1, (int) round($w * $scale));
        $th = max(1, (int) round($h * $scale));
        $scaled = $this->resizeLanczos($bytes, $tw, $th);

        $out = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        if ($scaled !== null) {
            imagealphablending($out, true);
            imagecopy($out, $scaled, intdiv(self::SIZE - $tw, 2), intdiv(self::SIZE - $th, 2), 0, 0, $tw, $th);
        } else {
            imagecopyresampled($out, $image, intdiv(self::SIZE - $tw, 2), intdiv(self::SIZE - $th, 2), 0, 0, $tw, $th, $w, $h);
        }

        return $this->encode($out);
    }

    /** Redimensiona con Lanczos (Imagick); null si no hay Imagick. */
    private function resizeLanczos(string $bytes, int $width, int $height): ?GdImage
    {
        if (! class_exists(\Imagick::class)) {
            return null;
        }
        $im = new \Imagick;
        $im->readImageBlob($bytes);
        $im->resizeImage($width, $height, \Imagick::FILTER_LANCZOS, 1);
        $im->setImageFormat('png');
        $gd = @imagecreatefromstring($im->getImageBlob());
        $im->clear();

        return $gd instanceof GdImage ? $gd : null;
    }

    /**
     * Copia una foto ya procesada (de la biblioteca de imágenes) a las del producto: el
     * producto tiene su propio archivo y no cambia si la biblioteca cambia al actualizar.
     */
    public function storeCopyOf(string $absolutePath): string
    {
        $bytes = @file_get_contents($absolutePath);
        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('No se ha podido leer la imagen de la biblioteca.');
        }
        $file = self::DIRECTORY.'/'.Str::uuid().'.webp';
        Storage::disk('public')->put($file, $bytes);

        return $file;
    }

    /** Copia de la foto (para duplicar un producto: cada uno tiene su archivo). */
    public function copy(?string $path): ?string
    {
        $disk = Storage::disk('public');
        if (! $path || ! $disk->exists($path)) {
            return null;
        }
        $copy = self::DIRECTORY.'/'.Str::uuid().'.webp';
        $disk->copy($path, $copy);

        return $copy;
    }

    public function delete(?string $path): void
    {
        // Solo dentro de la carpeta de productos: nunca otro archivo del disco.
        if ($path && str_starts_with($path, self::DIRECTORY.'/') && ! str_contains($path, '..')) {
            Storage::disk('public')->delete($path);
        }
    }

    /** URL relativa: sirve igual en la caja (localhost) que en los móviles (IP del equipo). */
    public static function url(?string $path): ?string
    {
        return $path ? '/storage/'.ltrim($path, '/') : null;
    }

    /** Las fotos de los móviles llevan la orientación en EXIF: se aplica antes de recortar. */
    private function orient(GdImage $image, string $bytes): GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($bytes, "\xFF\xD8")) {
            return $image;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes));
        $rotated = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    private function squareCrop(GdImage $image): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        $size = min(self::SIZE, $side);

        $out = imagecreatetruecolor($size, $size);
        // Fondo blanco: los PNG con transparencia no salen negros.
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopyresampled($out, $image, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $size, $size, $side, $side);

        return $out;
    }

    private function encode(GdImage $image): string
    {
        $best = null;
        foreach (self::QUALITIES as $quality) {
            ob_start();
            imagewebp($image, null, $quality);
            $best = (string) ob_get_clean();
            if (strlen($best) <= self::TARGET_BYTES) {
                break;
            }
        }
        if ($best === null || $best === '') {
            throw new RuntimeException('No se ha podido convertir la imagen a WebP.');
        }

        return $best;
    }
}
