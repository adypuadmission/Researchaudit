# ADYPU Research Audit — PHP 8.3 + Apache
FROM php:8.3-apache
RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-install pdo_mysql \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && a2enmod headers \
 && printf "upload_max_filesize=10M\npost_max_size=12M\nmemory_limit=256M\nexpose_php=Off\ndate.timezone=Asia/Kolkata\n" > /usr/local/etc/php/conf.d/app.ini
COPY . /var/www/html/
RUN mkdir -p /var/www/html/data /var/www/html/uploads \
 && chown -R www-data:www-data /var/www/html/data /var/www/html/uploads
# Render (and other PaaS) give $PORT; Apache listens on it.
CMD ["bash", "-c", "sed -i \"s/Listen 80/Listen ${PORT:-80}/\" /etc/apache2/ports.conf && sed -i \"s/:80>/:${PORT:-80}>/\" /etc/apache2/sites-enabled/000-default.conf && apache2-foreground"]
