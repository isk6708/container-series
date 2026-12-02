# syntax=docker/dockerfile:1
# Todo Lab — Laravel on PHP-FPM. nginx runs as a separate container
# (docker compose service "web" / a sidecar container in the Kubernetes pod).

############################ 1) PHP dependencies ############################
FROM php:8.4-cli-alpine AS vendor
RUN apk add --no-cache git unzip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app

# Install dependencies first: this layer is cached until composer.lock changes.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# Then the application code.
COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
             storage/logs bootstrap/cache \
 && composer dump-autoload --optimize --classmap-authoritative --no-dev

############################ 2) Runtime image ###############################
FROM php:8.4-fpm-alpine

# Version shown in the page footer; CI passes the git commit SHA.
ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION} \
    LOG_CHANNEL=stderr

RUN docker-php-ext-install pdo_mysql opcache

COPY docker/php/opcache.ini   /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/zz-todo.conf  /usr/local/etc/php-fpm.d/zz-todo.conf

WORKDIR /var/www/html
COPY --from=vendor --chown=www-data:www-data /app /var/www/html

COPY docker/entrypoint.sh /usr/local/bin/entrypoint
# Strip Windows line endings in case the file was edited on Windows.
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint && chmod +x /usr/local/bin/entrypoint

EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
