<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tipo de sala (para el diseñador y los datos de ejemplo). */
enum RoomKind: string implements HasLabel
{
    case Interior = 'interior';
    case Bar = 'barra';
    case Terrace = 'terraza';
    case Other = 'otra';

    public function getLabel(): string
    {
        return match ($this) {
            self::Interior => 'Interior',
            self::Bar => 'Barra',
            self::Terrace => 'Terraza',
            self::Other => 'Otra',
        };
    }
}
