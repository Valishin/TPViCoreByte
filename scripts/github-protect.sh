#!/usr/bin/env bash
# Protecciones del repositorio en GitHub (reglas «rulesets»), con GitHub CLI:
#
#   scripts/github-protect.sh icorebyte/TPViCoreByte
#
#   - main: no se puede borrar ni reescribir (sin force-push). Los commits directos siguen
#     permitidos; en F1 se añade que los tests de la CI pasen antes de publicar.
#   - Etiquetas v*: las crean solo los administradores y NO se pueden mover ni borrar
#     (una versión publicada es inmutable: VERI*FACTU y vuelta atrás dependen de ello).
#
# Requisitos: `gh auth login` con una cuenta administradora del repositorio. En un
# repositorio PRIVADO de una organización con el plan Free, GitHub no aplica estas reglas
# (piden el plan Team); el script lo detecta y lo dice.
set -euo pipefail
REPO="${1:-}"
[[ "$REPO" =~ ^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$ ]] || { sed -n '2,15p' "$0" >&2; exit 2; }
command -v gh >/dev/null || { echo "Falta GitHub CLI: brew install gh && gh auth login" >&2; exit 1; }

# Rol «administrador del repositorio» (RepositoryRole 5): puede crear etiquetas v*.
ruleset() { # ruleset <nombre> <json>
    local name="$1" body="$2" id
    id="$(gh api "repos/$REPO/rulesets" --jq ".[] | select(.name == \"$name\") | .id" 2>/dev/null || true)"
    if [ -n "$id" ]; then
        gh api -X PUT "repos/$REPO/rulesets/$id" --input - <<<"$body" >/dev/null
    else
        gh api -X POST "repos/$REPO/rulesets" --input - <<<"$body" >/dev/null
    fi
}

set +e
out="$(ruleset "main protegida" '{
  "name": "main protegida", "target": "branch", "enforcement": "active",
  "conditions": {"ref_name": {"include": ["~DEFAULT_BRANCH"], "exclude": []}},
  "rules": [{"type": "deletion"}, {"type": "non_fast_forward"}]
}' 2>&1)"
code=$?
set -e
if [ $code -ne 0 ]; then
    if grep -qiE "upgrade|plan|403" <<<"$out"; then
        echo "✗ GitHub no permite reglas en este repositorio privado con el plan actual (hace falta Team)." >&2
        echo "  Sin ellas: no uses force-push en main ni borres o muevas etiquetas v* (la CI de F1 lo comprobará)." >&2
        exit 1
    fi
    echo "✗ $out" >&2; exit 1
fi
echo "✓ main: sin borrado ni force-push"

# Dos reglas: crear, solo administradores (se saltan esta); mover o borrar, nadie (sin excepciones).
ruleset "crear versiones" '{
  "name": "crear versiones", "target": "tag", "enforcement": "active",
  "conditions": {"ref_name": {"include": ["refs/tags/v*"], "exclude": []}},
  "bypass_actors": [{"actor_id": 5, "actor_type": "RepositoryRole", "bypass_mode": "always"}],
  "rules": [{"type": "creation"}]
}'
ruleset "versiones inmutables" '{
  "name": "versiones inmutables", "target": "tag", "enforcement": "active",
  "conditions": {"ref_name": {"include": ["refs/tags/v*"], "exclude": []}},
  "rules": [{"type": "update"}, {"type": "deletion"}, {"type": "non_fast_forward"}]
}'
echo "✓ Etiquetas v*: solo las crean los administradores; no se mueven ni se borran"
