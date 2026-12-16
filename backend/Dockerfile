FROM php:8.5.4-cli-alpine3.22

RUN apk add --no-cache git unzip libzip-dev oniguruma-dev icu-dev \
    && docker-php-ext-install pdo_mysql mbstring bcmath intl zip

COPY --from=composer:2.9.5 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
