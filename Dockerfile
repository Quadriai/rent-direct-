# syntax=docker/dockerfile:1

FROM dunglas/frankenphp:1-php8.5-bookworm AS base
RUN install-php-extensions intl zip
WORKDIR /app

# PHP dependencies
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --optimize

# Front-end assets (the stylesheet imports Flux from vendor)
FROM node:24-bookworm-slim AS assets
WORKDIR /app
COPY package.json package-lock.json .npmrc ./
RUN npm ci
COPY --from=vendor /app ./
RUN npm run build

# Runtime
FROM base
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' 'upload_max_filesize=12M' 'post_max_size=64M' 'memory_limit=256M' > "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY --from=vendor /app ./
COPY --from=assets /app/public/build ./public/build
# Uploads live on the volume mounted at /persist.
RUN rm -rf storage/app public/storage \
    && ln -s /persist/app storage/app \
    && ln -s /app/storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache \
    && sed -i 's/\r$//' fly-start.sh \
    && chmod +x fly-start.sh

ENV XDG_CONFIG_HOME=/tmp/caddy/config \
    XDG_DATA_HOME=/tmp/caddy/data

EXPOSE 8080
CMD ["/app/fly-start.sh"]
