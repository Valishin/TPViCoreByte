<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Forma de la mesa en el plano. El taburete (puesto de barra) cuenta como mesa. */
enum TableShape: string implements HasLabel
{
    case Square = 'cuadrada';
    case Rectangular = 'rectangular';
    case Round = 'redonda';
    case Stool = 'taburete';

    public function label(): string
    {
        return match ($this) {
            self::Square => 'Cuadrada',
            self::Rectangular => 'Rectangular',
            self::Round => 'Redonda',
            self::Stool => 'Taburete',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }
}
