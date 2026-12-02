<?php

namespace App\Events\Pos;

/** El equipo se va a apagar o reiniciar («Apagar TPV» en la caja): las demás pantallas lo avisan. */
class EquipmentPowerOff extends PosEvent
{
    public function __construct(public string $accion) {}

    public function broadcastAs(): string
    {
        return 'equipo.apagando';
    }
}
