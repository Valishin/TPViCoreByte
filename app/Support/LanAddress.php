<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * IP local real del equipo (la calcula el propio equipo con tpv-red, fuera de Docker, al
 * arrancar y cada 2 minutos, y la deja en /opt/tpv/estado/red.json): la del aviso
 * «Móviles: http://…» de la caja. Si el router la cambia, /admin lo avisa hasta que se
 * confirma («Entendido»).
 */
final class LanAddress
{
    private const SEEN = 'red.ip_vista';

    /** @return array{ip: ?string, interfaz: ?string, anterior: ?string, cambiada: ?Carbon}|null */
    public static function state(): ?array
    {
        $file = rtrim((string) config('tpv.updates.state_dir'), '/').'/red.json';
        $data = is_file($file) ? json_decode((string) @file_get_contents($file), true) : null;
        if (! is_array($data) || ! filter_var($data['ip'] ?? null, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return null;
        }
        try {
            $changed = ! empty($data['cambiada']) ? Carbon::parse($data['cambiada']) : null;
        } catch (\Throwable) {
            $changed = null;
        }

        return [
            'ip' => $data['ip'],
            'interfaz' => $data['interfaz'] ?? null,
            'anterior' => filter_var($data['anterior'] ?? null, FILTER_VALIDATE_IP) ?: null,
            'cambiada' => $changed,
        ];
    }

    public static function current(): ?string
    {
        return self::state()['ip'] ?? null;
    }

    /** Aviso de /admin: la IP ha cambiado y aún no se ha confirmado. */
    public static function changeWarning(): ?string
    {
        $s = self::state();
        if (! $s || ! $s['anterior'] || ! $s['cambiada'] || Cache::get(self::SEEN) === $s['ip']) {
            return null;
        }

        return "La dirección del TPV en la red local ha cambiado (antes http://{$s['anterior']}, desde el "
            .$s['cambiada']->timezone(config('app.timezone'))->format('d/m/Y H:i')
            ."). Los móviles deben usar la nueva dirección http://{$s['ip']}. Para que no vuelva a cambiar, "
            .'reserva la IP del equipo en el router (guía de instalación, «Red: IP fija reservada en el router»).';
    }

    public static function acknowledge(): void
    {
        if ($ip = self::current()) {
            Cache::forever(self::SEEN, $ip);
        }
    }
}
