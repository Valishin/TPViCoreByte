<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/**
 * Cómo se ajustan las fotos propias del local a la zona de foto de la tarjeta (/admin → Ajustes
 * del local → Pantalla de pedido). Las de la biblioteca de imágenes se encajan siempre.
 */
enum ProductImageFit: string implements HasDescription, HasLabel
{
    case Contain = 'encajar';
    case Cover = 'rellenar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Contain => 'Encajar (se ve entera)',
            self::Cover => 'Rellenar (recorta)',
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Contain => 'La foto entera, sobre fondo blanco. Lo mejor para bebidas y fotos verticales.',
            self::Cover => 'La foto llena la zona y se recortan los bordes que sobran.',
        };
    }

    /** Valor para la SPA (object-fit). */
    public function css(): string
    {
        return $this === self::Cover ? 'cover' : 'contain';
    }
}
