# ==============================================================================
# Etapa 1: Instalación de dependencias PHP con Composer
# ==============================================================================
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./

RUN composer install \
    --no-dev \
    --no-interaction \
    --no-plugins \
    --no-scripts \
    --prefer-dist \
    --optimize-autoloader

# ==============================================================================
# Etapa 2: Compilación de Frontend (React + Inertia + Tailwind + Shadcn)
# ==============================================================================
FROM node:22-alpine AS frontend

WORKDIR /app

COPY package.json package-lock.json vite.config.js ./
COPY resources ./resources
COPY --from=vendor /app/vendor/tightenco/ziggy ./vendor/tightenco/ziggy

RUN npm ci --ignore-scripts && npm run build

# ==============================================================================
# Etapa 3: Runtime de Producción (PHP 8.4 FPM + Nginx + Git + OpenSSH)
# ==============================================================================
FROM php:8.4-fpm-alpine AS production

LABEL maintainer="Arquitectura SSOT MCP"
LABEL description="Servidor MCP Remoto (HTTP/SSE) para gestión de documentación Markdown SSOT"

# Instala paquetes del sistema incluyendo git y openssh-client para GitSyncService
RUN apk add --no-cache \
        git \
        openssh-client \
        nginx \
        supervisor \
        curl \
        ca-certificates \
        icu-libs \
        libpq \
        libzip \
        oniguruma \
        sqlite \
        sqlite-libs \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libpq-dev \
        libzip-dev \
        oniguruma-dev \
        sqlite-dev \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_mysql \
        pdo_pgsql \
        pdo_sqlite \
        zip \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/* /var/cache/apk/* /tmp/pear

# Ajusta el directorio home de www-data para almacenar ~/.ssh y ~/.gitconfig de forma limpia
RUN sed -i 's|/home/www-data|/var/www|g' /etc/passwd || true \
    && mkdir -p /var/www/.ssh /var/www/html \
    && chown -R www-data:www-data /var/www

WORKDIR /var/www/html

# Configuraciones de PHP-FPM, Nginx (fastcgi_buffering off en /mcp/*) y Supervisor
COPY docker/php/php-production.ini /usr/local/etc/php/conf.d/99-production.ini
COPY docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY docker/nginx/default.conf /etc/nginx/http.d/default.conf
COPY docker/supervisor/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh

RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

# Copia dependencias de Composer, código fuente y assets compilados por Vite
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=frontend /app/public/build ./public/build

RUN mkdir -p \
        storage/app/ssot \
        storage/database \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS http://127.0.0.1:80/up || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
