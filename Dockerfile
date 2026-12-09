# ADYPU Research Approval & Audit System — PHP 8.3 + Apache
FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && a2enmod headers
COPY . /var/www/html/
RUN mkdir -p /var/www/html/data /var/www/html/uploads \
 && chown -R www-data:www-data /var/www/html/data /var/www/html/uploads
# Render / other PaaS provide $PORT; Apache listens on it.
CMD ["bash", "-c", "sed -i \"s/Listen 80/Listen ${PORT:-80}/\" /etc/apache2/ports.conf && sed -i \"s/:80>/:${PORT:-80}>/\" /etc/apache2/sites-enabled/000-default.conf && apache2-foreground"]
