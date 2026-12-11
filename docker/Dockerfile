# syntax=docker/dockerfile:1
FROM composer:2.10.0@sha256:1b73755de4f19775ba6087fd5313664493e06fab72b6fc27dc2044e87bb7c4c3 AS composer
FROM node:24.16.0-bookworm-slim@sha256:2c87ef9bd3c6a3bd4b472b4bec2ce9d16354b0c574f736c476489d09f560a203 AS frontend
WORKDIR /app
ARG APP_PATH
COPY ${APP_PATH}/package*.json ./
RUN npm ci
COPY ${APP_PATH}/resources ./resources
COPY ${APP_PATH}/vite.config.ts ${APP_PATH}/tsconfig.json ./
RUN npm run types:check && npm run test:sharing-links --if-present && npm run test:repositories --if-present && npm run build

FROM php:8.4.28-cli-bookworm@sha256:93a0fed307238c5645ccff9d4b87625bd5b96fdfa987e243dab531fd6140bac8 AS runtime
RUN apt-get update && apt-get install -y --no-install-recommends git unzip util-linux coreutils qpdf poppler-utils ffmpeg libicu-dev libzip-dev libonig-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j2 pdo_mysql mbstring intl zip gd exif bcmath pcntl \
    && rm -rf /var/lib/apt/lists/*
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
ARG APP_PATH
COPY ${APP_PATH}/ ./
RUN composer install --no-interaction --prefer-dist --no-progress \
    && chown -R www-data:www-data storage bootstrap/cache
COPY --from=frontend /app/public/build ./public/build
COPY docker/app-entrypoint.sh /usr/local/bin/app-entrypoint
COPY tools/local-mail-smoke.php /usr/local/bin/local-mail-smoke.php
RUN chmod 755 /usr/local/bin/app-entrypoint
USER www-data
ENTRYPOINT ["app-entrypoint"]
CMD ["serve"]
