# Liquidity Buddy web image: PHP 8.3 + Apache, document root = public/
# Built and started by docker-compose.yml (see DOCKER_SETUP.md).
FROM php:8.3-apache

# PHP extensions the app needs (composer.json: intl, mbstring, mysqli, curl, json)
RUN apt-get update \
 && apt-get install -y --no-install-recommends libicu-dev libonig-dev libcurl4-openssl-dev libzip-dev unzip git \
 && docker-php-ext-install intl mbstring mysqli curl zip \
 && rm -rf /var/lib/apt/lists/*

# Apache: serve public/, allow its .htaccess (CodeIgniter rewrites)
ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
RUN sed -ri 's!/var/www/html!${APACHE_DOCUMENT_ROOT}!g' /etc/apache2/sites-available/*.conf \
 && sed -ri 's!AllowOverride None!AllowOverride All!g' /etc/apache2/apache2.conf \
 && a2enmod rewrite headers

# Timezone matches app/Config/App.php ($appTimezone = 'Asia/Colombo')
RUN echo "date.timezone=Asia/Colombo" > /usr/local/etc/php/conf.d/timezone.ini

COPY --from=composer:2.8 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dependencies first so code changes don't reinstall them
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --no-dev --optimize \
 && mkdir -p writable/cache writable/logs writable/session writable/uploads writable/debugbar writable/backups \
 && chown -R www-data:www-data writable

EXPOSE 80
