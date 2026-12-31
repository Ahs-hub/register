
FROM php:8.3-apache

# Enable Apache rewrite module
RUN a2enmod rewrite

# Install PostgreSQL PHP extensions
RUN apt-get update && apt-get install -y \
    libpq-dev \
    && docker-php-ext-install pdo_pgsql pgsql \
    && rm -rf /var/lib/apt/lists/*

# Set application directory
WORKDIR /var/www/html

# Copy application files
COPY app/ /var/www/html/
COPY migrations/ /var/www/migrations/
COPY seeds/ /var/www/seeds/
COPY scripts/ /var/www/scripts/

# Set permissions
RUN chown -R www-data:www-data /var/www/html \
    && chmod -R 755 /var/www/html

# Expose Apache port
EXPOSE 80

# Start Apache
CMD ["apache2-foreground"]
