<?php

namespace App\Events\Pos;

/**
 * Salas o mesas creadas, cambiadas o borradas (en /admin o en el diseñador):
 * las cajas y móviles con el plano abierto lo recargan sin salir de la sala ni
 * del pedido en el que están. Al guardar un diseño lleva la sala y su versión.
 */
class FloorChanged extends PosEvent
{
    public function __construct(public ?int $roomId = null, public ?int $version = null) {}

    public function broadcastAs(): string
    {
        return 'floor.changed';
    }
}
