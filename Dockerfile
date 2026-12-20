FROM composer:2 AS dependencies
WORKDIR /srv/app
COPY composer.json composer.lock ./
RUN composer install --no-interaction --no-plugins --no-scripts --prefer-dist --no-progress

FROM php:8.4-cli
WORKDIR /srv/app
RUN docker-php-ext-install pdo_mysql
COPY --from=dependencies /usr/bin/composer /usr/local/bin/composer
COPY --from=dependencies /srv/app/vendor ./vendor
COPY --chown=root:www-data . .
RUN chmod -R g+rX app bootstrap config database lang public resources routes tests artisan composer.json composer.lock phpunit.xml
RUN mkdir -p bootstrap/cache storage/app/private storage/app/public \
        storage/framework/cache/data storage/framework/sessions \
        storage/framework/views storage/framework/testing storage/logs \
    && COMPOSER_ALLOW_SUPERUSER=1 composer dump-autoload --no-plugins --no-scripts --optimize \
    && composer check-platform-reqs --no-plugins \
    && chown -R www-data:www-data bootstrap/cache storage
# Laravel artisan serve needs PCNTL to forward SIGTERM to its PHP server.
RUN docker-php-ext-install pcntl
USER www-data
ENV HOME=/tmp
EXPOSE 8000
CMD ["php","artisan","serve","--host=0.0.0.0","--port=8000","--tries=1","--no-reload"]
