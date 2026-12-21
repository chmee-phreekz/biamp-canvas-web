# Tesira Web: Webseite (Apache + PHP) und Tesira-Brücke in einem Image.
FROM php:8.3-apache

RUN docker-php-ext-install pcntl \
 && a2enmod proxy proxy_http proxy_wstunnel headers

COPY VERSION /var/www/VERSION
COPY docker/apache-tesira.conf /etc/apache2/conf-enabled/tesira.conf
COPY docker/php-tesira.ini /usr/local/etc/php/conf.d/tesira.ini
COPY docker/entrypoint.sh /usr/local/bin/tesira-entrypoint
COPY bridge/ /var/www/bridge/
COPY tools/ /var/www/tools/
COPY web/lib/ /var/www/lib/
COPY web/public/ /var/www/html/

ENV DATA_DIR=/var/www/data
VOLUME ["/var/www/data"]
EXPOSE 80

LABEL org.opencontainers.image.source="https://github.com/chmee-phreekz/biamp-canvas-web" \
      org.opencontainers.image.title="Tesira Web" \
      org.opencontainers.image.description="Browser-Bedienoberfläche für Biamp Tesira"

ENTRYPOINT ["tesira-entrypoint"]
