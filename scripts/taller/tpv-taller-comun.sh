# Funciones comunes de los scripts del taller (tpv-desplegar, tpv-estado, tpv-equipo-alta).
# Se instala en /usr/local/lib/tpv-taller/comun.sh (preparar-taller). No se ejecuta sola.
#
# Conexión con los equipos: `ssh` normal por la red de Tailscale (el SSH de Tailscale del
# equipo acepta al taller según la ACL), con la huella de cada equipo FIJADA en
# /srv/tpv/known_hosts (la guarda tpv-equipo-alta tras confirmarla). Sin huella no se
# conecta: «Equipo sin dar de alta». El propio taller no se conecta a sí mismo: lo que haya
# que hacer en él se hace en local.

TALLER_DIR="${TALLER_DIR:-/srv/tpv}"
EQUIPOS="${TPV_EQUIPOS:-$TALLER_DIR/equipos.txt}"
KNOWN_HOSTS="${TPV_KNOWN_HOSTS:-$TALLER_DIR/known_hosts}"
TS="${TAILSCALE:-tailscale}"

# «nombre  host» de equipos.txt (el host es la última palabra; el nombre puede llevar espacios).
resolve() { # resolve <nombre o host> → «nombre<TAB>host»
    [ -f "$EQUIPOS" ] || return 0
    awk -v q="$1" 'BEGIN { ql = tolower(q) }
        /^[[:space:]]*(#|$)/ { next }
        { host = $NF; name = $0; sub(/[[:space:]]+[^[:space:]]+[[:space:]]*$/, "", name); gsub(/^[[:space:]]+/, "", name)
          if (tolower(name) == ql || tolower(host) == ql) { print name "\t" host; exit } }' "$EQUIPOS"
}

# En línea según Tailscale («IP  host  usuario  so  estado»; «offline» si no está).
online() { is_self "$1" || "$TS" status 2>/dev/null | awk -v h="$1" '$2 == h && $0 !~ /offline/ { found = 1 } END { exit !found }'; }

# ¿Es este mismo equipo (el taller)? Por su nombre en Tailscale o su nombre de equipo.
is_self() {
    local h="${1,,}" me
    if [ -n "${TPV_SELF_HOST:-}" ]; then [ "$h" = "${TPV_SELF_HOST,,}" ]; return; fi
    me="$("$TS" status --self=true --peers=false 2>/dev/null | awk 'NR == 1 { print $2 }')"
    [ -n "$me" ] && [ "$h" = "${me,,}" ] && return 0
    [ "$h" = "$(hostname -s 2>/dev/null | tr '[:upper:]' '[:lower:]')" ] || [ "$h" = localhost ]
}

# ¿Tiene la huella guardada (dado de alta)?
known() { [ -f "$KNOWN_HOSTS" ] && ssh-keygen -F "$1" -f "$KNOWN_HOSTS" >/dev/null 2>&1; }

# remote <host> <orden…>: en el equipo (como root); en el propio taller, en local.
remote() {
    local host="$1"; shift
    if is_self "$host"; then
        bash -c "$*"
    else
        ssh -o UserKnownHostsFile="$KNOWN_HOSTS" -o GlobalKnownHostsFile=/dev/null -o StrictHostKeyChecking=yes \
            -o BatchMode=yes -o ConnectTimeout=15 -o LogLevel=ERROR "root@$host" "$*"
    fi
}

# Para tpv-desplegar y tpv-estado: si falta la huella, lo dice y no se conecta.
ALTA_MSG="Equipo sin dar de alta: usa tpv-equipo-alta"
need_alta() { is_self "$1" || known "$1"; }
