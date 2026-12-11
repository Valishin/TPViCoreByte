#!/usr/bin/env bash
# Entorno temporal y aislado para capturas y pruebas en el navegador, sin tocar la base de
# desarrollo (`laravel`). Usa su propia base (`ui_tmp`), sus propios assets compilados, su propia
# carpeta de fotos y su propia cookie de sesión.
#
#   scripts/ui-tmp.sh up [dataset]   monta el entorno (dataset por defecto: pizzeria_mixta)
#   scripts/ui-tmp.sh check          vuelve a comprobar que todo apunta a la base temporal
#   scripts/ui-tmp.sh artisan …      artisan contra la base temporal (p. ej. tinker --execute '…')
#   scripts/ui-tmp.sh down           lo desmonta: contenedor, base temporal y archivos
#
# Abre http://127.0.0.1:8091 (no localhost: así su cookie no se mezcla con la de :8081).
#
# Antes de arrancar comprueba que la base de datos, la caché, las sesiones y la cola apuntan a
# `ui_tmp`; después de arrancar, que una petición web crea su sesión en `ui_tmp` y no en la base de
# desarrollo. Si algo falla, desmonta y se para. No usa `artisan serve`: su proceso hijo no hereda
# las variables de entorno y acabaría usando el `.env` (la base de desarrollo).
set -euo pipefail
cd "$(dirname "$0")/.."

NAME=tpv-ui-tmp
DB=ui_tmp
PORT=8091
HOST=127.0.0.1
IMAGE=sail-8.4/app
WORK="${TMPDIR:-/tmp}/tpv-ui-tmp"
DEV_DB=$(grep -E '^DB_DATABASE=' .env | cut -d= -f2)
DB_USER=$(grep -E '^DB_USERNAME=' .env | cut -d= -f2)

die() { echo "ui-tmp: $*" >&2; exit 1; }

pgsql() {
    local id
    id=$(docker compose ps -q pgsql 2>/dev/null)
    [ -n "$id" ] || die "PostgreSQL de Sail no está arrancado (./vendor/bin/sail up -d)."
    echo "$id"
}

psql_on() { docker exec "$(pgsql)" psql -U "$DB_USER" -d "$1" -tAc "$2"; }

[ "$DB" != "$DEV_DB" ] || die "la base temporal no puede llamarse como la de desarrollo ($DEV_DB)."

# Variables que aíslan el entorno. La caché, las sesiones y la cola usan la conexión por defecto,
# así que con DB_DATABASE apuntan a la base temporal; se fijan también a mano por si el .env cambia.
ENV_ARGS=(
    -e DB_DATABASE="$DB"
    -e DB_CACHE_CONNECTION=pgsql -e SESSION_CONNECTION=pgsql -e DB_QUEUE_CONNECTION=pgsql
    -e CACHE_STORE=database -e SESSION_DRIVER=database -e QUEUE_CONNECTION=database
    -e BROADCAST_CONNECTION=log
    -e APP_URL="http://$HOST:$PORT" -e SANCTUM_STATEFUL_DOMAINS="$HOST:$PORT"
    -e SESSION_COOKIE=ui_tmp_session -e SESSION_DOMAIN=
    -e PHP_CLI_SERVER_WORKERS=4
)

network() { docker inspect -f '{{range $k, $v := .NetworkSettings.Networks}}{{$k}}{{end}}' "$(pgsql)"; }

# artisan contra la base temporal. EXTRA_ENV: variables -e adicionales.
EXTRA_ENV=()
run_artisan() {
    docker run --rm --network "$(network)" -v "$PWD":/var/www/html -w /var/www/html \
        "${ENV_ARGS[@]}" ${EXTRA_ENV[@]+"${EXTRA_ENV[@]}"} --entrypoint php "$IMAGE" artisan "$@"
}

# Lee la configuración tal como la ve Laravel (incluida una caché de config, si la hubiera).
check_config() {
    local out
    out=$(run_artisan tinker --execute '
            $db = fn ($c) => config("database.connections.".($c ?: config("database.default")).".database");
            $store = config("cache.default");
            echo implode(" ", [
                "db=".$db(null),
                "cache=".$store.":".($store === "database" ? $db(config("cache.stores.database.connection")) : "-"),
                "session=".config("session.driver").":".(config("session.driver") === "database" ? $db(config("session.connection")) : "-"),
                "queue=".config("queue.default").":".(config("queue.default") === "database" ? $db(config("queue.connections.database.connection")) : "-"),
            ]);' 2>&1 | tail -1)
    echo "  $out"
    for part in $out; do
        case "$part" in
            *:-) ;;
            *"$DB") ;;
            *) die "«$part» no apunta a la base temporal $DB. No arranco nada." ;;
        esac
    done
}

check_web() {
    local before after tmp
    before=$(psql_on "$DEV_DB" "select count(*) from sessions")
    curl -s -o /dev/null "http://$HOST:$PORT/sanctum/csrf-cookie" -H "Referer: http://$HOST:$PORT/"
    after=$(psql_on "$DEV_DB" "select count(*) from sessions")
    tmp=$(psql_on "$DB" "select count(*) from sessions")
    [ "$before" = "$after" ] || { cmd_down; die "una petición web creó una sesión en la base de desarrollo. Desmontado."; }
    [ "$tmp" -gt 0 ] || { cmd_down; die "la petición web no creó la sesión en $DB. Desmontado."; }
    echo "  web: la sesión se guarda en $DB; $DEV_DB sin cambios"
}

cmd_up() {
    local dataset=${1:-pizzeria_mixta}
    docker ps -a --format '{{.Names}}' | grep -qx "$NAME" && die "ya está montado; usa «down» primero."

    echo "1/5 Comprobando que todo apunta a $DB…"
    check_config

    echo "2/5 Base temporal $DB con el dataset $dataset…"
    psql_on postgres "DROP DATABASE IF EXISTS $DB WITH (FORCE)" >/dev/null
    psql_on postgres "CREATE DATABASE $DB" >/dev/null
    EXTRA_ENV=(-e DEMO_DATASET="$dataset")
    run_artisan migrate:fresh --seed --force >/dev/null
    EXTRA_ENV=()

    echo "3/5 Compilando los assets aparte (sin tocar public/ ni public/hot)…"
    rm -rf "$WORK"; mkdir -p "$WORK/public" "$WORK/storage-public"
    rsync -a --exclude hot --exclude build --exclude storage public/ "$WORK/public/"
    ln -s /var/www/html/storage/app/public "$WORK/public/storage"
    npx vite build --outDir "$WORK/public/build" --emptyOutDir >/dev/null

    echo "4/5 Arrancando en http://$HOST:$PORT…"
    docker run -d --name "$NAME" --network "$(network)" -p "$PORT:$PORT" \
        -v "$PWD":/var/www/html -v "$WORK/public":/var/www/html/public \
        -v "$WORK/storage-public":/var/www/html/storage/app/public \
        "${ENV_ARGS[@]}" -w /var/www/html/public --entrypoint php "$IMAGE" \
        -S "0.0.0.0:$PORT" /var/www/html/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php >/dev/null
    for _ in $(seq 1 20); do curl -s -o /dev/null "http://$HOST:$PORT/up" && break; sleep 0.5; done

    echo "5/5 Comprobando la web…"
    check_web
    echo "Listo: http://$HOST:$PORT (fotos subidas en $WORK/storage-public). Desmonta con «down»."
}

cmd_check() {
    docker ps --format '{{.Names}}' | grep -qx "$NAME" || die "no está montado."
    check_config
    check_web
}

cmd_down() {
    docker rm -f "$NAME" >/dev/null 2>&1 || true
    psql_on postgres "DROP DATABASE IF EXISTS $DB WITH (FORCE)" >/dev/null
    rm -rf "$WORK"
    echo "Desmontado: sin contenedor, sin base $DB y sin $WORK. Sesiones en $DEV_DB: $(psql_on "$DEV_DB" "select count(*) from sessions")."
}

case "${1:-}" in
    up) shift; cmd_up "$@" ;;
    check) cmd_check ;;
    artisan) shift; run_artisan "$@" ;;
    down) cmd_down ;;
    *) sed -n '2,13p' "$0" | sed 's/^# \{0,1\}//'; exit 1 ;;
esac
