<?php

namespace App\Exceptions;

use App\Models\Room;
use RuntimeException;

/** Otro usuario ha guardado el diseño de la sala mientras tanto (control de versión optimista). */
class FloorPlanConflictException extends RuntimeException
{
    public function __construct(public readonly Room $room)
    {
        parent::__construct("Otro usuario ha guardado la sala {$room->name} mientras la editabas (a las {$room->updated_at?->format('H:i')}). "
            .'Tus cambios no se han guardado para no pisar los suyos: recarga el diseñador y vuelve a hacerlos.');
    }
}
