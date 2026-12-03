<?php

namespace App\Events\Pos;

/** El equipo se va a apagar («Apagar TPV») o se reinicia la aplicación («Reiniciar TPV»): todas las pantallas lo enseñan. */
class EquipmentPowerOff extends PosEvent
{
    public function __construct(public string $accion) {}

    public function broadcastAs(): string
    {
        return 'equipo.apagando';
    }
}
