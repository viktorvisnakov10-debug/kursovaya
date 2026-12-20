FROM php:8.4-apache
RUN docker-php-ext-install pdo_mysql && echo 'display_errors=Off' > /usr/local/etc/php/conf.d/prod.ini
COPY public/ /var/www/html/
COPY data/ /var/www/data/
COPY *.php /var/www/
EXPOSE 8080
CMD ["sh","-c","sed -i \"s/^Listen 80$/Listen ${PORT:-8080}/\" /etc/apache2/ports.conf && sed -i \"s/:80> /:${PORT:-8080}> /;s/:80>$/:${PORT:-8080}>/\" /etc/apache2/sites-available/000-default.conf && php /var/www/db.php && exec apache2-foreground"]

