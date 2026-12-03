<?php

namespace App\Services\Pos;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Cierre de todas las sesiones de la TPV (caja, móviles y repartidores) en el servidor: al
 * arrancar la app y al pedir «Apagar TPV» o «Reiniciar TPV». Siempre se vuelve a entrar con PIN.
 *
 * Cada entrada con PIN guarda en su sesión el sello vigente; cambiar el sello deja sin valor
 * todas las anteriores. No se borran filas de `sessions`: /admin comparte la misma sesión (y no
 * se cierra) y una petición a medias la volvería a escribir.
 */
final class PosSessions
{
    private const CACHE_KEY = 'pos.sesiones.sello';

    private const SESSION_KEY = 'pos.sello';

    public static function invalidateAll(): void
    {
        Cache::forever(self::CACHE_KEY, (string) Str::uuid());
    }

    /** Tras entrar con PIN: esta sesión vale hasta el próximo cierre general. */
    public static function stamp(Request $request): void
    {
        $request->session()->put(self::SESSION_KEY, self::current());
    }

    /** Antes de mirar quién es: si la sesión es de antes del último cierre general, deja de valer. */
    public static function dropIfStale(Request $request): void
    {
        $login = Auth::guard('pos')->getName();
        if (! $request->hasSession() || ! $request->session()->has($login)) {
            return;
        }
        if ($request->session()->get(self::SESSION_KEY) !== self::current()) {
            // Solo lo de la TPV: lo de /admin, en la misma sesión, se queda.
            $request->session()->forget([$login, self::SESSION_KEY, 'password_hash_pos']);
        }
    }

    private static function current(): string
    {
        return Cache::rememberForever(self::CACHE_KEY, fn () => (string) Str::uuid());
    }
}
