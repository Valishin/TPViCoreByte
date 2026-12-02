#!/usr/bin/env bash
# Carpeta del instalador para el pendrive: el código del proyecto tal cual está en git
# (sin vendor ni node_modules: la imagen se construye en el mini PC).
#   dist/tpv-<versión>.tar.gz  →  en el mini PC: tar xzf …; cd tpv-<versión>; sudo bash install.sh
set -euo pipefail
cd "$(dirname "$0")/.."
. scripts/lib/version.sh
VERSION="$(tpv_version)"
mkdir -p dist
# Sin .git en el paquete: la versión viaja en .tpv-version (la lee scripts/lib/version.sh).
git archive --format=tar.gz --prefix="tpv-${VERSION}/" --add-virtual-file="tpv-${VERSION}/.tpv-version:${VERSION}" \
    -o "dist/tpv-${VERSION}.tar.gz" HEAD
echo "→ dist/tpv-${VERSION}.tar.gz"
