# syntax=docker/dockerfile:1

# ---------------------------------------------------------------------------
# PHP base: extensiones que necesita Laravel, Filament y la suite de tests.
# ---------------------------------------------------------------------------
FROM php:8.3-cli-bookworm AS php-base

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions \
        bcmath \
        exif \
        gd \
        intl \
        opcache \
        pcntl \
        pdo_mysql \
        pdo_sqlite \
        zip

# OCR local de facturas de proveedor: poppler (PDF) + Tesseract (español/inglés).
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        poppler-utils \
        tesseract-ocr \
        tesseract-ocr-eng \
        tesseract-ocr-spa \
        zbar-tools \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/99-tiendaleva.ini

WORKDIR /var/www/html

# ---------------------------------------------------------------------------
# Assets: compila React/Inertia/Tailwind con Node 22.
# ---------------------------------------------------------------------------
FROM node:22-bookworm-slim AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY vite.config.js tsconfig.json components.json ./
COPY resources ./resources
COPY public ./public

# Vite lee `.env` en build time. Este archivo no se copia al runtime final.
COPY .env* ./
RUN if [ ! -f .env ]; then cp .env.example .env; fi \
    && npm run build

# ---------------------------------------------------------------------------
# Vendor: dependencias de Composer (incluye dev para poder correr tests/Pint).
# ---------------------------------------------------------------------------
FROM php-base AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
        --no-interaction \
        --no-progress \
        --prefer-dist \
        --no-scripts \
        --no-autoloader

COPY . .

RUN composer dump-autoload --optimize --no-interaction --no-scripts \
    && cp .env.example .env \
    && php artisan package:discover --ansi \
    && rm .env

# ---------------------------------------------------------------------------
# Runtime: código + vendor + assets compilados.
# ---------------------------------------------------------------------------
FROM php-base AS runtime

COPY --from=vendor /app/vendor ./vendor

# Copia explícita para no incluir `.env` en la imagen final.
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY lang ./lang
COPY public ./public
COPY resources ./resources
COPY routes ./routes
COPY tests ./tests
COPY artisan composer.json composer.lock phpunit.xml .env.testing ./

COPY --from=assets /app/public/build ./public/build

COPY docker/entrypoint.sh /usr/local/bin/tiendaleva-entrypoint
COPY docker/ensure-db.php /usr/local/share/tiendaleva/ensure-db.php

# Publica los assets de Filament (public/css|fonts|js/filament, gitignored).
RUN mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /var/www/.config \
    && php artisan package:discover --ansi \
    && php artisan filament:assets --ansi \
    && chmod +x /usr/local/bin/tiendaleva-entrypoint \
    && chown -R www-data:www-data storage bootstrap/cache public/css public/fonts public/js /var/www/.config \
    && chmod -R ug+rwX storage bootstrap/cache /var/www/.config

USER www-data

EXPOSE 8000 8080

ENTRYPOINT ["tiendaleva-entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
