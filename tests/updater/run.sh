#!/usr/bin/env bash
# Pruebas de tpv-update (y de tpv-desplegar / tpv-estado) en un contenedor debian:13,
# con docker, tailscale y zstd simulados y los scripts reales sobre un /opt/tpv de prueba.
#   scripts/test-updater.sh
set -u
SRC="${SRC:-/src}"
PASS=0; FAIL=0
ok() { PASS=$((PASS + 1)); printf '  \033[32m✓\033[0m %s\n' "$1"; }
ko() { FAIL=$((FAIL + 1)); printf '  \033[31m✗ %s\033[0m\n' "$1"; [ -n "${OUT:-}" ] && printf '%s\n' "$OUT" | tail -15 | sed 's/^/      /'; }
check() { if eval "$2"; then ok "$1"; else ko "$1"; fi; }

export FAKE=/tmp/fake TPV_DIR=/opt/tpv TPV_TEST=1 HEALTH_POLL=1 HEALTH_TIMEOUT=3 ROOT_PREFIX=/tmp/raiz
mkdir -p /fakebin
cp "$SRC/tests/updater/fake-docker" /fakebin/docker
printf '#!/bin/sh\n[ "$1" = -dc ] && exec cat "$2"\nexit 1\n' > /fakebin/zstd
chmod +x /fakebin/*
export PATH="/fakebin:$PATH"
UPDATE="$SRC/scripts/host/tpv-update"

envv() { grep -E "^$1=" "$TPV_DIR/.env" | tail -1 | cut -d= -f2-; }
jget() { sed -nE "s/.*\"$2\"[[:space:]]*:[[:space:]]*\"?([^\",}]*)\"?.*/\1/p" "$1" 2>/dev/null | head -1; }
running() { cat "$FAKE/run/$1" 2>/dev/null; }

# Equipo en la versión 1.2.0 (compose de antes de «puerta»), con una release 1.3.0 dejada.
setup() { # setup [imagen-actual]
    rm -rf "$FAKE" "$TPV_DIR" "$ROOT_PREFIX"; mkdir -p "$FAKE/img" "$FAKE/run" "$TPV_DIR/estado" "$ROOT_PREFIX/usr/local/bin"
    local image="${1:-tpv-hosteleria}"
    printf 'APP_KEY=base64:secreto\nDB_USERNAME=tpv\nDB_DATABASE=tpv\nTPV_IMAGE=%s\nTPV_VERSION=1.2.0\nVERIFACTU_INSTALLATION_NUMBER=20261101-abcd\n' "$image" > "$TPV_DIR/.env"
    cp "$TPV_DIR/.env" /tmp/env-original
    cat > "$TPV_DIR/compose.yaml" <<'YML'
services:
    app:
        image: x
    reverb:
        image: x
    queue:
        image: x
    printing:
        image: x
    scheduler:
        image: x
    pgsql:
        image: postgres
YML
    cp "$TPV_DIR/compose.yaml" /tmp/compose-original
    echo "tpv-update viejo" > "$ROOT_PREFIX/usr/local/bin/tpv-update"
    echo 1.2.0 > "$FAKE/img/$(printf '%s' "$image:1.2.0" | tr '/' '%')"
    echo 1.1.0 > "$FAKE/img/tpv-hosteleria:1.1.0"
    for s in app reverb queue printing scheduler pgsql; do echo 1.2.0 > "$FAKE/run/$s"; done
    echo "esquema-1.2.0" > "$FAKE/db"
    R="$TPV_DIR/releases/1.3.0"; mkdir -p "$R"
    echo "IMAGEN tpv-hosteleria:1.3.0 1.3.0" > "$R/tpv-hosteleria-1.3.0.tar.zst"
    (cd "$R" && sha256sum tpv-hosteleria-1.3.0.tar.zst > SHA256SUMS)
    printf '{"version":"1.3.0","release":"%s","sha256":"x","depositada":"2026-12-01T10:00:00+01:00","desde":"2026-12-01T10:00:00+01:00","intentos":0,"estado":"pendiente","motivo":""}\n' "$R" > "$TPV_DIR/estado/pendiente.json"
}
update() { OUT="$(bash "$UPDATE" "$@" 2>&1)"; CODE=$?; }

echo "▸ Actualización correcta (release local, sin registro)"
setup
update --release "$TPV_DIR/releases/1.3.0"
check "termina bien" '[ "$CODE" = 0 ]'
check "versión 1.3.0 en marcha con la imagen local" '[ "$(envv TPV_VERSION)" = 1.3.0 ] && [ "$(envv TPV_IMAGE)" = tpv-hosteleria ] && [ "$(running app)" = 1.3.0 ]'
check "el resto del .env no se toca" 'diff <(grep -vE "^TPV_(IMAGE|VERSION)=" /tmp/env-original) <(grep -vE "^TPV_(IMAGE|VERSION)=" "$TPV_DIR/.env")'
check "compose nuevo (con «puerta»), y «puerta» arrancada" 'grep -q "^    puerta:" "$TPV_DIR/compose.yaml" && [ "$(running puerta)" = 1.3.0 ]'
check "migrado" '[ "$(cat $FAKE/db)" = esquema-1.3.0 ]'
check "copia cifrada antes de migrar" 'grep -q copia "$FAKE/copias"'
check "aviso a las pantallas" 'grep -q "aviso 1.3.0" "$FAKE/avisos"'
check "queue y scheduler parados ANTES del volcado" 'awk "/stop queue scheduler/{s=NR} /pg_dump/{d=NR} END{exit !(s && d && s<d)}" "$FAKE/llamadas"'
check "scripts del equipo de la versión nueva instalados" '! grep -q viejo "$ROOT_PREFIX/usr/local/bin/tpv-update" && [ -x "$ROOT_PREFIX/usr/local/bin/tpv-update" ] && [ -f "$ROOT_PREFIX/etc/systemd/system/tpv-recuperar.service" ]'
check "se quedan la imagen actual y la anterior; la más antigua, fuera" '[ -f "$FAKE/img/tpv-hosteleria:1.3.0" ] && [ -f "$FAKE/img/tpv-hosteleria:1.2.0" ] && [ ! -f "$FAKE/img/tpv-hosteleria:1.1.0" ]'
check "resultado y progreso «ok»; la pendiente desaparece" '[ "$(jget $TPV_DIR/estado/ultima.json resultado)" = ok ] && [ "$(jget $TPV_DIR/estado/progreso.json estado)" = ok ] && [ ! -f $TPV_DIR/estado/pendiente.json ]'
check "registro local" 'grep -q "Actualizado a 1.3.0" "$TPV_DIR/estado/actualizaciones.log"'
check "sin diario de «en curso»" '[ ! -f "$TPV_DIR/estado/en-curso.json" ]'

echo "▸ Suma que no coincide"
setup
echo "IMAGEN tpv-hosteleria:1.3.0 1.3.0 (cambiado)" > "$TPV_DIR/releases/1.3.0/tpv-hosteleria-1.3.0.tar.zst"
update --release "$TPV_DIR/releases/1.3.0"
check "no actualiza y lo dice" '[ "$CODE" != 0 ] && grep -q "no coincide" <<<"$OUT"'
check "sigue la 1.2.0 sin tocar nada (ni compose ni base de datos)" '[ "$(envv TPV_VERSION)" = 1.2.0 ] && cmp -s /tmp/compose-original "$TPV_DIR/compose.yaml" && [ "$(cat $FAKE/db)" = esquema-1.2.0 ] && [ ! -f "$FAKE/img/tpv-hosteleria:1.3.0" ]'
check "colas arrancadas de nuevo" '[ "$(running queue)" = 1.2.0 ] && [ "$(running scheduler)" = 1.2.0 ]'

echo "▸ Caja abierta"
setup
FAKE_CHECK_FAIL="La caja está abierta: haz el cierre Z." update --release "$TPV_DIR/releases/1.3.0"
check "no actualiza y dice por qué" '[ "$CODE" = 4 ] && grep -q "La caja está abierta" <<<"$OUT"'
check "no para nada ni hace copia" '[ "$(running queue)" = 1.2.0 ] && [ ! -f "$FAKE/copias" ] && ! grep -q "compose stop" "$FAKE/llamadas"'
check "la pendiente queda pospuesta con el motivo (sin contar intento)" '[ "$(jget $TPV_DIR/estado/pendiente.json estado)" = pospuesta ] && grep -q "caja est" $TPV_DIR/estado/pendiente.json && [ "$(jget $TPV_DIR/estado/pendiente.json intentos)" = 0 ]'

echo "▸ Health check fallido: vuelta atrás"
setup
FAKE_UNHEALTHY="app@1.3.0" update --release "$TPV_DIR/releases/1.3.0"
check "falla y vuelve atrás" '[ "$CODE" = 1 ] && grep -q "vuelta atrás a 1.2.0" <<<"$OUT"'
check "versión, compose y base de datos de antes" '[ "$(envv TPV_VERSION)" = 1.2.0 ] && cmp -s /tmp/compose-original "$TPV_DIR/compose.yaml" && [ "$(cat $FAKE/db)" = esquema-1.2.0 ] && [ "$(running app)" = 1.2.0 ]'
check "«puerta» (que no existía) retirada" '[ -z "$(running puerta)" ]'
check "scripts del equipo de antes" 'grep -q viejo "$ROOT_PREFIX/usr/local/bin/tpv-update" && [ ! -f "$ROOT_PREFIX/etc/systemd/system/tpv-recuperar.service" ]'
check "resultado «vuelta_atras» y la pantalla lo dice" '[ "$(jget $TPV_DIR/estado/ultima.json resultado)" = vuelta_atras ] && [ "$(jget $TPV_DIR/estado/progreso.json estado)" = vuelta_atras ]'
check "fallo de la versión: la pendiente pasa a «fallida» con el motivo (no se reintenta)" '[ "$(jget $TPV_DIR/estado/pendiente.json estado)" = fallida ] && grep -q "health check" $TPV_DIR/estado/pendiente.json'
check "se puede volver atrás sin enviar nada: las dos imágenes siguen" '[ -f "$FAKE/img/tpv-hosteleria:1.2.0" ] && [ -f "$FAKE/img/tpv-hosteleria:1.3.0" ]'

echo "▸ «puerta» que no arranca tras actualizar: vuelta atrás"
setup
FAKE_UNHEALTHY="puerta@1.3.0" update --release "$TPV_DIR/releases/1.3.0"
check "cuenta como fallo (fallida)" '[ "$CODE" = 1 ] && [ "$(envv TPV_VERSION)" = 1.2.0 ] && [ "$(jget $TPV_DIR/estado/pendiente.json estado)" = fallida ]'

echo "▸ Migración fallida: vuelta atrás"
setup
FAKE_MIGRATE_FAIL=1.3.0 update --release "$TPV_DIR/releases/1.3.0"
check "vuelve a la 1.2.0 con la base de datos de antes" '[ "$CODE" = 1 ] && [ "$(envv TPV_VERSION)" = 1.2.0 ] && [ "$(cat $FAKE/db)" = esquema-1.2.0 ]'

echo "▸ La copia no se puede hacer: aplazada, no fallida"
setup
mkdir -p /fakebin2; printf '#!/bin/sh\ncase "$*" in *tpv:backup*) exit 1;; esac\nexec /fakebin/docker "$@"\n' > /fakebin2/docker; chmod +x /fakebin2/docker
OUT="$(PATH="/fakebin2:$PATH" bash "$UPDATE" --release "$TPV_DIR/releases/1.3.0" 2>&1)"; CODE=$?
check "no actualiza, no cambia nada y la pendiente sigue «pospuesta»" '[ "$CODE" != 0 ] && [ "$(envv TPV_VERSION)" = 1.2.0 ] && [ "$(jget $TPV_DIR/estado/pendiente.json estado)" = pospuesta ]'

echo "▸ Actualización automática antigua (AUTO_UPDATE_AT)"
setup
mkdir -p "$ROOT_PREFIX/etc/cron.d"; echo "30 4 * * * root /usr/local/bin/tpv-update latest" > "$ROOT_PREFIX/etc/cron.d/tpv-update"
echo "AUTO_UPDATE_AT=04:30" >> "$TPV_DIR/.env"
update --release "$TPV_DIR/releases/1.3.0"
check "se quitan el cron y la variable, y se registra" '[ "$CODE" = 0 ] && [ ! -e "$ROOT_PREFIX/etc/cron.d/tpv-update" ] && ! grep -q AUTO_UPDATE_AT "$TPV_DIR/.env" && grep -q "actualización automática antigua" "$TPV_DIR/estado/actualizaciones.log"'

echo "▸ Equipo que descargaba de GHCR: pasa a imagen local"
setup ghcr.io/icorebyte/tpv-hosteleria
update --release "$TPV_DIR/releases/1.3.0"
check "actualiza con la imagen local" '[ "$CODE" = 0 ] && [ "$(envv TPV_IMAGE)" = tpv-hosteleria ]'
check "la anterior, también con el nombre local (volver atrás sin registro)" '[ -f "$FAKE/img/tpv-hosteleria:1.2.0" ]'
check "se borra el token de GHCR del equipo (docker logout)" 'grep -q "logout ghcr.io" "$FAKE/logouts"'

echo "▸ Volver a la anterior a mano, sin enviar nada"
setup
update --release "$TPV_DIR/releases/1.3.0"
update --local 1.2.0
check "tpv-update --local 1.2.0" '[ "$CODE" = 0 ] && [ "$(envv TPV_VERSION)" = 1.2.0 ] && [ "$(running app)" = 1.2.0 ]'

echo "▸ Corte de luz a mitad"
setup
# Estado tras el corte en «migraciones»: versión nueva en el .env, compose nuevo, copia de lo anterior y volcado.
mkdir -p "$TPV_DIR/rollback" "$TPV_DIR/anterior/files/opt/tpv" "$TPV_DIR/anterior/files/usr/local/bin"
printf 'DUMP:esquema-1.2.0' > "$TPV_DIR/rollback/pre-update.dump"
cp "$TPV_DIR/compose.yaml" "$TPV_DIR/anterior/files/opt/tpv/compose.yaml"
cp "$ROOT_PREFIX/usr/local/bin/tpv-update" "$TPV_DIR/anterior/files/usr/local/bin/tpv-update"
cp "$SRC/docker-compose.prod.yml" "$TPV_DIR/compose.yaml"
sed -i 's/^TPV_VERSION=.*/TPV_VERSION=1.3.0/' "$TPV_DIR/.env"
echo 1.3.0 > "$FAKE/img/tpv-hosteleria:1.3.0"
echo "esquema-a-medias" > "$FAKE/db"; rm -f "$FAKE/run/app" "$FAKE/run/queue" "$FAKE/run/scheduler"
printf '{"version":"1.3.0","anterior":"1.2.0","imagen_anterior":"tpv-hosteleria","fase":"migraciones","inicio":"2026-12-02T03:10:00+01:00","pid":999999}\n' > "$TPV_DIR/estado/en-curso.json"
update --recuperar
check "al arrancar: vuelve a la 1.2.0 con los datos de antes" '[ "$(envv TPV_VERSION)" = 1.2.0 ] && [ "$(cat $FAKE/db)" = esquema-1.2.0 ] && [ "$(running app)" = 1.2.0 ] && cmp -s /tmp/compose-original "$TPV_DIR/compose.yaml"'
check "lo registra y deja la pendiente para el próximo cierre (el corte no cuenta como fallo)" 'grep -q "interrumpida" "$TPV_DIR/estado/actualizaciones.log" && [ "$(jget $TPV_DIR/estado/pendiente.json estado)" = pospuesta ] && [ "$(jget $TPV_DIR/estado/ultima.json resultado)" = interrumpida ] && [ ! -f "$TPV_DIR/estado/en-curso.json" ]'
setup
rm -f "$FAKE/run/queue" "$FAKE/run/scheduler"
printf '{"version":"1.3.0","anterior":"1.2.0","imagen_anterior":"tpv-hosteleria","fase":"copia","inicio":"2026-12-02T03:10:00+01:00","pid":999999}\n' > "$TPV_DIR/estado/en-curso.json"
update --recuperar
check "corte durante la copia: sigue la 1.2.0 y vuelven las colas" '[ "$CODE" = 0 ] && [ "$(envv TPV_VERSION)" = 1.2.0 ] && [ "$(running queue)" = 1.2.0 ] && [ "$(jget $TPV_DIR/estado/ultima.json resultado)" = interrumpida ]'
setup
update --recuperar
check "sin actualización a medias: no hace nada" '[ "$CODE" = 0 ] && [ ! -f "$TPV_DIR/estado/ultima.json" ]'

echo "▸ Una sola a la vez"
setup
exec 8>"$TPV_DIR/estado/.lock"; flock 8
update --release "$TPV_DIR/releases/1.3.0"
check "otra en marcha: no empieza" '[ "$CODE" = 3 ] && grep -q "Ya hay una actualización" <<<"$OUT"'
exec 8>&-

echo "▸ Vigilante (tras el cierre Z)"
VIGIL="$SRC/scripts/host/tpv-vigilante"
vigil() { OUT="$(bash "$VIGIL" 2>&1)"; CODE=$?; }
setup; rm -f "$TPV_DIR/estado/pendiente.json"; : > "$FAKE/llamadas"
vigil
check "sin pendiente: no pregunta nada" '[ "$CODE" = 0 ] && [ ! -s "$FAKE/llamadas" ]'
setup; sed -i 's/"estado":"pendiente"/"estado":"fallida"/' "$TPV_DIR/estado/pendiente.json"; : > "$FAKE/llamadas"
vigil
check "pendiente «fallida»: no se reintenta sola" '[ ! -s "$FAKE/llamadas" ]'
setup; cp "$TPV_DIR/estado/pendiente.json" /tmp/p0
FAKE_VIGILAR=nada vigil
check "«nada» (antes del cierre Z o en la cuenta atrás): no cambia nada" 'cmp -s /tmp/p0 "$TPV_DIR/estado/pendiente.json" && [ "$(envv TPV_VERSION)" = 1.2.0 ]'
setup
FAKE_VIGILAR='pospuesta\thay 1 pedido(s) abierto(s) con productos (Mesa 4 · 23,50 €): al próximo cierre' vigil
check "pedidos abiertos: pospuesta al próximo cierre, con el motivo y registrada" '[ "$(jget $TPV_DIR/estado/pendiente.json estado)" = pospuesta ] && grep -q "Mesa 4" "$TPV_DIR/estado/pendiente.json" && [ "$(jget $TPV_DIR/estado/pendiente.json intentos)" = 0 ] && grep -q "Vigilante: 1.3.0 pospuesta" "$TPV_DIR/estado/actualizaciones.log" && [ "$(envv TPV_VERSION)" = 1.2.0 ]'
setup; cp "$SRC/scripts/host/tpv-update" "$TPV_DIR/releases/1.3.0/tpv-update"; chmod +x "$TPV_DIR/releases/1.3.0/tpv-update"
FAKE_VIGILAR='instalar\tcierre Z' vigil
check "«instalar»: el tpv-update de la release la instala" '[ "$CODE" = 0 ] && [ "$(envv TPV_VERSION)" = 1.3.0 ] && [ ! -f "$TPV_DIR/estado/pendiente.json" ] && grep -q "Vigilante: instalar 1.3.0" "$TPV_DIR/estado/actualizaciones.log"'
setup; echo '{"fase":"migraciones","pid":1}' > "$TPV_DIR/estado/en-curso.json"; : > "$FAKE/llamadas"
FAKE_VIGILAR='instalar' vigil
check "con una actualización en curso: no hace nada" '[ ! -s "$FAKE/llamadas" ] && [ "$(envv TPV_VERSION)" = 1.2.0 ]'

echo
echo "Resultado: $PASS correctas, $FAIL fallidas"
[ "$FAIL" = 0 ]
