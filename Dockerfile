FROM php:8.3-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends ca-certificates unzip \
    && docker-php-ext-install pdo_mysql opcache \
    && rm -rf /var/lib/apt/lists/* \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'upload_max_filesize=12M\npost_max_size=16M\nexpose_php=Off\n' > "$PHP_INI_DIR/conf.d/fieldsphere.ini" \
    && echo 'Listen ${PORT}' > /etc/apache2/ports.conf \
    && sed -i 's/MaxRequestWorkers .*/MaxRequestWorkers 6/' /etc/apache2/mods-available/mpm_prefork.conf

WORKDIR /var/www/html
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY . .
COPY deploy/apache.conf /etc/apache2/sites-available/000-default.conf
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && composer check-platform-reqs --no-dev \
    && chown -R www-data:www-data storage bootstrap/cache

ENV PORT=10000
EXPOSE 10000
CMD ["sh", "deploy/start.sh"]
