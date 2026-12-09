<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Huella de esta instalación (64 hex): un valor aleatorio propio del equipo que, a diferencia del
 * ID del equipo (EquipmentId), NO viaja en las copias (BackupService excluye su carpeta). Si alguien
 * restaura la copia de un equipo en un segundo PC, icorebyte.com ve el mismo ID con dos huellas.
 */
final class InstallationFingerprint
{
    public const DIR = 'private/instalacion';

    public static function get(): string
    {
        $path = storage_path('app/'.self::DIR.'/huella');
        $value = is_file($path) ? trim((string) file_get_contents($path)) : '';
        if (! preg_match('/^[0-9a-f]{64}$/', $value)) {
            $value = hash('sha256', Str::uuid()->toString().random_bytes(16));
            File::ensureDirectoryExists(dirname($path));
            File::put($path, $value."\n");
        }

        return $value;
    }
}
