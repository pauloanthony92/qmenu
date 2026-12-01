# API, painel, fila, agendador e Reverb da QMenu (mesma imagem; o comando muda por serviço na Railway).
# Contexto de build: a raiz do repositório (o painel importa packages/ui).

# 1. Dependências PHP
FROM composer:2 AS vendor
WORKDIR /app/apps/api
COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --ignore-platform-reqs --no-interaction
COPY apps/api ./
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative --no-scripts

# 2. Painel (Vue + Vite). As variáveis VITE_* entram no JavaScript no momento do build.
FROM node:22-alpine AS assets
ARG VITE_APP_NAME=QMenu
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
ENV VITE_APP_NAME=$VITE_APP_NAME VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY VITE_REVERB_HOST=$VITE_REVERB_HOST VITE_REVERB_PORT=$VITE_REVERB_PORT VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME
WORKDIR /app/apps/api
COPY apps/api/package.json apps/api/package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY packages/ui /app/packages/ui
COPY --from=vendor /app/apps/api ./
RUN npm run build

# 3. Imagem final: PHP-FPM + Nginx (porta 8080)
FROM serversideup/php:8.3-fpm-nginx
USER root
RUN install-php-extensions gd bcmath
ENV PHP_OPCACHE_ENABLE=1 \
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_MIGRATION=true \
    AUTORUN_LARAVEL_STORAGE_LINK=true \
    SSL_MODE=off
COPY --chown=www-data:www-data --from=vendor /app/apps/api /var/www/html
COPY --chown=www-data:www-data --from=assets /app/apps/api/public/build /var/www/html/public/build
RUN rm -f /var/www/html/public/hot && mkdir -p /var/www/html/storage/app/public && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
USER www-data
