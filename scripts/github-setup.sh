#!/usr/bin/env bash
# Nombre real de la imagen en GHCR (organización icorebyte) y del repositorio del código.
#
#   scripts/github-setup.sh icorebyte TPViCoreByte
#   scripts/github-setup.sh <organización> <repo> [nombre-de-la-imagen]   (imagen: tpv-hosteleria)
#
# Cambia ghcr.io/<lo que haya>/tpv-hosteleria por ghcr.io/<organización>/<imagen> (en
# minúsculas, como exige GHCR) y el enlace al código en el compose, la plantilla del .env,
# el instalador y build-image.sh, y hace commit. No crea ni mueve repositorios: eso se hace
# en GitHub (ver docs/github-y-credenciales.md, «Transferir el repositorio»).
set -euo pipefail
cd "$(dirname "$0")/.."

OWNER_ARG="${1:-}"; REPO="${2:-}"; IMAGE_NAME="${3:-tpv-hosteleria}"
[[ "$OWNER_ARG" =~ ^[A-Za-z0-9-]+$ && "$REPO" =~ ^[A-Za-z0-9._-]+$ ]] || { sed -n '2,10p' "$0" >&2; exit 2; }
OWNER="$(echo "$OWNER_ARG" | tr '[:upper:]' '[:lower:]')"
IMAGE_NAME="$(echo "$IMAGE_NAME" | tr '[:upper:]' '[:lower:]')"

files=(docker-compose.prod.yml docker/production/env.example scripts/install/install.sh
       scripts/install/tpv-install.conf.example scripts/build-image.sh)
sed -i.bak -E \
    -e "s#ghcr\.io/[A-Za-z0-9-]+/tpv-hosteleria#ghcr.io/${OWNER}/${IMAGE_NAME}#g" \
    -e "s#https://github\.com/[A-Za-z0-9-]+/(tpv-hosteleria|TPViCoreByte)#https://github.com/${OWNER_ARG}/${REPO}#g" "${files[@]}"
for f in "${files[@]}"; do rm -f "$f.bak"; done

if git diff --quiet -- "${files[@]}"; then
    echo "Ya estaba: ghcr.io/${OWNER}/${IMAGE_NAME}"
else
    git add "${files[@]}"
    git commit -q -m "Imagen en ghcr.io/${OWNER}/${IMAGE_NAME} (organización ${OWNER_ARG})"
    echo "✓ TPV_IMAGE=ghcr.io/${OWNER}/${IMAGE_NAME} · código: https://github.com/${OWNER_ARG}/${REPO} (commit hecho)"
fi

origin="$(git remote get-url origin 2>/dev/null || true)"
case "$origin" in
    *"github.com/${OWNER_ARG}/${REPO}"*|*"github.com:${OWNER_ARG}/${REPO}"*) ;;
    *) cat <<MSG

El remoto «origin» es ${origin:-(ninguno)}. Cuando el repositorio esté en la organización:
  git remote set-url origin https://github.com/${OWNER_ARG}/${REPO}.git
MSG
    ;;
esac
