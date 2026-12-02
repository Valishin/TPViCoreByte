<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * ID de este equipo (tpv-xxxxxxxxxxxx): se crea la primera vez y se guarda en el volumen de
 * la app (storage/app/private/equipo.id). Va en las copias (los archivos): si se restaura en
 * un equipo nuevo para sustituir a uno roto, sigue con su misma carpeta de copias.
 * Lo usan las copias para no mezclar carpetas: cada destino lleva un equipo.json con el ID
 * del equipo al que pertenece (BackupService).
 */
final class EquipmentId
{
    public static function path(): string
    {
        return storage_path('app/private/equipo.id');
    }

    public static function get(): string
    {
        $path = self::path();
        $id = is_file($path) ? trim((string) file_get_contents($path)) : '';
        if (! preg_match('/^tpv-[a-z0-9]{12}$/', $id)) {
            $id = 'tpv-'.Str::lower(Str::random(12));
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $id."\n");
        }

        return $id;
    }

    /** Contenido de equipo.json para una carpeta de copias. */
    public static function manifest(): string
    {
        return json_encode([
            'id' => self::get(),
            'nombre' => Setting::query()->value('trade_name'),
            'nota' => 'Carpeta de copias de este equipo TPV. No la uses para otro equipo.',
            'creado' => now()->toIso8601String(),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n";
    }

    /**
     * ¿De quién es la carpeta? null = de nadie (se puede reclamar); true = de este equipo;
     * string = descripción del otro equipo.
     */
    public static function owner(?string $json): bool|string|null
    {
        if ($json === null || trim($json) === '') {
            return null;
        }
        $data = json_decode($json, true);
        $id = is_array($data) ? ($data['id'] ?? null) : null;
        if ($id === self::get()) {
            return true;
        }

        return 'del equipo '.($id ?: 'desconocido').(! empty($data['nombre']) ? " («{$data['nombre']}»)" : '');
    }
}
