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

# Líneas de equipos.txt: «nombre  host  [grupo, grupo]». El nombre puede llevar espacios; los
# grupos son opcionales y van al final, entre corchetes.
list_equipos() { # → «nombre<TAB>host<TAB>,grupo,grupo,» (grupos en minúsculas; «,» si no tiene)
    [ -f "$EQUIPOS" ] || return 0
    awk '/^[[:space:]]*(#|$)/ { next }
        { sub(/[[:space:]]+$/, ""); groups = ""
          if (match($0, /[[:space:]]\[[^][]*\]$/)) {
              groups = tolower(substr($0, RSTART + 2, RLENGTH - 3)); $0 = substr($0, 1, RSTART - 1)
              gsub(/[[:space:],]+/, ",", groups); gsub(/^,|,$/, "", groups)
          }
          host = $NF; name = $0; sub(/[[:space:]]+[^[:space:]]+[[:space:]]*$/, "", name); gsub(/^[[:space:]]+/, "", name)
          print name "\t" host "\t," (groups == "" ? "" : groups ",") }' "$EQUIPOS"
}
resolve() { # resolve <nombre o host> → «nombre<TAB>host»
    list_equipos | awk -F '\t' -v q="$1" 'BEGIN { ql = tolower(q) }
        !found && (tolower($1) == ql || tolower($2) == ql) { print $1 "\t" $2; found = 1 }'
}
# Un grupo mal escrito no puede pasar por «ningún equipo»: lo dice, con los que hay.
check_group() { # check_group <grupo>
    list_equipos | awk -F '\t' -v g="${1,,}" 'index($3, "," g ",") { f = 1 } END { exit !f }' && [ -n "$1" ] && return 0
    local all; all="$(list_equipos | cut -f3 | tr ',' '\n' | sort -u | awk 'NF' | paste -sd ' ' -)"
    echo "Ningún equipo tiene el grupo «$1» en $EQUIPOS. Grupos: ${all:-ninguno (se ponen al final de la línea: [beta])}." >&2
    return 1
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

# Declaración responsable firmada de una versión: docs/verifactu/declaraciones/X.Y.Z.{md,pdf} en la
# rama main (se firma después de publicar, así que no está en la etiqueta).
DECL_PATH=docs/verifactu/declaraciones
fetch_main() { # trae main con la deploy key; sin conexión, vale lo último traído
    local key="${TPV_DEPLOY_KEY:-/root/.ssh/tpv-deploy}" repo="${TPV_REPO:-$TALLER_DIR/repo}"
    [ ! -f "$key" ] || local -x GIT_SSH_COMMAND="ssh -i $key -o IdentitiesOnly=yes -o StrictHostKeyChecking=accept-new -o ConnectTimeout=15"
    git -C "$repo" fetch --quiet origin main >/dev/null 2>&1 || echo "  (sin conexión con el repositorio: miro la última copia de main)" >&2
}
signed_declaration() { # signed_declaration <X.Y.Z> <carpeta>: la deja allí; si falta o no vale, DECL_ERROR dice por qué
    local v="$1" out="$2" repo="${TPV_REPO:-$TALLER_DIR/repo}"
    DECL_ERROR=""
    if ! git -C "$repo" show "origin/main:$DECL_PATH/$v.md" > "$out/$v.md" 2>/dev/null \
        || ! git -C "$repo" show "origin/main:$DECL_PATH/$v.pdf" > "$out/$v.pdf" 2>/dev/null; then
        DECL_ERROR="no está en main ($DECL_PATH/$v.md y $v.pdf)"
    elif [ ! -s "$out/$v.md" ] || grep -qiE 'borrador|\{\{' "$out/$v.md" || ! grep -qxF "$v" "$out/$v.md"; then
        DECL_ERROR="el texto es un borrador o no es el de la $v"
    elif [ "$(head -c 5 "$out/$v.pdf")" != "%PDF-" ] || ! grep -qaF /ByteRange "$out/$v.pdf"; then
        DECL_ERROR="el PDF no lleva firma electrónica"
    fi
    [ -z "$DECL_ERROR" ] || { rm -f "$out/$v.md" "$out/$v.pdf"; return 1; }
}
