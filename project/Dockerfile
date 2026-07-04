# syntax=docker/dockerfile:1
#
# Quantum AI Platform — production image for Render.
#
# One image, three run modes (selected by the command Render runs, not by
# separate Dockerfiles/targets):
#   Web service        (default CMD)  -> nginx + php-fpm via supervisord
#   Background worker  (dockerCommand)-> php bin/worker.php <queue> ...
#   Cron job            (dockerCommand)-> php bin/scheduler.php
#   One-off migration   (dockerCommand)-> php bin/migrate.php
#
# See render.yaml for how each service overrides the command.

FROM php:8.3-fpm-alpine

LABEL maintainer="Quantum AI Platform"
LABEL description="White-label AI-powered WhatsApp Business Platform"

# ── System dependencies ─────────────────────────────────────────────────
# nginx + supervisor: run the web tier inside a single Render service.
# mysql-client:       mysqldump/mysql, used by BackupManager and by
#                      DEPLOYMENT.md's manual-restore instructions.
# poppler-utils:      pdftotext, used by KnowledgeBase's PdfExtractor.
# gettext:             envsubst, used to template nginx.conf with $PORT.
# curl:                container HEALTHCHECK + generic diagnostics.
# *-dev packages are build-only and removed after extensions compile.
RUN apk add --no-cache \
        nginx \
        supervisor \
        mysql-client \
        poppler-utils \
        gettext \
        curl \
    && apk add --no-cache --virtual .build-deps \
        libzip-dev \
        libxml2-dev \
        curl-dev \
        oniguruma-dev \
        linux-headers \
    && docker-php-ext-install -j"$(nproc)" \
        pdo \
        pdo_mysql \
        zip \
        dom \
        mbstring \
        curl \
        fileinfo \
        pcntl \
        opcache \
    && apk del .build-deps

# ── Composer (binary only, no separate build stage) ─────────────────────
# Installing composer.json's requirements is done AFTER the PHP extensions
# above are in place, in this same final image — not in an isolated
# `composer:2` stage. Doing it in an isolated stage (as the original
# Dockerfile did) fails Composer's platform-requirement check, because
# that stage's PHP build lacks ext-pdo_mysql/zip/dom/etc. Doing it here
# guarantees the environment Composer checks against is the one the app
# actually runs in.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# ── PHP / FPM / nginx configuration ─────────────────────────────────────
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-quantum-ai.ini
COPY docker/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/nginx.conf.template /etc/nginx/nginx.conf.template
COPY docker/supervisord.conf /etc/supervisord.conf

# nginx's alpine package already creates an "nginx" user; php-fpm's base
# image already creates "www-data". Both need to read the app; php-fpm's
# pool writes to storage/.
RUN mkdir -p /run/nginx /var/log/nginx

WORKDIR /var/www/html

# ── Application code + dependencies ─────────────────────────────────────
COPY composer.json composer.lock* ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-interaction \
        --prefer-dist \
        --optimize-autoloader

COPY . .
RUN composer dump-autoload --optimize --no-dev --classmap-authoritative

RUN mkdir -p storage/uploads storage/backups storage/logs storage/cache storage/temp \
    && chown -R www-data:www-data storage \
    && chmod -R 775 storage \
    && chmod +x bin/worker.php bin/scheduler.php bin/migrate.php docker/start-web.sh

ENV PORT=10000
EXPOSE 10000

HEALTHCHECK --interval=30s --timeout=10s --start-period=40s --retries=3 \
    CMD curl -f "http://127.0.0.1:${PORT}/api/v1/health" || exit 1

# Default command runs the web tier (nginx + php-fpm). Render's
# Background Worker and Cron Job services override this with
# `dockerCommand` in render.yaml to run bin/worker.php / bin/scheduler.php
# directly instead — same image, no rebuild needed.
CMD ["/bin/sh", "docker/start-web.sh"]
