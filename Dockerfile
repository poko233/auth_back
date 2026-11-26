# Etapa 1: dependencias con Composer
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# EL FIX ESTÁ ACÁ: --no-scripts evita que intente ejecutar artisan antes de tiempo
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

# Etapa 2: aplicación con PHP 8.3 y Apache
FROM php:8.3-apache

# Instalar dependencias del sistema y extensiones PHP necesarias
RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libzip-dev \
    unzip \
    && rm -rf /var/lib/apt/lists/*

# Instalar extensiones: PostgreSQL, ZIP y Opcache
RUN docker-php-ext-install pdo_pgsql pgsql zip opcache

# Habilitar mod_rewrite de Apache para Laravel
RUN a2enmod rewrite

# Cambiar el DocumentRoot de Apache a /var/www/html/public
RUN sed -i 's#/var/www/html#/var/www/html/public#g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf

# Copiar Composer desde la etapa anterior
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Copiar el código de la aplicación
WORKDIR /var/www/html
COPY . .

# Copiar vendor desde la etapa 1
COPY --from=vendor /app/vendor ./vendor

# AHORA que ya está todo el código, regeneramos el autoloader y descubrimos paquetes
RUN composer dump-autoload --optimize --no-dev
RUN php artisan package:discover --ansi

# Crear carpetas necesarias y ajustar permisos
RUN mkdir -p storage/framework/views storage/framework/cache storage/framework/sessions storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Variables de entorno por defecto
ENV APP_ENV=production
ENV APP_DEBUG=false
ENV LOG_CHANNEL=stderr

# Comando de inicio: 
# 1. Ajusta el puerto de Apache
# 2. Optimiza Laravel
# 3. Corre migraciones Y SEEDERS (--force para producción)
# 4. Enciende Apache
CMD ["sh", "-c", "sed -i \"s/80/${PORT}/g\" /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf && php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan migrate --force && php artisan db:seed --force && apache2-foreground"]