#!/bin/sh
# Arranque de cualquier servicio del TPV: cachés de Laravel (con el .env de
# esta instalación) y después el comando del servicio.
set -e

cd /app

# Las cachés dependen del entorno: se generan al arrancar, no al construir.
php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null
php artisan event:cache >/dev/null

# Solo la app (las colas se reinician solas cada hora): al arrancar, todas las pantallas vuelven al
# PIN. Al encender el equipo la base de datos puede tardar más que nosotros: se la espera, y si no
# llega, no se arranca con las sesiones de antes (Docker lo vuelve a intentar).
if [ "${1:-}" = frankenphp ]; then
    # Restauración sin terminar (datos a medias o numeración sin confirmar): no se puede vender, aunque
    # alguien arranque los contenedores a mano. Docker lo vuelve a intentar y arranca cuando termina.
    if [ -e "${TPV_UPDATE_STATE_DIR:-/var/tpv/estado}/restaurando" ]; then
        echo "Hay una restauración de copia sin terminar: sudo tpv-restore --continuar (o repetirla)." >&2
        sleep "${TPV_DB_SLEEP:-5}"
        exit 1
    fi
    tries=0
    until php artisan tpv:cerrar-sesiones >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge "${TPV_DB_TRIES:-30}" ]; then
            echo "La base de datos no responde: no se pueden cerrar las sesiones de la TPV." >&2
            php artisan tpv:cerrar-sesiones >&2 || exit 1
            break
        fi
        sleep "${TPV_DB_SLEEP:-1}"
    done
    # Últimos números emitidos, anotados fuera de la base de datos (protegen la numeración al restaurar una copia).
    php artisan tpv:numeracion --sincronizar >/dev/null 2>&1 || true
fi

exec "$@"
