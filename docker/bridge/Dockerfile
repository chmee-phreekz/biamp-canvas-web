FROM php:8.3-cli

RUN docker-php-ext-install pcntl

WORKDIR /app
COPY bridge/ /app/
COPY tools/ /app/tools/

EXPOSE 8081
CMD ["php", "/app/server.php"]
