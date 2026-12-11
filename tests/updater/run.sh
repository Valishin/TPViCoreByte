#!/usr/bin/env bash
# Pruebas de tpv-update (y de tpv-desplegar / tpv-estado) en un contenedor debian:13,
# con docker, tailscale y zstd simulados y los scripts reales sobre un /opt/tpv de prueba.
#   scripts/test-updater.sh
set -u
SRC="${SRC:-/src}"
# Solo dentro del contenedor desechable de scripts/test-updater.sh: fuera, los scripts usarían el
# docker de verdad (y pararían, por ejemplo, los contenedores de Sail).
if [ ! -f /.dockerenv ] || [ ! -d "$SRC/tests/updater" ]; then
    echo "Estas pruebas se lanzan con scripts/test-updater.sh (en un contenedor debian:13)." >&2
    exit 2
fi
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
update --release "$TPV_DIR/releases/1.3.0"
check "la versión queda una vez en el histórico del equipo («Acerca de»)" '[ "$(cut -d" " -f1 "$TPV_DIR/estado/versiones.txt")" = 1.3.0 ]'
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
check "una versión que no se queda no entra en el histórico" '[ ! -e "$TPV_DIR/estado/versiones.txt" ]'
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

echo "▸ Taller: tpv-desplegar y tpv-estado (Tailscale simulado)"
command -v jq >/dev/null || { apt-get update -qq >/dev/null 2>&1; apt-get install -y -qq jq >/dev/null 2>&1; }
cp "$SRC/tests/updater/fake-tailscale" /fakebin/tailscale; cp "$SRC/tests/updater/fake-ssh" /fakebin/ssh
cp "$SRC/tests/updater/fake-ssh-keyscan" /fakebin/ssh-keyscan; cp "$SRC/tests/updater/fake-ssh-keygen" /fakebin/ssh-keygen; chmod +x /fakebin/*
export TALLER_DIR=/tmp/taller FAKE_TS_STATUS=/tmp/ts-status TPV_TALLER_LIB="$SRC/scripts/taller/tpv-taller-comun.sh" TPV_SELF_HOST=tpv-taller
DESPLEGAR="$SRC/scripts/taller/tpv-desplegar"; ESTADO="$SRC/scripts/taller/tpv-estado"
equipo() { # equipo <host> [imagen]: un equipo en 1.2.0 sin release ni pendiente
    local e="/tmp/eq/$1"
    TPV_DIR="$e/opt/tpv" FAKE="$e/fake" ROOT_PREFIX="$e/raiz" setup "${2:-tpv-hosteleria}"
    rm -rf "$e/opt/tpv/releases/1.3.0" "$e/opt/tpv/estado/pendiente.json"
    : > "$e/env"
}
taller() {
    rm -rf /tmp/taller /tmp/eq; mkdir -p /tmp/taller/releases/1.3.0
    local r=/tmp/taller/releases/1.3.0
    echo "IMAGEN tpv-hosteleria:1.3.0 1.3.0" > "$r/tpv-hosteleria-1.3.0.tar.zst"
    cp "$UPDATE" "$r/tpv-update"; chmod 755 "$r/tpv-update"; echo instalador > "$r/tpv-instalador-1.3.0.tar.gz"
    (cd "$r" && sha256sum tpv-hosteleria-1.3.0.tar.zst tpv-update tpv-instalador-1.3.0.tar.gz > SHA256SUMS)
    printf '# nombre  host\nBar X          tpv-bar-x\nBar Y          tpv-bar-y\nApagado        tpv-off\n' > /tmp/taller/equipos.txt
    # Dados de alta (huella guardada con tpv-equipo-alta).
    printf 'tpv-bar-x ssh-ed25519 AAAAC3claveTpv-bar-x\ntpv-bar-y ssh-ed25519 AAAAC3claveTpv-bar-y\ntpv-off ssh-ed25519 AAAAC3claveTpv-off\n' > /tmp/taller/known_hosts
    printf '100.64.0.2  tpv-bar-x  tagged-devices linux  -\n100.64.0.3  tpv-bar-y  tagged-devices linux  idle\n100.64.0.4  tpv-off  tagged-devices linux  offline, last seen 2d ago\n' > /tmp/ts-status
    equipo tpv-bar-x; equipo tpv-bar-y; mkdir -p /tmp/eq/tpv-off
    firmada
}
# git del taller: «git show origin/main:ruta» lee de /tmp/taller/main.
cat > /fakebin/git <<'SH'
#!/bin/sh
[ "$3" = show ] && exec cat "/tmp/taller/main/${4#origin/main:}"
[ "$3" = fetch ] && echo "$*" >> /tmp/taller/git-fetch
exit 0
SH
chmod +x /fakebin/git
DEC=/tmp/taller/main/docs/verifactu/declaraciones
firmada() { # declaración firmada de la 1.3.0 en main
    mkdir -p "$DEC"; printf '# DECLARACIÓN RESPONSABLE\n\n1.3.0\n\n5 de diciembre de 2026, en Sant Feliu\n' > "$DEC/1.3.0.md"
    printf '%%PDF-1.7\n<< /Type /Sig /ByteRange [0 10 20 30] >>\n' > "$DEC/1.3.0.pdf"
}
desplegar() { OUT="$(bash "$DESPLEGAR" "$@" 2>&1)"; CODE=$?; }
eqv() { grep -E "^TPV_VERSION=" "/tmp/eq/$1/opt/tpv/.env" | cut -d= -f2-; }

taller
desplegar "Bar X" 1.3.0 --ahora
check "--ahora: envía la release, comprueba la suma y actualiza" '[ "$CODE" = 0 ] && [ "$(eqv tpv-bar-x)" = 1.3.0 ] && grep -q "suma comprobada" <<<"$OUT" && grep -q "actualizado a 1.3.0" <<<"$OUT"'
check "…y enseña el resultado que deja el equipo" 'grep -q "\"resultado\":\"ok\"" <<<"$OUT"'
desplegar tpv-bar-x 1.3.0 --ahora
check "otra vez: ya está en esa versión, no envía nada" '[ "$CODE" = 0 ] && grep -q "ya está en 1.3.0" <<<"$OUT" && ! grep -q enviando <<<"$OUT"'
taller; mkdir -p /tmp/eq/tpv-bar-x/opt/tpv/releases/1.3.0; cp /tmp/taller/releases/1.3.0/{tpv-hosteleria-1.3.0.tar.zst,tpv-update} /tmp/eq/tpv-bar-x/opt/tpv/releases/1.3.0/
grep -v instalador /tmp/taller/releases/1.3.0/SHA256SUMS > /tmp/eq/tpv-bar-x/opt/tpv/releases/1.3.0/SHA256SUMS
desplegar "Bar X" 1.3.0 --ahora
check "release ya enviada (y buena): no la reenvía" '[ "$CODE" = 0 ] && grep -q "ya tiene la release" <<<"$OUT" && ! grep -q enviando <<<"$OUT" && [ "$(eqv tpv-bar-x)" = 1.3.0 ]'

echo "▸ Declaración responsable firmada: obligatoria para los clientes"
EX=/tmp/eq/tpv-bar-x/opt/tpv
negado() { [ "$CODE" != 0 ] && grep -q "falta la declaración responsable firmada de la 1.3.0 ($1" <<<"$OUT" && [ "$(eqv tpv-bar-x)" = 1.2.0 ] && ! grep -q enviando <<<"$OUT" && [ ! -e $EX/releases/1.3.0 ] && [ ! -e $EX/estado/declaraciones ] && [ ! -e $EX/estado/pendiente.json ]; }
taller; desplegar "Bar X" 1.3.0 --ahora
check "firmada: va con la versión, legible por la app, y se mira main al día" '[ "$CODE" = 0 ] && cmp -s $DEC/1.3.0.md $EX/estado/declaraciones/1.3.0.md && cmp -s $DEC/1.3.0.pdf $EX/estado/declaraciones/1.3.0.pdf && [ "$(stat -c %a $EX/estado/declaraciones/1.3.0.pdf)" = 644 ] && grep -q "fetch --quiet origin main" /tmp/taller/git-fetch'
rm -rf $EX/estado/declaraciones; desplegar "Bar X" 1.3.0
check "equipo que ya está en esa versión: se le lleva igual la declaración" '[ "$CODE" = 0 ] && [ -f $EX/estado/declaraciones/1.3.0.pdf ] && ! grep -q enviando <<<"$OUT"'
taller; rm "$DEC/1.3.0.pdf"; desplegar "Bar X" 1.3.0 --ahora
check "sin ella, a un cliente no se envía nada (--ahora)" 'negado "no está en main"'
desplegar "Bar X" 1.3.0
check "…ni se deja pendiente" 'negado "no está en main"'
taller; printf '%%PDF-1.7\nsin firma\n' > "$DEC/1.3.0.pdf"; desplegar "Bar X" 1.3.0 --ahora
check "PDF sin firmar: no vale" 'negado "el PDF no lleva firma"'
taller; echo "> **Borrador pendiente de revisión**" >> "$DEC/1.3.0.md"; desplegar "Bar X" 1.3.0 --ahora
check "texto en borrador: no vale" 'negado "el texto es un borrador"'
taller; sed -i 's/^1.3.0$/1.2.0/' "$DEC/1.3.0.md"; desplegar "Bar X" 1.3.0 --ahora
check "la de otra versión: no vale" 'negado "el texto es un borrador o no es el de la 1.3.0"'
taller; rm -r "$DEC"; echo TPV_INSTALL_MODE=pruebas >> $EX/.env; desplegar "Bar X" 1.3.0 --ahora
check "instalación de pruebas: se despliega sin ella" '[ "$CODE" = 0 ] && [ "$(eqv tpv-bar-x)" = 1.3.0 ] && grep -q "es una instalación de pruebas" <<<"$OUT"'
for modo in cliente demo; do
    taller; rm -r "$DEC"; echo "TPV_INSTALL_MODE=$modo" >> $EX/.env; desplegar "Bar X" 1.3.0 --ahora
    check "instalación «$modo»: no" 'negado "no está en main"'
done
taller; rm -r "$DEC"; echo 'export FAKE_HAS_VIGILAR=1' > /tmp/eq/tpv-bar-x/env; desplegar --cancelar "Bar X"
check "--cancelar no la necesita" '[ "$CODE" = 0 ]'

taller
FAKE_CORRUPT=1 desplegar "Bar X" 1.3.0 --ahora
check "suma que no coincide: no deja nada y lo dice" '[ "$CODE" != 0 ] && grep -q "La suma no coincide" <<<"$OUT" && [ ! -d /tmp/eq/tpv-bar-x/opt/tpv/releases/1.3.0 ] && [ ! -d /tmp/eq/tpv-bar-x/opt/tpv/releases/1.3.0.tmp ] && [ "$(eqv tpv-bar-x)" = 1.2.0 ]'

taller
echo 'export FAKE_CHECK_FAIL="La caja está abierta: haz el cierre Z."' > /tmp/eq/tpv-bar-x/env
desplegar "Bar X" 1.3.0 --ahora
check "caja abierta: no actualiza y dice por qué" '[ "$CODE" != 0 ] && grep -q "La caja está abierta" <<<"$OUT" && grep -q "no se cumplen las condiciones" <<<"$OUT" && [ "$(eqv tpv-bar-x)" = 1.2.0 ]'

taller
echo 'export FAKE_UNHEALTHY="app@1.3.0"' > /tmp/eq/tpv-bar-x/env
desplegar "Bar X" 1.3.0 --ahora
check "health check fallido: vuelta atrás y lo dice" '[ "$CODE" != 0 ] && grep -q "vuelta atrás" <<<"$OUT" && [ "$(eqv tpv-bar-x)" = 1.2.0 ]'

taller
desplegar Apagado 1.3.0
check "equipo apagado: lo dice y no envía nada" '[ "$CODE" != 0 ] && grep -q "apagado o sin conexión" <<<"$OUT"'
desplegar "Bar X" Apagado "Bar Y" 1.3.0 --ahora
check "varios: uno detrás de otro; el apagado se salta y sale en el resumen" '[ "$CODE" != 0 ] && [ "$(eqv tpv-bar-x)" = 1.3.0 ] && [ "$(eqv tpv-bar-y)" = 1.3.0 ] && grep -q "Actualizados (2)" <<<"$OUT" && grep -q "No se ha podido contactar (1)" <<<"$OUT" && grep -q "solo esos: tpv-desplegar \"Apagado\" 1.3.0 --ahora" <<<"$OUT"'
taller; echo 'export FAKE_UNHEALTHY="app@1.3.0"' > /tmp/eq/tpv-bar-x/env
desplegar "Bar X" "Bar Y" 1.3.0 --ahora
check "si la versión no se puede instalar en uno, no sigue con los demás" '[ "$CODE" != 0 ] && [ "$(eqv tpv-bar-y)" = 1.2.0 ] && grep -q "Paro aquí" <<<"$OUT" && grep -A1 "Sin intentar (1)" <<<"$OUT" | grep -q "Bar Y"'
taller; echo 'export FAKE_CHECK_FAIL="La caja está abierta: haz el cierre Z."' > /tmp/eq/tpv-bar-x/env
desplegar "Bar X" "Bar Y" 1.3.0 --ahora
check "con la caja abierta en uno, sí sigue con los demás" '[ "$CODE" != 0 ] && [ "$(eqv tpv-bar-x)" = 1.2.0 ] && [ "$(eqv tpv-bar-y)" = 1.3.0 ] && grep -A1 "Han fallado (1)" <<<"$OUT" | grep -q "Bar X: no se cumplen las condiciones"'
desplegar "Bar X" "Bar Q" 1.3.0 --ahora
check "varios con un nombre mal escrito: no toca ninguno" '[ "$CODE" != 0 ] && grep -q "«Bar Q» no está en" <<<"$OUT" && [ "$(eqv tpv-bar-x)" = 1.2.0 ] && ! grep -q "== Bar X" <<<"$OUT"'
desplegar "Bar Z" 1.3.0
check "equipo que no está en la lista" '[ "$CODE" != 0 ] && grep -q "no está en" <<<"$OUT"'

taller
desplegar "Bar X" 1.3.0
check "al cerrar, en un equipo sin el aviso del cierre Z: pide --ahora esta primera vez" '[ "$CODE" != 0 ] && grep -q "con --ahora" <<<"$OUT" && [ ! -f /tmp/eq/tpv-bar-x/opt/tpv/estado/pendiente.json ]'
echo 'export FAKE_HAS_VIGILAR=1' > /tmp/eq/tpv-bar-x/env
mkdir -p /tmp/eq/tpv-bar-x/raiz/usr/local/sbin; cp "$SRC/scripts/host/tpv-vigilante" /tmp/eq/tpv-bar-x/raiz/usr/local/sbin/; chmod +x /tmp/eq/tpv-bar-x/raiz/usr/local/sbin/tpv-vigilante
desplegar "Bar X" 1.3.0
P=/tmp/eq/tpv-bar-x/opt/tpv/estado/pendiente.json
check "al cerrar (por defecto): la deja pendiente y vuelve enseguida, sin actualizar" '[ "$CODE" = 0 ] && [ "$(jget $P version)" = 1.3.0 ] && [ "$(jget $P estado)" = pendiente ] && grep -q "/opt/tpv/releases/1.3.0" $P && [ "$(eqv tpv-bar-x)" = 1.2.0 ] && grep -q "tras el próximo cierre Z" <<<"$OUT"'
check "la pendiente lleva la suma de la imagen" '[ "$(jget $P sha256)" = "$(sha256sum /tmp/taller/releases/1.3.0/tpv-hosteleria-1.3.0.tar.zst | cut -d" " -f1)" ]'

echo "▸ tpv-estado"
echo '{"version":"1.2.0","caja_abierta":true,"pedidos_con_lineas":2,"pedidos_vacios":1,"ultima_copia":"'"$(date -Iseconds -d '-1 hour')"'","disco_libre_pct":9,"aviso_copias":"La carpeta remota (copias:bar) es del equipo tpv-otroequipo01: no se sube ni se borra nada."}' > /tmp/eq/tpv-bar-x/fake/estado.json
equipo tpv-bar-y ghcr.io/icorebyte/tpv-hosteleria
printf '{"version":"1.3.0","release":"/opt/tpv/releases/1.3.0","sha256":"x","depositada":"%s","desde":"%s","intentos":1,"estado":"fallida","motivo":"el health check no pasa"}\n' "$(date -Iseconds)" "$(date -Iseconds)" > /tmp/eq/tpv-bar-y/opt/tpv/estado/pendiente.json
OUT="$(bash "$ESTADO" 2>&1)"; CODE=$?
check "tabla con versión, caja, pedidos y pendiente" '[ "$CODE" = 0 ] && grep -q "Bar X" <<<"$OUT" && grep -q "abierta" <<<"$OUT" && grep -q "2 (+1 vacíos)" <<<"$OUT" && grep -q "Pendiente: 1.3.0 desde" <<<"$OUT"'
check "fallida en rojo, con el motivo" 'grep -q "1.3.0 FALLIDA: el health check no pasa" <<<"$OUT"'
check "disco con menos del 15 % libre, en rojo" 'grep -qE "$(printf "\033")\[31m9 %" <<<"$OUT"'
check "avisos de copias de cada equipo (carpeta de otro equipo)" 'grep -q "Copias · Bar X: La carpeta remota (copias:bar) es del equipo tpv-otroequipo01" <<<"$OUT"'
check "equipo apagado: sin conexión" 'grep -q "sin conexión" <<<"$OUT"'
check "equipos aún en GHCR: no revocar el token todavía" 'grep -q "Quedan 1 equipo(s) con origen GHCR" <<<"$OUT"'
sal() { printf '{"estado":"%s","intentos":2,"desde":"%s","hasta":0,"recuperada":"%s","motivo":"%s","comprobado":"%s","arranque":"a"}\n' "$1" "$(date -Iseconds -d '-1 hour')" "$2" "$3" "$(date -Iseconds -d "${4:-now}")" > /tmp/eq/tpv-bar-x/opt/tpv/estado/salud.json; OUT="$(bash "$ESTADO" "Bar X" 2>&1)"; }
check "equipo sin vigilante (versión antigua): columna Salud con «—»" 'grep -qE "^Equipo +En línea +Salud +Versión" <<<"$OUT" && grep -qE "Bar X .*sí.{0,12} +— " <<<"$OUT"'
sal ok "" ""; check "salud ok" 'grep -qE "Bar X .*\[32mok" <<<"$OUT"'
sal ok "$(date -Iseconds -d '-3 hours')" ""; check "…y si el vigilante la ha levantado hace poco, lo dice" 'grep -q "(levantada " <<<"$OUT"'
sal sin_respuesta "" "parados: app"; check "no responde: en rojo y con el motivo" 'grep -qE "\[31mNO RESPONDE desde" <<<"$OUT" && grep -q "Salud · Bar X: parados: app" <<<"$OUT"'
sal levantando "" "parados: app"; check "levantándola: en rojo con los intentos" 'grep -qE "\[31mlevantando 2/3" <<<"$OUT"'
sal ok "" "" "-2 hours"; check "vigilante parado: en rojo" 'grep -qE "\[31mvigilante parado desde" <<<"$OUT"'
# VERI*FACTU: la app lo dice desde la 1.1.5; antes se lee de su base de datos.
vf() { echo "{\"version\":\"1.1.5\",\"verifactu\":$1}" > /tmp/eq/tpv-bar-x/fake/estado.json; OUT="$(bash "$ESTADO" "Bar X" 2>&1)"; }
vf '{"estado":"no_activo","fecha":null,"sociedades":true,"entorno":"produccion","certificado_hasta":null}'
check "VERI*FACTU no activo, con Sociedades y sin avisos" 'grep -q "Disco libre.*VERI\*FACTU" <<<"$OUT" && grep -q "no activo · Sociedades: sí" <<<"$OUT" && ! grep -q "VERI\*FACTU · Bar X" <<<"$OUT"'
vf '{"estado":"programado","fecha":"2028-05-02","sociedades":null,"entorno":"produccion","certificado_hasta":null}'
check "VERI*FACTU programado: fecha y sin certificado en rojo" 'grep -qE "programado 02/05/2028 · .\[31msin certificado" <<<"$OUT"'
vf '{"estado":"activo","fecha":"2026-05-02","sociedades":false,"entorno":"pruebas","certificado_hasta":"2020-01-01"}'
check "VERI*FACTU activo en pruebas con el certificado caducado" 'grep -qE "activo desde 02/05/2026 \(PRUEBAS\) · .\[31mcertificado caducado" <<<"$OUT"'
viejo() { echo '{"version":"1.1.4"}' > /tmp/eq/tpv-bar-x/fake/estado.json; echo "$1" > /tmp/eq/tpv-bar-x/fake/verifactu-bd.json; OUT="$(bash "$ESTADO" "Bar X" 2>&1)"; }
viejo '{"estado":"programado","fecha":"2027-01-01","sociedades":true,"entorno":"produccion","certificado_hasta":null,"antigua":true}'
check "versión anterior a la 1.1.5: lo lee de la base de datos y avisa de que hay que actualizar" 'grep -q "programado 01/01/2027" <<<"$OUT" && grep -q "Sociedades: sí" <<<"$OUT" && grep -q "VERI\*FACTU · Bar X: .*Actualízalo a la 1.1.5" <<<"$OUT"'
viejo '{"estado":"activo","fecha":"2026-11-01","sociedades":true,"entorno":"pruebas","certificado_hasta":"2099-01-01","antigua":true}'
check "versión anterior, activo contra pruebas: avisa de que se desactivará" 'grep -q "entorno de PRUEBAS" <<<"$OUT"'
viejo '{"estado":"demo","fecha":null,"sociedades":null,"entorno":"pruebas","certificado_hasta":null,"antigua":true}'
check "versión anterior en demo: sin avisos" '! grep -q "VERI\*FACTU · Bar X" <<<"$OUT"'
sed -i -E "s/\"depositada\":\"[^\"]*\"/\"depositada\":\"$(date -Iseconds -d '-8 days')\"/; s/fallida/pendiente/" /tmp/eq/tpv-bar-y/opt/tpv/estado/pendiente.json
OUT="$(bash "$ESTADO" "Bar Y" 2>&1)"
check "pendiente de hace más de 7 días: en rojo" 'grep -qE "$(printf "\033")\[31mPendiente: 1.3.0" <<<"$OUT"'

taller
echo 'export FAKE_HAS_VIGILAR=1' > /tmp/eq/tpv-bar-x/env
mkdir -p /tmp/eq/tpv-bar-x/raiz/usr/local/sbin; cp "$SRC/scripts/host/tpv-vigilante" /tmp/eq/tpv-bar-x/raiz/usr/local/sbin/; chmod +x /tmp/eq/tpv-bar-x/raiz/usr/local/sbin/tpv-vigilante
desplegar "Bar X" 1.3.0
desplegar --cancelar "Bar X"
check "--cancelar: quita la pendiente" '[ "$CODE" = 0 ] && [ ! -f /tmp/eq/tpv-bar-x/opt/tpv/estado/pendiente.json ]'

echo "▸ Taller desplegándose a sí mismo y equipos sin dar de alta"
taller
printf 'Taller         tpv-taller\nBar Z          tpv-bar-z\n' >> /tmp/taller/equipos.txt
rm -r "$DEC"   # al propio taller, sin declaración firmada
setup; rm -rf "$TPV_DIR/releases/1.3.0" "$TPV_DIR/estado/pendiente.json"   # el taller: /opt/tpv de este contenedor
desplegar Taller 1.3.0 --ahora
check "el taller a sí mismo: en local, sin ssh, y actualizado" '[ "$CODE" = 0 ] && grep -q "en local, sin ssh" <<<"$OUT" && [ "$(envv TPV_VERSION)" = 1.3.0 ] && ! grep -q "host key" <<<"$OUT"'
equipo tpv-bar-z; printf '100.64.0.7  tpv-bar-z  tagged-devices linux  -\n' >> /tmp/ts-status
desplegar "Bar Z" 1.3.0 --ahora
check "equipo sin huella: «Equipo sin dar de alta: usa tpv-equipo-alta» y no envía nada" '[ "$CODE" != 0 ] && grep -q "Equipo sin dar de alta: usa tpv-equipo-alta" <<<"$OUT" && ! grep -q enviando <<<"$OUT" && [ "$(eqv tpv-bar-z)" = 1.2.0 ]'
OUT="$(bash "$ESTADO" "Bar Z" 2>&1)"
check "tpv-estado: «sin dar de alta» y cómo hacerlo" 'grep -q "sin dar de alta" <<<"$OUT" && grep -q "Equipo sin dar de alta: usa tpv-equipo-alta" <<<"$OUT"'

echo "▸ Todos los equipos y grupos (--todos, --grupo, --excepto)"
todos() { # el taller, dos clientes (Bar Y, beta), uno apagado, uno sin dar de alta y dos de pruebas (por etiqueta y por su .env)
    taller
    printf '# nombre  host  [grupos]\nTaller  tpv-taller\nBar X   tpv-bar-x\nBar [Y]   tpv-bar-y   [Beta, costa]\nApagado  tpv-off  [costa]\nBar Z  tpv-bar-z\nBanco 1  tpv-banco-1  [pruebas]\nBanco 2  tpv-banco-2  [beta]\n' > /tmp/taller/equipos.txt
    printf '100.64.0.7  tpv-bar-z  tagged-devices linux  -\n100.64.0.8  tpv-banco-1  tagged-devices linux  -\n100.64.0.9  tpv-banco-2  tagged-devices linux  -\n' >> /tmp/ts-status
    printf 'tpv-banco-1 ssh-ed25519 A\ntpv-banco-2 ssh-ed25519 A\n' >> /tmp/taller/known_hosts
    equipo tpv-bar-z; equipo tpv-banco-1; equipo tpv-banco-2; echo TPV_INSTALL_MODE=pruebas >> /tmp/eq/tpv-banco-2/opt/tpv/.env
    local h; for h in tpv-bar-x tpv-bar-y tpv-banco-1 tpv-banco-2; do
        echo 'export FAKE_HAS_VIGILAR=1' > /tmp/eq/$h/env; mkdir -p /tmp/eq/$h/raiz/usr/local/sbin
        cp "$SRC/scripts/host/tpv-vigilante" /tmp/eq/$h/raiz/usr/local/sbin/; chmod +x /tmp/eq/$h/raiz/usr/local/sbin/tpv-vigilante
    done
}
responde() { local r="$1"; shift; OUT="$(printf '%s\n' "$r" | bash "$DESPLEGAR" "$@" 2>&1)"; CODE=$?; }
pend() { (cd /tmp/eq; ls -d */opt/tpv/estado/pendiente.json 2>/dev/null | cut -d/ -f1 | paste -sd ' ' -); }
intacto() { [ "$CODE" != 0 ] && [ -z "$(pend)" ] && ! ls -d /tmp/eq/*/opt/tpv/releases/1.3.0 >/dev/null 2>&1; }

todos; responde no --todos 1.3.0
check "--todos: enseña la lista, sin el taller ni las de pruebas, y sin SI no hace nada" 'intacto && grep -q "1. Bar X (tpv-bar-x) · en línea" <<<"$OUT" && grep -q "2. Bar \[Y\] (tpv-bar-y) · en línea" <<<"$OUT" && grep -q "3. Apagado (tpv-off) · apagado" <<<"$OUT" && grep -q "4. Bar Z (tpv-bar-z) · sin dar de alta" <<<"$OUT" && grep -q "Fuera: Taller (el taller), Banco 1 (pruebas), Banco 2 (pruebas)" <<<"$OUT" && grep -q Cancelado <<<"$OUT"'
responde si --todos 1.3.0
check "…«si» en minúsculas no vale" intacto
desplegar --todos 1.3.0 </dev/null
check "…ni sin terminal" 'intacto && grep -q Cancelado <<<"$OUT"'
responde SI --todos 1.3.0
check "con SI: pendiente en los clientes; apagados y sin alta se saltan" '[ "$CODE" = 1 ] && [ "$(pend)" = "tpv-bar-x tpv-bar-y" ]'
check "resumen: pendientes, sin contactar y cómo repetirlo solo con esos" 'grep -A2 "Pendiente: se instala tras el próximo cierre Z (2)" <<<"$OUT" | grep -q "Bar \[Y\]" && grep -A2 "No se ha podido contactar (2)" <<<"$OUT" | grep -q "Apagado: apagado" && grep -q "Bar Z: sin dar de alta: tpv-equipo-alta" <<<"$OUT" && grep -q "solo esos: tpv-desplegar \"Apagado\" \"Bar Z\" 1.3.0$" <<<"$OUT"'
responde SI --cancelar --todos
check "--cancelar --todos: quita la pendiente" '[ -z "$(pend)" ] && grep -q "Sin actualización pendiente (2)" <<<"$OUT"'
todos; responde SI --todos --excepto "bar x" --excepto tpv-off --excepto "Bar Z" 1.3.0
check "--excepto: por nombre o host y repetido; todo bien, sale con 0" '[ "$CODE" = 0 ] && [ "$(pend)" = tpv-bar-y ] && grep -q "Bar X (--excepto)" <<<"$OUT"'
todos; responde SI --todos --excepto "Bar Pepe" 1.3.0
check "--excepto con un nombre que no existe: no empieza" 'intacto && grep -q "«Bar Pepe» no está en" <<<"$OUT"'
responde SI --todos --excepto "Bar X" "Bar Z" 1.3.0
check "--todos con un nombre suelto: no empieza" 'intacto && grep -q "sobra: «Bar Z»" <<<"$OUT"'
responde SI --todos --grupo beta 1.3.0
check "--todos y --grupo a la vez: no" intacto
responde SI "Bar X" --excepto "Bar Z" 1.3.0
check "--excepto sin --todos ni --grupo: no" intacto
responde SI --todos --excepto --ahora 1.3.0
check "--excepto sin nombre: no" 'intacto && grep -q "Falta el nombre detrás de --excepto" <<<"$OUT"'
responde SI --grupo betta 1.3.0
check "grupo que no existe: lo dice, con los que hay" 'intacto && grep -q "«betta»" <<<"$OUT" && grep -q "Grupos: beta costa pruebas" <<<"$OUT"'
responde SI --grupo beta 1.3.0
check "--grupo: solo los suyos (con las de pruebas que lo lleven)" '[ "$CODE" = 0 ] && [ "$(pend)" = "tpv-banco-2 tpv-bar-y" ]'
todos; responde SI --grupo beta --grupo costa --excepto "Banco 2" 1.3.0 --ahora
check "varios grupos, sin repetir equipos, con --excepto y --ahora" '[ "$CODE" = 1 ] && [ "$(eqv tpv-bar-y)" = 1.3.0 ] && [ "$(eqv tpv-banco-2)" = 1.2.0 ] && grep -q "Actualizados (1)" <<<"$OUT" && grep -q "AHORA" <<<"$OUT"'
todos; rm -r "$DEC"; responde SI --todos 1.3.0
check "--todos sin declaración firmada: se para antes de preguntar" 'intacto && grep -q "Falta la declaración responsable firmada" <<<"$OUT" && ! grep -q "Escribe SI" <<<"$OUT"'
todos; desplegar "Bar [Y]" 1.3.0
check "por su nombre, un equipo con grupos funciona igual y sin preguntar" '[ "$CODE" = 0 ] && [ "$(pend)" = tpv-bar-y ]'
todos; mv /tmp/eq/tpv-bar-x /tmp/eq-x; responde SI --todos 1.3.0; rm -rf /tmp/eq-x
check "en línea pero sin responder por SSH: sin contactar, y sigue" '[ "$(pend)" = tpv-bar-y ] && grep -q "Bar X: no responde por SSH" <<<"$OUT"'
OUT="$(bash "$ESTADO" --grupo BETA 2>&1)"; CODE=$?
check "tpv-estado --grupo: solo los suyos" '[ "$CODE" = 0 ] && grep -q "^Bar \[Y\]" <<<"$OUT" && grep -q "^Banco 2" <<<"$OUT" && ! grep -q "^Bar X\|^Apagado\|^Banco 1" <<<"$OUT" && grep -q "no se ha visto a todos" <<<"$OUT"'
OUT="$(bash "$ESTADO" --grupo betta 2>&1)"; CODE=$?
check "…y un grupo que no existe" '[ "$CODE" != 0 ] && grep -q "Grupos: beta costa pruebas" <<<"$OUT"'
# Desde el Mac: los mismos argumentos, tal cual, en el taller.
mkdir -p /tmp/mac; printf '#!/bin/sh\necho "$*"\n' > /tmp/mac/tailscale; chmod +x /tmp/mac/tailscale
OUT="$(PATH="/tmp/mac:$PATH" bash "$SRC/scripts/taller/tpv" desplegar --todos --excepto "Bar Pepe" 1.3.0)"
check "atajo del Mac: pasa las opciones y los nombres con espacios" '[ "$OUT" = "ssh -t root@taller tpv-desplegar --todos --excepto Bar\ Pepe 1.3.0" ]'

echo "▸ Excepción sin declaración firmada (plan B)"
EXJ=$EX/estado/declaraciones/1.3.0.excepcion.json
MOTIVO="Parche urgente: cobro con tarjeta roto"
taller; rm -r "$DEC"; desplegar "Bar X" 1.3.0 --ahora --excepcion-sin-declaracion "corto"
check "motivo de menos de 15 caracteres: no" '[ "$CODE" = 2 ] && grep -q "motivo de la excepción es obligatorio" <<<"$OUT" && [ "$(eqv tpv-bar-x)" = 1.2.0 ]'
desplegar "Bar X" 1.3.0 --excepcion-sin-declaracion
check "sin motivo: no" '[ "$CODE" = 2 ] && grep -q "Falta el motivo" <<<"$OUT"'
responde SI "Bar X" 1.3.0 --ahora --excepcion-sin-declaracion "$MOTIVO"
check "con SI no basta: hay que escribir SIN DECLARACION" '[ "$CODE" != 0 ] && grep -q Cancelado <<<"$OUT" && [ "$(eqv tpv-bar-x)" = 1.2.0 ] && [ ! -e $EXJ ] && [ ! -e /tmp/taller/excepciones-declaracion.log ]'
responde "SIN DECLARACION" "Bar X" 1.3.0 --ahora --excepcion-sin-declaracion "$MOTIVO"
check "confirmada: se despliega y lo dice en el resumen" '[ "$CODE" = 0 ] && [ "$(eqv tpv-bar-x)" = 1.3.0 ] && grep -q "Con la EXCEPCIÓN sin declaración firmada (1): Bar X" <<<"$OUT"'
check "registro en el equipo: versión, fecha, motivo y qué falta" '[ "$(jq -r .motivo $EXJ)" = "$MOTIVO" ] && [ "$(jq -r .version $EXJ)" = 1.3.0 ] && jq -e ".fecha and .falta" $EXJ >/dev/null && grep -q "EXCEPCIÓN: 1.3.0 sin declaración" $EX/estado/actualizaciones.log'
check "registro en el taller" '[ "$(jq -r "select(.evento == \"excepcion\") | .equipo + \" \" + .version" /tmp/taller/excepciones-declaracion.log)" = "Bar X 1.3.0" ]'
OUT="$(bash "$ESTADO" "Bar X" 2>&1)"
check "tpv-estado la enseña en rojo, con el motivo" 'grep -q "Declaración · Bar X: la 1.3.0 se llevó SIN declaración responsable firmada" <<<"$OUT" && grep -q "motivo: $MOTIVO" <<<"$OUT"'
firmada; desplegar "Bar X" 1.3.0
check "al llevarle la firmada termina la excepción y tpv-estado deja de avisar" '[ "$CODE" = 0 ] && [ ! -e $EXJ ] && [ -f $EX/estado/declaraciones/1.3.0.pdf ] && grep -q "firmada entregada" /tmp/taller/excepciones-declaracion.log && ! bash "$ESTADO" "Bar X" 2>&1 | grep -q "Declaración · Bar X"'
desplegar "Bar Y" 1.3.0 --ahora --excepcion-sin-declaracion "$MOTIVO" </dev/null
check "con la declaración ya firmada no se usa (ni se pregunta)" '[ "$CODE" = 0 ] && grep -q "no hace falta la excepción" <<<"$OUT" && [ ! -e /tmp/eq/tpv-bar-y/opt/tpv/estado/declaraciones/1.3.0.excepcion.json ]'
todos; rm -r "$DEC"; responde "SIN DECLARACION" --todos --excepto "Bar Z" --excepto Apagado 1.3.0 --excepcion-sin-declaracion "$MOTIVO"
check "con --todos: una sola confirmación, y a las de pruebas ni se les aplica" '[ "$CODE" = 0 ] && [ "$(pend)" = "tpv-bar-x tpv-bar-y" ] && [ -e /tmp/eq/tpv-bar-y/opt/tpv/estado/declaraciones/1.3.0.excepcion.json ] && grep -qF "Equipos: Bar X, Bar [Y]" <<<"$OUT" && ! grep -q Cancelado <<<"$OUT"'
desplegar --cancelar "Bar X" --excepcion-sin-declaracion "$MOTIVO"
check "no va con --cancelar" '[ "$CODE" = 2 ]'

echo "▸ tpv-equipo-alta"
ALTA="$SRC/scripts/taller/tpv-equipo-alta"
taller; equipo tpv-nuevo; printf '100.64.0.9  tpv-nuevo  tagged-devices linux  -\n' >> /tmp/ts-status
OUT="$(echo no | bash "$ALTA" "Bar Nuevo" tpv-nuevo 2>&1)"; CODE=$?
check "enseña la huella y, si no se confirma, no guarda nada" '[ "$CODE" != 0 ] && grep -q "SHA256:huella-AAAAC3clavetpv-nuevo" <<<"$OUT" && grep -q "coincide con la que anuncia Tailscale" <<<"$OUT" && ! grep -q tpv-nuevo /tmp/taller/known_hosts && ! grep -q tpv-nuevo /tmp/taller/equipos.txt'
OUT="$(echo SI | bash "$ALTA" "Bar Nuevo" tpv-nuevo 2>&1)"; CODE=$?
check "confirmada: huella guardada, línea en equipos.txt y conexión comprobada" '[ "$CODE" = 0 ] && grep -q "^tpv-nuevo ssh-ed25519" /tmp/taller/known_hosts && grep -qE "^Bar Nuevo +tpv-nuevo$" /tmp/taller/equipos.txt && grep -q "conexión correcta, TPV 1.2.0" <<<"$OUT"'
desplegar "Bar Nuevo" 1.3.0 --ahora
check "y ya se puede desplegar" '[ "$CODE" = 0 ] && [ "$(eqv tpv-nuevo)" = 1.3.0 ]'
equipo tpv-otro; printf '100.64.0.8  tpv-otro  tagged-devices linux  -\n' >> /tmp/ts-status
OUT="$(echo SI | FAKE_TS_BADKEY=1 bash "$ALTA" "Bar Otro" tpv-otro 2>&1)"; CODE=$?
check "huella que no coincide con la de Tailscale: no se da de alta" '[ "$CODE" != 0 ] && grep -q "NO coincide" <<<"$OUT" && ! grep -q tpv-otro /tmp/taller/known_hosts'
OUT="$(bash "$ALTA" "Taller" tpv-taller </dev/null 2>&1)"; CODE=$?
check "el propio taller: a la lista, sin huella" '[ "$CODE" = 0 ] && grep -q "este mismo equipo" <<<"$OUT" && grep -qE "^Taller +tpv-taller$" /tmp/taller/equipos.txt'
OUT="$(echo SI | bash "$ALTA" "Bar X" tpv-otro 2>&1)"; CODE=$?
check "nombre ya usado con otro host: no lo pisa" '[ "$CODE" != 0 ] && grep -q "Ya hay un equipo «Bar X»" <<<"$OUT"'

echo "▸ tpv-publicar con una versión con puntos (1.1.0)"
mkdir -p /fakepub; cp "$SRC/tests/updater/fake-publicar-docker" /fakepub/docker; cp "$SRC/tests/updater/fake-git" /fakepub/git
printf '#!/bin/sh\n# zstd -q -T0 -10 -o FICHERO (stdin)\nfor a; do [ "$p" = -o ] && out="$a"; p="$a"; done\ncat > "$out"\n' > /fakepub/zstd
chmod +x /fakepub/*
publicar() { # publicar <args…>: en un taller de prueba vacío
    rm -rf /tmp/pub /tmp/fakepub; mkdir -p /tmp/pub/repo/.git /tmp/pub/releases
    OUT="$(PATH="/fakepub:$PATH" FAKE=/tmp/fakepub TALLER_DIR=/tmp/pub FAKE_TAGS="v1.1.0" bash "$SRC/scripts/taller/tpv-publicar" "$@" 2>&1)"; CODE=$?
}
publicar v1.1.0 --sin-instalar
check "proyecto de compose válido, sin puntos (tpv-tests-1-1-0)" '[ "$(sort -u /tmp/fakepub/proyectos)" = tpv-tests-1-1-0 ] && ! grep -q "invalid project name" <<<"$OUT"'
check "publica la release 1.1.0 con su imagen, su tpv-update, el instalador y las sumas" '[ "$CODE" = 0 ] && (cd /tmp/pub/releases/1.1.0 && sha256sum -c --quiet SHA256SUMS) && [ -x /tmp/pub/releases/1.1.0/tpv-update ] && [ -f /tmp/pub/releases/1.1.0/tpv-instalador-1.1.0.tar.gz ]'
check "la imagen lleva la versión 1.1.0, el commit de la etiqueta y su fecha" 'grep -q "APP_VERSION=1.1.0" /tmp/fakepub/llamadas && grep -q "APP_COMMIT=abc1234" /tmp/fakepub/llamadas && grep -q "APP_DATE=2026-12-01" /tmp/fakepub/llamadas'
check "sin la copia de trabajo de la etiqueta al acabar" '[ ! -d /tmp/pub/build/1.1.0 ]'
FAKE_TESTS_RC=1 publicar v1.1.0
check "si las pruebas fallan, no publica" '[ "$CODE" != 0 ] && grep -q "Las pruebas fallan" <<<"$OUT" && [ ! -d /tmp/pub/releases/1.1.0 ]'
publicar v1.2.0
check "etiqueta que no existe: para y dice cómo crearla" '[ "$CODE" != 0 ] && grep -q "La etiqueta v1.2.0 no existe" <<<"$OUT"'
FAKE_CHANGELOG='{"versions":[{"version":"1.0.0","date":"2026-11-01","channel":"estable","changes":[{"type":"nuevo","text":"x"}]}]}' publicar v1.1.0 --sin-instalar
check "sin las novedades de la versión en el registro de cambios: no publica" '[ "$CODE" != 0 ] && grep -q "no tiene sus novedades" <<<"$OUT" && [ ! -d /tmp/pub/releases/1.1.0 ] && [ ! -s /tmp/fakepub/proyectos ]'
FAKE_CHANGELOG='{"versions":[{"version":"1.1.0","date":"2026-12-01","channel":"estable","changes":[]}]}' publicar v1.1.0 --sin-instalar
check "con la entrada vacía: tampoco" '[ "$CODE" != 0 ] && grep -q "no tiene sus novedades" <<<"$OUT"'
FAKE_CHANGELOG='{"versions":[{"version":"1.1.0","date":"2026-12-01","channel":"estable","changes":[{"type":"corregido","text":"x"},{"type":"nuevo","text":"y"}]}]}' publicar v1.1.0 --sin-instalar
check "con sus novedades: publica y dice cuántas" '[ "$CODE" = 0 ] && grep -q "novedades de la 1.1.0: 2 cambios" <<<"$OUT" && [ -f /tmp/pub/releases/1.1.0/SHA256SUMS ]'

echo "▸ tpv-red: IP local real (no Docker, no Tailscale, la de la ruta por defecto)"
RED="$SRC/scripts/host/tpv-red"
cp "$SRC/tests/updater/fake-ip" /fakebin/ip; chmod +x /fakebin/ip
ADDRS_TALLER='1: lo    inet 127.0.0.1/8 scope host lo\n2: enp1s0    inet 192.168.1.36/24 brd 192.168.1.255 scope global dynamic enp1s0\n3: tailscale0    inet 100.65.142.57/32 scope global tailscale0\n4: docker0    inet 172.17.0.1/16 brd 172.17.255.255 scope global docker0\n5: br-1a2b3c    inet 172.18.0.1/16 brd 172.18.255.255 scope global br-1a2b3c\n'
redip() { OUT="$(FAKE_IP_ROUTES="$1" FAKE_IP_ADDRS="$2" IP_BIN=/fakebin/ip bash "$RED" --ver 2>&1)"; }
redip 'default via 192.168.1.1 dev enp1s0 proto dhcp src 192.168.1.36 metric 100\n' "$ADDRS_TALLER"
check "el taller: 192.168.1.36 (ni Docker 172.17/172.18 ni Tailscale 100.x)" '[ "$OUT" = "192.168.1.36 (enp1s0)" ]'
redip 'default via 192.168.1.1 dev wlp2s0 proto dhcp metric 600\ndefault via 192.168.1.1 dev enp1s0 proto dhcp metric 100\n' '2: enp1s0    inet 192.168.1.36/24 scope global enp1s0\n3: wlp2s0    inet 192.168.1.50/24 scope global dynamic wlp2s0\n'
check "cable y WiFi: la de la ruta por defecto (menor métrica: el cable)" '[ "$OUT" = "192.168.1.36 (enp1s0)" ]'
redip 'default via 10.0.0.1 dev wlp2s0 proto dhcp metric 600\n' '2: enp1s0    inet 192.168.1.36/24 scope global enp1s0\n3: wlp2s0    inet 10.0.0.23/24 scope global dynamic wlp2s0\n'
check "solo WiFi con ruta por defecto: la de la WiFi" '[ "$OUT" = "10.0.0.23 (wlp2s0)" ]'
redip '' '2: enp1s0    inet 192.168.1.36/24 scope global enp1s0\n4: docker0    inet 172.17.0.1/16 scope global docker0\n'
check "sin ruta por defecto (red sin internet): la de la red local" '[ "$OUT" = "192.168.1.36 (enp1s0)" ]'
redip 'default dev tailscale0 scope link\n' '3: tailscale0    inet 100.65.142.57/32 scope global tailscale0\n4: docker0    inet 172.17.0.1/16 scope global docker0\n'
check "solo Tailscale y Docker: ninguna" '[ "$OUT" = "Sin IP de red local." ]'
redip 'default via 172.16.5.1 dev eno1 metric 100\n' '2: eno1    inet 172.16.5.20/24 scope global eno1\n4: docker0    inet 172.17.0.1/16 scope global docker0\n'
check "una red local 172.16.x de verdad sí vale (se descarta Docker por la interfaz)" '[ "$OUT" = "172.16.5.20 (eno1)" ]'
# Guardar y detectar el cambio.
rm -rf /tmp/red; mkdir -p /tmp/red/estado
FAKE_IP_ROUTES='default via 192.168.1.1 dev enp1s0 metric 100\n' FAKE_IP_ADDRS='2: enp1s0    inet 192.168.1.60/24 scope global enp1s0\n' IP_BIN=/fakebin/ip TPV_DIR=/tmp/red bash "$RED"
check "guarda la IP en estado/red.json" 'grep -q "\"ip\":\"192.168.1.60\"" /tmp/red/estado/red.json && grep -q "\"anterior\":\"\"" /tmp/red/estado/red.json'
FAKE_IP_ROUTES='default via 192.168.1.1 dev enp1s0 metric 100\n' FAKE_IP_ADDRS="$ADDRS_TALLER" IP_BIN=/fakebin/ip TPV_DIR=/tmp/red bash "$RED"
check "el router la cambia: la nueva, y la anterior y cuándo (para el aviso de /admin)" 'grep -q "\"ip\":\"192.168.1.36\"" /tmp/red/estado/red.json && grep -q "\"anterior\":\"192.168.1.60\"" /tmp/red/estado/red.json && grep -qE "\"cambiada\":\"[0-9]{4}-" /tmp/red/estado/red.json'
FAKE_IP_ROUTES='' FAKE_IP_ADDRS='3: tailscale0    inet 100.65.142.57/32 scope global tailscale0\n' IP_BIN=/fakebin/ip TPV_DIR=/tmp/red bash "$RED"
check "cable desconectado un momento: se queda la última conocida" 'grep -q "\"ip\":\"192.168.1.36\"" /tmp/red/estado/red.json'

echo "▸ tpv-energia: apagar o reiniciar desde la caja"
ENERGIA="$SRC/scripts/host/tpv-energia"
# systemctl, Chromium (pkill/pgrep) y curl simulados. poweroff/reboot: el equipo se apaga y Docker
# para los contenedores SIN marcarlos como parados a mano (lo hace el demonio, no nosotros).
cat > /fakebin/systemctl <<'SH'
#!/bin/bash
echo "$*" >> /tmp/systemctl-llamadas; echo "systemctl $*" >> "$FAKE/llamadas"
[ -z "${FAKE_SYSTEMCTL_FAIL:-}" ] || exit 1
case "$1" in poweroff|reboot) rm -f "$FAKE"/run/* ;; esac
SH
printf '#!/bin/sh\necho "pkill $*" >> "$FAKE/llamadas"; rm -f "$FAKE/chromium"\n' > /fakebin/pkill
printf '#!/bin/sh\n[ -f "$FAKE/chromium" ]\n' > /fakebin/pgrep
printf '#!/bin/sh\n[ -f "$FAKE/run/puerta" ] && [ -f "$FAKE/run/app" ] && [ -f "$FAKE/run/pgsql" ] && [ ! -f "$FAKE/colgada" ]\n' > /fakebin/curl
chmod +x /fakebin/*
export TPV_APAGANDO=/tmp/tpv-apagando
energia() { # energia <json de la orden>
    rm -f /tmp/systemctl-llamadas "$TPV_APAGANDO"; touch "$FAKE/chromium"
    mkdir -p "$TPV_DIR/host/actualizacion"; [ -n "$1" ] && printf '%s' "$1" > "$TPV_DIR/host/actualizacion/energia.json"
    OUT="$(SYSTEMCTL=/fakebin/systemctl TPV_ENERGIA_POLL=1 TPV_ENERGIA_SALUD=3 TPV_ENERGIA_ESPERA="${ESPERA:-5}" bash "$ENERGIA" 2>&1)"; CODE=$?
}
setup; : > "$FAKE/llamadas"
FAKE_COLA="2 1 0" energia '{"accion":"apagar","por":"Marta","at":"x"}'
check "apagar: espera a la cola y apaga" 'grep -qx poweroff /tmp/systemctl-llamadas && [ "$(grep -c tpv:cola-pendiente "$FAKE/llamadas")" = 3 ]'
check "NUNCA para los contenedores a mano (no volverían al encender)" '! grep -qE "compose (stop|down|kill)" "$FAKE/llamadas"'
check "…en orden: la cola, cerrar Chromium (cierre limpio, TERM) y apagar" 'awk "/cola-pendiente/{c=NR} /pkill -TERM/{k=NR} /systemctl poweroff/{s=NR} END{exit !(c && k && s && c<k && k<s)}" "$FAKE/llamadas"'
check "…y el kiosko no lo relanza mientras se apaga" '[ -e "$TPV_APAGANDO" ]'
check "la orden se recoge (se borra) y se registra quién" '[ ! -e "$TPV_DIR/host/actualizacion/energia.json" ] && grep -q "apagar pedido por Marta" "$TPV_DIR/estado/actualizaciones.log"'
setup; rm -f "$FAKE/cola-i"
FAKE_COLA="3" ESPERA=2 energia '{"accion":"apagar","por":"Marta"}'
check "cola que no se vacía: no espera para siempre (y lo registra)" 'grep -qx poweroff /tmp/systemctl-llamadas && grep -q "quedan trabajos en la cola" "$TPV_DIR/estado/actualizaciones.log"'
setup; echo '{"fase":"migraciones","pid":1}' > "$TPV_DIR/estado/en-curso.json"
energia '{"accion":"apagar","por":"Marta"}'
check "con una actualización en marcha: no apaga y lo dice" '[ ! -e /tmp/systemctl-llamadas ] && grep -q "actualización en marcha" "$TPV_DIR/estado/energia.json"'
setup; exec 8>"$TPV_DIR/estado/.lock"; flock 8
energia '{"accion":"apagar","por":"Marta"}'
check "…también si tpv-update tiene el bloqueo" '[ ! -e /tmp/systemctl-llamadas ]'
exec 8>&-
setup; rm -f "$FAKE/cola-i"
FAKE_SYSTEMCTL_FAIL=1 energia '{"accion":"apagar","por":"Marta"}'
check "si el equipo no puede apagarse: la TPV sigue en marcha y vuelve el kiosko" '[ "$CODE" = 1 ] && [ -f "$FAKE/run/app" ] && [ ! -e "$TPV_APAGANDO" ] && grep -q "ha fallado" "$TPV_DIR/estado/actualizaciones.log"'
setup
energia '{"accion":"formatear","por":"x"}'
check "orden no válida: no hace nada" '[ ! -e /tmp/systemctl-llamadas ] && [ ! -e "$TPV_DIR/host/actualizacion/energia.json" ]'
setup; mkdir -p "$TPV_DIR/host/actualizacion"; ln -sf /etc/shadow "$TPV_DIR/host/actualizacion/energia.json"
energia ''
check "un enlace en vez de la orden: no se lee ni se sigue" '[ ! -e /tmp/systemctl-llamadas ] && [ ! -L "$TPV_DIR/host/actualizacion/energia.json" ]'

echo "▸ Apagar → encender: todos los servicios vuelven"
ALL="app pgsql printing puerta queue reverb scheduler"
up_now() { ls "$FAKE/run" | sort | tr '\n' ' ' | sed 's/ $//'; }
equipo() { setup; cp "$SRC/docker-compose.prod.yml" "$TPV_DIR/compose.yaml"; for s in $ALL; do echo 1.2.0 > "$FAKE/run/$s"; done; }
# Docker al encender, como el de verdad: «always» arranca siempre; «unless-stopped», salvo lo parado a mano.
docker_al_encender() { rm -f "$TPV_APAGANDO"; for s in $ALL; do if [ "$s" = puerta ] || [ ! -e "$FAKE/parado/$s" ]; then echo 1.2.0 > "$FAKE/run/$s"; fi; done; }
SALUD="$TPV_DIR/estado/salud.json"; DIARIO="$TPV_DIR/estado/actualizaciones.log"
T0=1796200000; T=$T0; ENCENDIDO=600; BOOT_ID=a
salud() { # una pasada del vigilante, 2 minutos después de la anterior
    T=$((T + 120))
    OUT="$(SYSTEMCTL=/fakebin/systemctl TPV_SALUD_AHORA=$T TPV_SALUD_ENCENDIDO=$ENCENDIDO TPV_SALUD_ARRANQUE=$BOOT_ID bash "$SRC/scripts/host/tpv-salud" 2>&1)"; CODE=$?
}
ups() { grep -c "compose up" "$FAKE/llamadas"; }
equipo; energia '{"accion":"apagar","por":"Marta"}'
check "apagar: el equipo se apaga con todo parado" '[ -z "$(up_now)" ]'
docker_al_encender
check "apagar → encender: Docker arranca todos los servicios él solo" '[ "$(up_now)" = "$ALL" ]'
: > "$FAKE/llamadas"; salud
check "…y el vigilante no tiene que hacer nada" '[ "$CODE" = 0 ] && [ "$(ups)" = 0 ] && [ "$(jget "$SALUD" estado)" = ok ] && ! grep -q "Salud:" "$DIARIO"'

echo "▸ Reiniciar TPV: solo la aplicación, no el equipo"
equipo; FAKE_COLA="2 1 0" energia '{"accion":"reiniciar","por":"Marta"}'
check "todos los servicios vuelven a estar arriba" '[ "$CODE" = 0 ] && [ "$(up_now)" = "$ALL" ]'
check "…sin reiniciar ni apagar el equipo" '[ ! -e /tmp/systemctl-llamadas ]'
check "…con restart, nunca con stop, y sin tocar la base de datos ni «puerta»" 'grep -qx "docker compose restart app reverb queue printing scheduler" "$FAKE/llamadas" && ! grep -qE "compose (stop|down|kill)" "$FAKE/llamadas"'
check "…en orden: la cola, reiniciar y, cuando ya responde, Chromium" '[ "$(grep -c cola-pendiente "$FAKE/llamadas")" = 3 ] && awk "/cola-pendiente/{c=NR} /compose restart/{r=NR} /pkill -TERM/{k=NR} END{exit !(c && r && k && c<r && r<k)}" "$FAKE/llamadas"'
check "«puerta» lo sabe mientras dura y al terminar" '[ "$(jget "$FAKE/energia-durante" estado)" = en_curso ] && [ "$(jget "$TPV_DIR/estado/energia.json" estado)" = ok ]'
check "el kiosko puede volver a abrirse" '[ ! -e "$TPV_APAGANDO" ]'
docker_al_encender
check "si después se apaga y se enciende, siguen volviendo todos" '[ "$(up_now)" = "$ALL" ]'
equipo; docker compose stop printing; energia '{"accion":"reiniciar","por":"Marta"}'
check "si algo estaba parado, también vuelve" '[ "$(up_now)" = "$ALL" ]'
equipo; FAKE_RESTART_FAIL=1 energia '{"accion":"reiniciar","por":"Marta"}'
check "si restart falla, lo registra y levanta lo que falte" '[ "$(up_now)" = "$ALL" ] && grep -q "restart ha fallado" "$DIARIO"'
equipo; FAKE_RESTART_FAIL=1; export FAKE_RESTART_FAIL; touch "$FAKE/up-falla"; energia '{"accion":"reiniciar","por":"Marta"}'; unset FAKE_RESTART_FAIL
check "si no vuelve a responder: error, y queda para el vigilante" '[ "$CODE" = 1 ] && [ "$(jget "$TPV_DIR/estado/energia.json" estado)" = error ] && [ ! -e "$TPV_APAGANDO" ]'
salud; check "…que la levanta" '[ "$(up_now)" = "$ALL" ]'
for accion in apagar reiniciar; do
    equipo; touch "$TPV_DIR/estado/restaurando"; : > "$FAKE/llamadas"; energia "{\"accion\":\"$accion\",\"por\":\"Marta\"}"
    check "$accion con una restauración en marcha: no hace nada" '[ ! -e /tmp/systemctl-llamadas ] && ! grep -q "compose restart" "$FAKE/llamadas" && [ "$(jget "$TPV_DIR/estado/energia.json" estado)" = rechazada ]'
done
equipo; echo '{"fase":"migraciones","pid":1}' > "$TPV_DIR/estado/en-curso.json"; : > "$FAKE/llamadas"; energia '{"accion":"reiniciar","por":"Marta"}'
check "reiniciar con una actualización en marcha: no hace nada" '! grep -q "compose restart" "$FAKE/llamadas" && [ "$(jget "$TPV_DIR/estado/energia.json" estado)" = rechazada ]'

echo "▸ Al arrancar la app se cierran las sesiones de la TPV"
mkdir -p /app /tmp/ep
cat > /tmp/ep/php <<'SH'
#!/bin/sh
echo "php $*" >> /tmp/ep/log
case "$*" in *cerrar-sesiones*) n=$(cat /tmp/ep/faltan 2>/dev/null || echo 0); [ "$n" = 0 ] || { echo $((n - 1)) > /tmp/ep/faltan; exit 1; } ;; esac
SH
printf '#!/bin/sh\necho "SERVIDOR" >> /tmp/ep/log\n' > /tmp/ep/frankenphp; chmod +x /tmp/ep/*
arranca() { : > /tmp/ep/log; OUT="$(PATH="/tmp/ep:$PATH" TPV_DB_SLEEP=0 TPV_DB_TRIES=3 sh "$SRC/docker/production/entrypoint.sh" "$@" 2>&1)"; CODE=$?; }
arranca frankenphp run
check "antes de atender a nadie" 'awk "/cerrar-sesiones/{c=NR} /SERVIDOR/{s=NR} END{exit !(c && s && c<s)}" /tmp/ep/log'
check "…y se anotan los últimos números emitidos" 'grep -q "tpv:numeracion --sincronizar" /tmp/ep/log'
echo 2 > /tmp/ep/faltan; arranca frankenphp run
check "si la base de datos aún no responde (recién encendido), la espera" '[ "$CODE" = 0 ] && grep -q SERVIDOR /tmp/ep/log && [ "$(grep -c cerrar-sesiones /tmp/ep/log)" = 3 ]'
echo 99 > /tmp/ep/faltan; arranca frankenphp run
check "si no llega a responder, no arranca con las sesiones de antes" '[ "$CODE" != 0 ] && ! grep -q SERVIDOR /tmp/ep/log'
rm -f /tmp/ep/faltan; mkdir -p /tmp/ep/estado; touch /tmp/ep/estado/restaurando; export TPV_UPDATE_STATE_DIR=/tmp/ep/estado; arranca frankenphp run
check "con una restauración sin terminar no arranca, aunque se levante el contenedor a mano" '[ "$CODE" != 0 ] && ! grep -q "SERVIDOR\|cerrar-sesiones" /tmp/ep/log && grep -q "restauración de copia sin terminar" <<<"$OUT"'
arranca php artisan tpv:numeracion --tras-restaurar
check "…pero sí los comandos de la propia restauración" 'grep -q "tpv:numeracion --tras-restaurar" /tmp/ep/log'
unset TPV_UPDATE_STATE_DIR; arranca php artisan queue:work
check "las colas (que se reinician solas cada hora) no cierran la sesión a nadie" '! grep -q cerrar-sesiones /tmp/ep/log && grep -q queue:work /tmp/ep/log'

echo "▸ Vigilante tpv-salud"
equipo; docker compose stop; docker_al_encender
check "con «docker compose stop» antes de apagar (el fallo de la 1.1.3) solo volvería «puerta»" '[ "$(up_now)" = puerta ]'
ENCENDIDO=45 salud
check "…y el vigilante los levanta todos, recién encendido, y lo registra" '[ "$(up_now)" = "$ALL" ] && [ "$(jget "$SALUD" estado)" = levantando ] && grep -q "Salud: parados: .*app.*intento 1 de 3) → docker compose up -d" "$DIARIO"'
salud
check "…a la siguiente pasada: ok, y queda cuándo se levantó" '[ "$(jget "$SALUD" estado)" = ok ] && [ -n "$(jget "$SALUD" recuperada)" ] && grep -q "vuelve a estar en marcha" "$DIARIO"'
equipo; : > "$FAKE/llamadas"; rm "$FAKE/run/app"; salud
check "app caída a mitad del servicio: la levanta sin recrear lo demás" '[ -f "$FAKE/run/app" ] && grep -q "compose up -d --no-recreate" "$FAKE/llamadas"'
equipo; : > "$FAKE/llamadas"; rm "$FAKE/run/printing"; salud
check "impresión parada aunque la app responda: también" '[ -f "$FAKE/run/printing" ]'
equipo; touch "$FAKE/colgada"; : > "$FAKE/llamadas"; ENCENDIDO=45 salud
check "recién encendido y con todo arrancando: espera sin contar intento" '[ "$(ups)" = 0 ] && [ ! -f "$SALUD" ]'
salud; salud; sin=$(grep -c "compose restart" "$FAKE/llamadas"); salud; con=$(grep -c "compose restart app" "$FAKE/llamadas"); salud
check "app en marcha pero colgada: al tercer intento la reinicia y se recupera" '[ "$sin" = 0 ] && [ "$con" = 1 ] && [ "$(jget "$SALUD" estado)" = ok ]'
equipo; rm -f "$FAKE"/img/* "$FAKE/run/app"; : > "$FAKE/llamadas"; salud; salud; salud; tres=$(ups); salud
check "3 intentos seguidos sin éxito: lo registra y deja de intentarlo" '[ "$tres" = 3 ] && [ "$(ups)" = 3 ] && [ "$(jget "$SALUD" estado)" = sin_respuesta ] && grep -q "tras 3 intentos sigue sin funcionar (parados: app)" "$DIARIO"'
for _ in 1 2 3 4 5 6 7 8 9 10 11 12 13 14; do salud; done
check "…durante 30 minutos no hace nada (ni llena el registro)" '[ "$(ups)" = 3 ] && [ "$(grep -c "tras 3 intentos" "$DIARIO")" = 1 ]'
salud; check "…y a los 30 minutos vuelve a intentarlo" '[ "$(ups)" = 4 ] && [ "$(jget "$SALUD" intentos)" = 1 ]'
salud; salud; salud; n=$(ups); BOOT_ID=b salud
check "si reinician el equipo durante la espera: empieza de cero, sin esperar" '[ "$n" = 6 ] && [ "$(ups)" = 7 ]'
echo 1.2.0 > "$FAKE/img/tpv-hosteleria:1.2.0"; salud; BOOT_ID=b salud; BOOT_ID=b salud
check "…y cuando ya puede arrancar, se recupera" '[ "$(up_now)" = "$ALL" ] && [ "$(jget "$SALUD" estado)" = ok ]'
equipo; rm "$FAKE/run/app"; touch "$FAKE/up-falla"; salud
check "si «up -d» falla, guarda el motivo" 'grep -q "up -d ha fallado: dependency failed" "$DIARIO"'

nada() { [ ! -f "$FAKE/run/app" ] && [ "$(ups)" = 0 ] && ! grep -q "compose restart" "$FAKE/llamadas"; }
equipo; rm "$FAKE/run/app"; : > "$FAKE/llamadas"; echo '{"fase":"migraciones","pid":1}' > "$TPV_DIR/estado/en-curso.json"; salud; salud; salud; salud
check "durante una actualización no toca nada" 'nada && [ ! -f "$SALUD" ]'
equipo; rm "$FAKE/run/app"; : > "$FAKE/llamadas"; exec 8>"$TPV_DIR/estado/.lock"; flock 8; salud; exec 8>&-
check "…tampoco si tpv-update acaba de coger el bloqueo" 'nada'
equipo; rm "$FAKE/run/app"; : > "$FAKE/llamadas"; touch "$TPV_APAGANDO"; salud
check "durante un apagado no toca nada" 'nada'
touch -d '-11 minutes' "$TPV_APAGANDO"; salud
check "…pero un apagado que no llegó a hacerse no lo deja ciego para siempre" '[ -f "$FAKE/run/app" ]'
rm -f "$TPV_APAGANDO"
equipo; rm "$FAKE/run/app"; : > "$FAKE/llamadas"; touch "$TPV_DIR/estado/restaurando"; salud; salud
check "durante una restauración (o a medias) no toca nada y lo dice una vez" 'nada && [ "$(jget "$SALUD" estado)" = restaurando ] && [ "$(grep -c "restauración de copia" "$DIARIO")" = 1 ]'
check "ningún script del equipo ni la guía del SAI apaga con «docker compose stop» delante" '! grep -qE "^[^#]*compose stop( |$)" "$SRC/scripts/host/tpv-energia" && ! grep -qE "^cd .*docker compose stop" "$SRC/docs/sai-nut.md"'
check "tpv-salud va después de tpv-recuperar, y su temporizador se activa al actualizar y al instalar" 'grep -q "^After=.*tpv-recuperar.service" "$SRC/scripts/install/systemd/tpv-salud.service" && grep -qE "tpv-salud.timer +[^ ]+ +644 +activar" "$SRC/scripts/host/equipo.lista" && grep -q "enable --now tpv-salud.timer" "$SRC/scripts/install/install.sh"'

echo "▸ Kiosko: sin llavero ni «Restore pages?»"
export HOME=/tmp/kiosk-home; rm -rf "$HOME"; mkdir -p "$HOME/.config/chromium/Default"
echo '{"profile":{"exit_type":"Crashed","exited_cleanly":false,"name":"x"}}' > "$HOME/.config/chromium/Default/Preferences"
FLAGS="$(TPV_KIOSK_USER="$(id -un)" bash -c '. "$0" --funciones; prepare_keyring; mark_clean_exit; printf "%s\n" "${flags[@]}"' "$SRC/scripts/install/tpv-kiosk")"
check "opciones de Chromium" 'grep -qx -- --password-store=basic <<<"$FLAGS" && grep -qx -- --disable-session-crashed-bubble <<<"$FLAGS" && grep -qx -- --hide-crash-restore-bubble <<<"$FLAGS"'
check "salida marcada como limpia en el perfil" 'grep -q "\"exit_type\":\"Normal\",\"exited_cleanly\":true,\"name\":\"x\"" "$HOME/.config/chromium/Default/Preferences"'
check "llavero predeterminado sin contraseña" '[ "$(cat "$HOME/.local/share/keyrings/default")" = tpv ] && grep -q "lock-on-idle=false" "$HOME/.local/share/keyrings/tpv.keyring"'

echo "▸ tpv-restore: la clave y los archivos de la misma copia"
R=/tmp/rest; rm -rf "$R"; mkdir -p "$R"
for f in tpv-20261202-162300-actualizacion tpv-20261202-163601-cierre_z; do
    for p in dump.age claves.env.age archivos.tar.age; do echo x > "$R/$f.$p"; done
done
echo x > "$R/tpv-archivos.tar.age"; echo clave > "$R/clave.txt"
restore() { OUT="$(TPV_RESTORE_CHECK_ONLY=1 bash "$SRC/scripts/host/tpv-restore" "$@" 2>&1)"; CODE=$?; }
restore "$R/tpv-20261202-162300-actualizacion.dump.age" --identity /no/existe/clave.txt
check "clave que no existe: «No encuentro el archivo de clave <ruta>»" '[ "$CODE" = 2 ] && grep -q "No encuentro el archivo de clave /no/existe/clave.txt" <<<"$OUT"'
restore "$R/tpv-20261202-162300-actualizacion.dump.age"
check "sin --identity: lo pide" '[ "$CODE" = 2 ] && grep -q "indica la clave privada con --identity" <<<"$OUT"'
restore "$R/tpv-20261202-162300-actualizacion.dump.age" --identity "$R/clave.txt"
check "usa los archivos de ESA copia (no los de otra ni los antiguos)" '[ "$CODE" = 0 ] && grep -q "archivos=$R/tpv-20261202-162300-actualizacion.archivos.tar.age" <<<"$OUT" && grep -q "Claves de esta copia: $R/tpv-20261202-162300-actualizacion.claves.env.age" <<<"$OUT"'
rm "$R/tpv-20261202-163601-cierre_z.archivos.tar.age"
restore "$R/tpv-20261202-163601-cierre_z.dump.age" --identity "$R/clave.txt"
check "copia antigua sin sus archivos: los antiguos tpv-archivos.tar.age" 'grep -q "archivos=$R/tpv-archivos.tar.age" <<<"$OUT"'

echo "▸ tpv-restore: esquema y numeración antes de volver a vender"
restaura() { : > "$FAKE/llamadas"; OUT="$(bash "$SRC/scripts/host/tpv-restore" "$@" </dev/null 2>&1)"; CODE=$?; }
linea() { grep -n -- "$1" "$FAKE/llamadas" | head -1 | cut -d: -f1; }
setup; printf 'DUMP:copia-antigua' > /tmp/vieja.dump; restaura /tmp/vieja.dump --yes
check "una copia de una versión anterior pasa sola al esquema de la instalada" '[ "$CODE" = 0 ] && [ "$(cat "$FAKE/db")" = "esquema-1.2.0" ]'
check "orden: restaurar, migrar, numeración y, al final, arrancar" '[ "$(linea pg_restore)" -lt "$(linea "migrate --force")" ] && [ "$(linea "migrate --force")" -lt "$(linea "tpv:numeracion --tras-restaurar")" ] && [ "$(linea "tpv:numeracion --tras-restaurar")" -lt "$(grep -n "up -d" "$FAKE/llamadas" | tail -1 | cut -d: -f1)" ]'
check "copia de este equipo: termina sola y la TPV queda en marcha" '[ "$(running app)" = 1.2.0 ] && [ ! -e "$TPV_DIR/estado/restaurando" ]'
parada() { [ "$CODE" = 1 ] && [ -z "$(running app)" ] && [ "$(cat "$TPV_DIR/estado/restaurando")" = numeracion ] && grep -q "RESTAURACIÓN SIN TERMINAR" <<<"$OUT" && ! grep -q "Restaurada" <<<"$OUT"; }
setup; touch "$FAKE/otro-equipo"; restaura /tmp/vieja.dump --yes
check "copia de otro equipo sin decir los números: no termina ni arranca, tampoco con --yes" parada
restaura --continuar
check "…ni al continuar sin contestar" parada
restaura --continuar --ultimo T=3
check "…ni con un número que no vale" parada
bash "$SRC/scripts/host/tpv-salud" >/dev/null 2>&1
check "…y el vigilante de salud no la arranca por su cuenta" '[ -z "$(running app)" ]'
restaura --continuar --ultimo T=154 --ultimo Z=2
check "con los números: termina y arranca, sin volver a restaurar los datos" '[ "$CODE" = 0 ] && [ "$(running app)" = 1.2.0 ] && [ ! -e "$TPV_DIR/estado/restaurando" ] && grep -q -- "--ultimo=T=154 --ultimo=Z=2" "$FAKE/llamadas" && ! grep -q "pg_restore\|DROP SCHEMA" "$FAKE/llamadas"'
restaura --continuar
check "--continuar sin nada pendiente: no hace nada" '[ "$CODE" = 2 ] && ! grep -q "compose" "$FAKE/llamadas"'
tty_restaura() { OUT="$(printf '%s\n' "$1" | script -qec "bash $SRC/scripts/host/tpv-restore /tmp/vieja.dump --yes" /dev/null 2>&1)"; CODE=$?; }
setup; touch "$FAKE/otro-equipo"; tty_restaura ""
check "en la terminal lo pregunta, y dejarlo en blanco no vale" parada
setup; touch "$FAKE/otro-equipo"; tty_restaura 154
check "…y con la respuesta, arranca" '[ "$CODE" = 0 ] && [ "$(running app)" = 1.2.0 ]'
export FAKE_MIGRATE_FAIL=1.2.0; setup; restaura /tmp/vieja.dump --yes; unset FAKE_MIGRATE_FAIL
check "si fallan las migraciones: tampoco arranca, y dice cómo seguir" '[ "$CODE" = 1 ] && [ -z "$(running app)" ] && grep -q "migraciones han fallado" <<<"$OUT" && ! grep -q "tpv:numeracion" "$FAKE/llamadas"'

echo
echo "Resultado: $PASS correctas, $FAIL fallidas"
[ "$FAIL" = 0 ]
