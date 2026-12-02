#!/usr/bin/env bash
# Pruebas de tpv-update, tpv-desplegar y tpv-estado en un contenedor debian:13 limpio,
# con docker, tailscale y zstd simulados.
#   scripts/test-updater.sh
set -euo pipefail
cd "$(dirname "$0")/.."
docker run --rm -v "$PWD":/src:ro debian:13 bash /src/tests/updater/run.sh
