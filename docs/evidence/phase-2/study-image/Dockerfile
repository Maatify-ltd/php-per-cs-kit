# Study image: an exact qualified PHP patch (the PHP_VERSION build argument) plus git, unzip, jq and the extensions that
# the representative consumers need beyond the stock image (the stock 8.6.0 image has no mbstring). No ignore-platform
# switch is needed with it.
ARG PHP_VERSION
FROM php:${PHP_VERSION}-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip jq libonig-dev && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo_mysql \
    && (php -m | grep -qx mbstring || docker-php-ext-install mbstring)
