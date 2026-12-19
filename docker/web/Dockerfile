FROM php:8.3-apache

# WebSocket-Weiterleitung /ws -> Brücke
RUN a2enmod proxy proxy_http proxy_wstunnel headers \
 && mkdir -p /var/www/data && chown www-data:www-data /var/www/data

COPY docker/web/tesira.conf /etc/apache2/conf-enabled/tesira.conf
COPY web/public/ /var/www/html/

EXPOSE 80
