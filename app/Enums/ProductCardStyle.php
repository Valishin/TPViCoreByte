<?php

namespace App\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

/** Cómo se ven las tarjetas de producto en la pantalla de pedido (/admin → Ajustes del local). */
enum ProductCardStyle: string implements HasDescription, HasLabel
{
    case Text = 'solo_texto';
    case ImageTop = 'foto_arriba';
    case ImageLeft = 'miniatura_izquierda';
    case ImageBackground = 'foto_fondo';

    public function label(): string
    {
        return match ($this) {
            self::Text => 'Solo texto',
            self::ImageTop => 'Foto arriba',
            self::ImageLeft => 'Miniatura a la izquierda',
            self::ImageBackground => 'Foto de fondo',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Text => 'Nombre y precio, como hasta ahora. Caben más productos en pantalla.',
            self::ImageTop => 'La foto a lo ancho y debajo el nombre y el precio. Tarjetas más altas.',
            self::ImageLeft => 'Una miniatura pequeña y a su derecha el nombre y el precio. Casi el mismo alto que solo texto.',
            self::ImageBackground => 'La foto llena la tarjeta y abajo una franja con el nombre y el precio.',
        };
    }

    /** Si el estilo enseña la foto. */
    public function hasImage(): bool
    {
        return $this !== self::Text;
    }
}
