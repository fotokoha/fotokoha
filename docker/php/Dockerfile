# Development and CI-like environment. Not used in production:
# Fotokoha is deployed as a ZIP onto plain PHP webspace.
ARG PHP_VERSION=8.2
FROM php:${PHP_VERSION}-cli-alpine

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl pdo_mysql gd imagick zip opcache pcov \
    && apk add --no-cache git unzip

# For bin/build-release.sh.
RUN apk add --no-cache zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    HOME=/tmp

# The container runs as the developer's user (see compose.yaml).
RUN mkdir -p /tmp/composer && chmod 1777 /tmp/composer

WORKDIR /app
