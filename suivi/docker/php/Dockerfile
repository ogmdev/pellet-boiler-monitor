FROM dunglas/frankenphp:1.14-php8.5-trixie AS dev

RUN install-php-extensions intl zip pdo_sqlite opcache

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

ENV SERVER_NAME=:80

FROM dev AS prod

ENV APP_ENV=prod

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN rm -rf data var .env.local \
    && mkdir -p data var \
    && composer dump-autoload --no-dev --classmap-authoritative \
    && composer dump-env prod \
    && php bin/console importmap:install \
    && php bin/console asset-map:compile \
    && php bin/console cache:warmup \
    && chown -R www-data:www-data data var
