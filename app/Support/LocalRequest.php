<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * ¿La petición viene de la caja del PROPIO equipo (el kiosco, que entra por
 * http://localhost)? No basta la cabecera Host (un móvil la puede falsear): además,
 * la conexión tiene que llegar desde el propio anfitrión, que dentro de Docker es la
 * puerta de enlace de la red de la app (o loopback). Desde un móvil llega con su IP.
 * Lo usan «Apagar TPV» y «Reiniciar TPV».
 */
final class LocalRequest
{
    private const LOCAL_HOSTS = ['localhost', '127.0.0.1', '::1'];

    public static function fromEquipment(Request $request): bool
    {
        if (! in_array(strtolower($request->getHost()), self::LOCAL_HOSTS, true)) {
            return false;
        }
        $ip = $request->ip();

        return in_array($ip, ['127.0.0.1', '::1'], true) || ($ip !== null && $ip === self::hostGateway());
    }

    /** IP del anfitrión vista desde el contenedor: la puerta de enlace por defecto (/proc/net/route). */
    public static function hostGateway(): ?string
    {
        if ($configured = config('tpv.host_gateway')) {
            return $configured;
        }
        $routes = @file('/proc/net/route', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach (array_slice($routes, 1) as $line) {
            $cols = preg_split('/\s+/', trim($line));
            if (($cols[1] ?? null) === '00000000' && isset($cols[2]) && $cols[2] !== '00000000') {
                return long2ip((int) hexdec(implode('', array_reverse(str_split($cols[2], 2)))));
            }
        }

        return null;
    }
}
