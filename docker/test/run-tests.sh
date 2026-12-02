#!/usr/bin/env bash
# Dentro del contenedor de tests: dependencias, compilación y TODAS las pruebas (sin opción de
# saltarlas). Lo lanza tpv-publicar; cualquier fallo para la publicación.
set -euo pipefail
cd /src
step() { printf '\n\033[1;34m▸ %s\033[0m\n' "$*"; }

step "Dependencias"
[ -f .env ] || cp .env.example .env
composer install --no-interaction --no-progress --prefer-dist -q
npm ci --no-audit --no-fund --loglevel=error
grep -qE '^APP_KEY=base64:' .env || php artisan key:generate -q

step "Compilación (assets de la SPA y del diseñador)"
npm run build --silent

step "Formato (Pint)"
vendor/bin/pint --test

step "Tests de PHP (PostgreSQL)"
php artisan test --compact

step "Tests de la SPA (Vitest)"
npm run test:js --silent

echo; echo "✓ Todas las pruebas pasan."
