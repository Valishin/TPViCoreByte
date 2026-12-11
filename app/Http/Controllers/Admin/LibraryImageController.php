<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Catalog\ImageLibrary;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Miniaturas de la biblioteca de imágenes para el selector de /admin (salen del propio equipo). */
class LibraryImageController extends Controller
{
    public function __invoke(ImageLibrary $library, string $file): BinaryFileResponse
    {
        abort_unless(auth()->check(), 403);
        $path = $library->imagesPath().'/'.basename($file);
        abort_unless(preg_match('/^[a-z0-9-]+\.webp$/', $file) && is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
