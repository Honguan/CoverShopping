FROM node:26-alpine@sha256:5f34ae846dc28d3666d2929d94301a3cf79ca946c36f467525ee869dfb171e33 AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY resources ./resources
COPY vite.config.js ./
RUN npm run build

FROM php:8.6-cli@sha256:a0db6ef9e38b73a8f87ea30c1797bbb7425f4213488c98d43a25d989916b0a50 AS dependencies

COPY --from=composer:2@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e /usr/bin/composer /usr/bin/composer
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libonig-dev libzip-dev \
    && docker-php-ext-install bcmath intl mbstring zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --prefer-dist --optimize-autoloader

FROM php:8.6-apache@sha256:2d32fba858407e43fb6693f2c90054dede2f4277c74380910c4482f4091491ac

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libonig-dev libzip-dev \
    && docker-php-ext-install bcmath intl mbstring pcntl pdo_mysql zip \
    && printf '%s\n' 'opcache.enable=1' 'opcache.validate_timestamps=0' 'opcache.memory_consumption=128' 'opcache.max_accelerated_files=10000' > /usr/local/etc/php/conf.d/zz-opcache.ini \
    && a2enmod rewrite \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' /etc/apache2/sites-available/*.conf \
    && sed -ri -e 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
    && printf '%s\n' 'ServerName localhost' '<Directory /var/www/html/public>' '    FallbackResource /index.php' '</Directory>' > /etc/apache2/conf-available/covershopping.conf \
    && a2enconf covershopping \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

COPY . ./
COPY --from=assets /app/public/build ./public/build
COPY --from=dependencies /app/vendor ./vendor
COPY docker/entrypoint.sh /usr/local/bin/covershopping-entrypoint

RUN rm -f bootstrap/cache/*.php \
    && mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/testing storage/framework/views storage/logs \
    && sed -i 's/\r$//' /usr/local/bin/covershopping-entrypoint \
    && chmod +x /usr/local/bin/covershopping-entrypoint \
    && chown -R www-data:www-data bootstrap/cache storage

ENTRYPOINT ["covershopping-entrypoint"]
CMD ["apache2-foreground"]
