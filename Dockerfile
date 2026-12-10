# Etapas: base -> ci (herramientas, sin codigo) -> deps (vendor de produccion) -> runtime (final).
# La ultima etapa es la imagen de produccion y la que se construye por defecto.
# No hay claves en ARG, ENV ni capas: se cargan al ejecutar.

FROM php:8.5-apache AS base

# pdo_pgsql e intl (Normalizer NFKC): los encabezados (libpq-dev, libicu-dev) solo se usan para compilar;
# se conservan libpq5 y la biblioteca de ejecucion de ICU (libicuNN) y se purga el resto.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpq-dev libicu-dev \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql intl \
 && apt-mark manual libpq5 $(dpkg-query -W -f='${Package}\n' 'libicu[0-9]*') \
 && apt-get purge -y --auto-remove libpq-dev libicu-dev \
 && rm -rf /var/lib/apt/lists/* \
 && php -r 'exit(extension_loaded("pdo_pgsql") && class_exists("Normalizer") ? 0 : 1);'

COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-app.ini"
COPY docker/apache.conf /etc/apache2/conf-available/zz-app.conf

# Apache sin registro de accesos, sin sitio por defecto y con el puerto definido en zz-app.conf.
RUN : > /etc/apache2/ports.conf \
 && a2disconf other-vhosts-access-log \
 && a2dissite 000-default \
 && a2enconf zz-app


# Herramientas para pruebas: PHP + pdo_pgsql + intl (heredados de base) + Composer. No incluye codigo.
# El CI monta el repositorio en /app (tests/ queda fuera de la imagen final).
FROM base AS ci
RUN apt-get update \
 && apt-get install -y --no-install-recommends unzip \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1


# Dependencias de produccion, desde composer.lock y sin paquetes de desarrollo.
FROM ci AS deps
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --prefer-dist --no-progress --no-scripts --no-autoloader
COPY . .
# .dockerignore deja afuera storage/framework y storage/logs: se crean antes de package:discover.
RUN rm -rf docker \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && composer dump-autoload --no-dev --optimize --classmap-authoritative --no-scripts \
 && php artisan package:discover --ansi


# Imagen final: sin Composer, sin pruebas, sin .env.
FROM base AS runtime
# Valores no secretos y seguros por defecto; las variables del servicio los reemplazan.
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    DB_CONNECTION=pgsql \
    SESSION_DRIVER=database \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    PRUEBA_IA_HABILITADA=false \
    PRUEBA_IA_MAX_LLAMADAS=0
WORKDIR /var/www/html
COPY --from=deps /app/ ./
COPY docker/start.sh /usr/local/bin/start-app
RUN chmod 0755 /usr/local/bin/start-app \
 && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache \
 && chmod -R u+rwX,go-w storage bootstrap/cache

USER www-data
CMD ["/usr/local/bin/start-app"]
