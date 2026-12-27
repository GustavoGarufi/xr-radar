FROM php:8.4.16-cli-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        git unzip libpq-dev libzip-dev libicu-dev libpng-dev \
    && docker-php-ext-install pdo_pgsql pcntl intl zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.8.12 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY laravel/composer.json laravel/composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

COPY laravel/package.json laravel/package-lock.json ./
RUN curl -fsSL https://deb.nodesource.com/setup_22.x | bash - \
    && apt-get install -y --no-install-recommends nodejs \
    && npm ci \
    && rm -rf /var/lib/apt/lists/*

COPY laravel/ ./
COPY laravel/docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh \
    && composer dump-autoload --optimize \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && npm run build

EXPOSE 8000

ENTRYPOINT ["/entrypoint.sh"]
CMD ["sh", "-c", "cd public && php -S 0.0.0.0:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php"]
