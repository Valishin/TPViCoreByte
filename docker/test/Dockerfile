# Entorno de tests del TPV (tpv-publicar en el taller): PHP 8.4 con las mismas extensiones
# que producción, Composer, Node 22 y el cliente de PostgreSQL. Sin Sail ni nada instalado
# en el equipo.
FROM dunglas/frankenphp:1-php8.4-trixie
RUN install-php-extensions pdo_pgsql pcntl intl zip gd bcmath sockets
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY --from=node:22-trixie-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-trixie-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx \
    && apt-get update -qq && apt-get install -y -qq --no-install-recommends git unzip postgresql-client openssl >/dev/null \
    && rm -rf /var/lib/apt/lists/*
# Como en desarrollo: la suite completa no cabe en los 128 MB por defecto.
RUN echo 'memory_limit=1G' > /usr/local/etc/php/conf.d/zz-tests.ini
WORKDIR /src
