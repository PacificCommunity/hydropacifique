#!/bin/sh
set -e
cd /var/www/html

# Install PHP dependencies on first start (vendor/ lives in the bind-mounted app folder)
if [ ! -f vendor/autoload.php ]; then
    echo "[hp] vendor/ missing - running composer install"
    composer install --no-dev --no-interaction --prefer-dist
fi

# Writable runtime folders
for d in data/uploads data/uploads/files data/export data/corrections data/photos_station \
         data/photos_station/access data/pdf data/txt tmp/mpdf; do
    mkdir -p "$d"
done
chown -R www-data:www-data data tmp 2>/dev/null || true
chmod -R ug+rwX data tmp 2>/dev/null || true

exec docker-php-entrypoint "$@"
