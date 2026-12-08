ARG PHP_VERSION=8.5.13

FROM php:${PHP_VERSION}-cli-bookworm

ARG PHP_VERSION=8.5.13

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libonig-dev libzip-dev \
    && docker-php-ext-install -j$(nproc) mbstring zip \
    && if [ "$PHP_VERSION" = "8.5.13" ]; then \
        apt-get install -y --no-install-recommends $PHPIZE_DEPS \
        && pecl install pcov \
        && docker-php-ext-enable pcov \
        && apt-get purge -y --auto-remove $PHPIZE_DEPS; \
    fi \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_HOME=/tmp/composer
WORKDIR /app
