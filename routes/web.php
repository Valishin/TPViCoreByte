<?php

use App\Http\Controllers\Admin\FirstRunController;
use App\Http\Controllers\Admin\LibraryImageController;
use App\Http\Controllers\Admin\NetworkNoticeController;
use Illuminate\Support\Facades\Route;

/*
| Ruta comodín de la SPA (Vue Router en modo history).
|
| Todo lo que no sea una ruta del backend devuelve el contenedor de la SPA.
| Las rutas excluidas las registran Laravel o los paquetes (Filament, Livewire,
| Sanctum, broadcasting, /up, assets compilados y storage).
*/
// Primer acceso a /admin: crear el administrador con el código de install.sh.
Route::middleware('throttle:10,1')->group(function () {
    Route::get('/admin/primer-acceso', [FirstRunController::class, 'show'])->name('admin.first-run');
    Route::post('/admin/primer-acceso', [FirstRunController::class, 'store'])->name('admin.first-run.store');
});

// «Entendido» del aviso de /admin de que la IP local ha cambiado (sesión de /admin).
Route::post('/admin/aviso-red', NetworkNoticeController::class)->middleware(['web', 'auth'])->name('admin.network.ack');

// Miniaturas de la biblioteca de imágenes (selector de fotos de /admin).
Route::get('/admin/biblioteca-imagenes/{file}', LibraryImageController::class)
    ->middleware('web')->where('file', '[a-z0-9-]+\\.webp')->name('admin.image-library');

Route::view('/{any?}', 'app')
    ->where('any', '^(?!(admin|api|livewire|filament|broadcasting|sanctum|storage|build|up|css|js|fonts|favicon\.ico|robots\.txt)(/|$)).*$')
    ->name('spa');
