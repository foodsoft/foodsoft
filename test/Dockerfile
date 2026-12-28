ARG PHP_VERSION=8.1
FROM php:${PHP_VERSION}-apache
RUN docker-php-ext-install mysqli && a2enmod rewrite headers
COPY apache.conf /etc/apache2/sites-available/000-default.conf
