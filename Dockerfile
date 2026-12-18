# PHP + Apache image for the Events Calendar application
FROM php:8.3-apache

# Install the PHP extension required to connect to MySQL.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers expires deflate

# Apache serves the contents of the public/ directory.
COPY public/ /var/www/html/

# Use the project Apache rules (.htaccess).
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && chown -R www-data:www-data /var/www/html

EXPOSE 80

CMD ["apache2-foreground"]
