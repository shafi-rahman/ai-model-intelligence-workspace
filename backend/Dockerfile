# AMIW backend — Laravel 13 / PHP 8.4 (dev image).
FROM php:8.4-cli

# System deps + PHP extensions: pdo_pgsql (Postgres), redis, zip, intl,
# pcntl (required by Reverb for signal handling).
RUN apt-get update && apt-get install -y \
        git unzip libpq-dev libzip-dev libicu-dev \
    && docker-php-ext-install pdo_pgsql pgsql zip intl pcntl \
    && pecl install redis && docker-php-ext-enable redis \
    && rm -rf /var/lib/apt/lists/*

# Composer from the official image.
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
COPY . .

RUN composer install --no-interaction --prefer-dist --no-progress || true

EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
