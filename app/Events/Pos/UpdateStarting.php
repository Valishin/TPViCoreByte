<?php

namespace App\Events\Pos;

/**
 * El equipo empieza a actualizarse (lo avisa tpv-update antes de parar la app):
 * todas las pantallas (caja y móviles) pasan a /actualizando/, que sirve «puerta».
 */
class UpdateStarting extends PosEvent
{
    public function __construct(public string $version) {}

    public function broadcastAs(): string
    {
        return 'update.starting';
    }
}
