# Stands in for plain PHP webspace when trying a release ZIP: Apache with
# mod_php, .htaccess files honoured, and only the extensions of the base
# tier (no Imagick). Not used in production.
ARG PHP_VERSION=8.2
FROM php:${PHP_VERSION}-apache

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions intl pdo_mysql gd opcache \
    && a2enmod rewrite headers \
    && sed -ri 's!/var/www/html!/var/www/fotokoha/public!g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/fotokoha>\n    AllowOverride All\n</Directory>\n' > /etc/apache2/conf-available/fotokoha.conf \
    && a2enconf fotokoha

WORKDIR /var/www/fotokoha
