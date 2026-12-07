# ── Stage 1: Build Frontend Assets (Vite + React 19 + Tailwind CSS v4) ─────────
FROM node:22-alpine AS frontend

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js vite.icons.plugin.js tsconfig.json ./
COPY resources ./resources
COPY public ./public

RUN npm run build

# ── Stage 2: Install PHP Production Dependencies ───────────────────────────────
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --no-scripts

# ── Stage 3: FrankenPHP + PHP 8.4 Production Runtime (Laravel Octane) ──────────
FROM dunglas/frankenphp:1-php8.4-alpine AS runtime

WORKDIR /app

# Install required PHP extensions for RKAP (PostgreSQL, Redis/Valkey, Excel, GD, Intl, Octane)
RUN install-php-extensions \
    pdo_pgsql \
    pgsql \
    redis \
    gd \
    zip \
    bcmath \
    intl \
    opcache \
    pcntl \
    sockets \
    exif

# Production PHP INI & OPcache JIT tuning
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-rkap-production.ini

# Copy application source
COPY . /app

# Copy compiled vendor & frontend build artifacts
COPY --from=vendor /app/vendor /app/vendor
COPY --from=frontend /app/public/build /app/public/build

# Entrypoint script (normalize CRLF -> LF for builds originating on Windows)
COPY docker/entrypoint.sh /usr/local/bin/rkap-entrypoint
RUN sed -i 's/\r$//' /usr/local/bin/rkap-entrypoint \
    && chmod +x /usr/local/bin/rkap-entrypoint \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache public/assets/img/brand/uploaded \
    && chown -R www-data:www-data storage bootstrap/cache public/assets/img/brand

# Discover Laravel packages during image build
RUN php artisan package:discover --ansi || true

ENV SERVER_NAME=:8000
ENV OCTANE_SERVER=frankenphp

EXPOSE 8000

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD wget --no-verbose --tries=1 --spider http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["rkap-entrypoint"]
CMD ["php", "artisan", "octane:frankenphp", "--host=0.0.0.0", "--port=8000", "--workers=auto", "--max-requests=500"]
