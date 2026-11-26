# Etapa 1: dependencias con Composer
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Etapa 2: aplicación con PHP 8.3 y Apache (más simple que Nginx+FPM)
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

# Ajustar permisos para storage y bootstrap/cache
RUN chown -R www-data:www-data storage bootstrap/cache

# Configurar Apache para escuchar en el puerto que Hostless inyecta
RUN sed -i 's/80/${PORT}/g' /etc/apache2/ports.conf /etc/apache2/sites-available/000-default.conf

# Variables de entorno por defecto para producción
ENV APP_ENV=production
ENV APP_DEBUG=false
ENV LOG_CHANNEL=stderr

# Exponer el puerto (Hostless usa la variable PORT, pero esto es referencial)
EXPOSE 80

# Comando de inicio: ejecuta migraciones y arranca Apache
CMD ["sh", "-c", "php artisan config:cache && php artisan route:cache && php artisan view:cache && php artisan migrate --force && apache2-foreground"]