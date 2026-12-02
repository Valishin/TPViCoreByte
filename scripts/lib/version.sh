# Versión del TPV a partir de la etiqueta git (ya no hay fichero VERSION).
#   . scripts/lib/version.sh; tpv_version [commit]   → 1.3.0 si el commit tiene la etiqueta v1.3.0
# Sin etiqueta exacta: dev-<commit> (nunca sirve para un cliente: VERI*FACTU la vería).
tpv_version() {
    local ref="${1:-HEAD}" tag
    # Carpeta sin .git (paquete de make-install-bundle.sh): la versión va en .tpv-version.
    if ! git rev-parse --git-dir >/dev/null 2>&1; then
        if [ -f .tpv-version ]; then tr -d '[:space:]' < .tpv-version; else echo dev-local; fi
        return
    fi
    tag="$(git describe --tags --exact-match --match 'v[0-9]*.[0-9]*.[0-9]*' "$ref" 2>/dev/null || true)"
    if [ -n "$tag" ]; then echo "${tag#v}"; else echo "dev-$(git rev-parse --short "$ref" 2>/dev/null || echo local)"; fi
}
# ¿Versión publicable? (semver sin sufijos)
tpv_version_is_release() { [[ "$1" =~ ^[0-9]+\.[0-9]+\.[0-9]+$ ]]; }
