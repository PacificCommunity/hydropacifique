FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        libfreetype6-dev libjpeg62-turbo-dev libonig-dev libpng-dev \
        libzip-dev libicu-dev libcurl4-openssl-dev unzip git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" mysqli pdo_mysql mbstring gd zip intl curl calendar \
    && a2enmod rewrite headers expires \
    && sed -ri 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf \
    && { echo 'memory_limit=1024M'; echo 'upload_max_filesize=64M'; echo 'post_max_size=64M'; \
         echo 'max_execution_time=600'; echo 'date.timezone=Pacific/Fiji'; } \
         > /usr/local/etc/php/conf.d/hydropacifique.ini \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY docker/web-entrypoint.sh /usr/local/bin/web-entrypoint.sh
RUN chmod +x /usr/local/bin/web-entrypoint.sh

WORKDIR /var/www/html
EXPOSE 80
ENTRYPOINT ["web-entrypoint.sh"]
CMD ["apache2-foreground"]
