
FROM php:8.3-apache

RUN a2enmod rewrite

WORKDIR /var/www/html

COPY app/ /var/www/html/

RUN mkdir -p /var/www/html/data \
    && chown -R www-data:www-data /var/www/html/data \
    && chmod 750 /var/www/html/data

EXPOSE 80

CMD ["apache2-foreground"]
