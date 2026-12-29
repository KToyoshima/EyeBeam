FROM php:8.4-cli

RUN apt-get update \
    && apt-get install --yes --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY start-demo-shop.sh /usr/local/bin/start-demo-shop

ENV COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /eyebeam/demo-shop

CMD ["sh", "/usr/local/bin/start-demo-shop"]
