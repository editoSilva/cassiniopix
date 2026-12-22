#!/bin/bash
set -e
cd /var/www

# Instala dependências na primeira subida
if [ ! -f vendor/autoload.php ]; then
    echo ">> Instalando dependências do Composer..."
    composer install --no-interaction --prefer-dist --optimize-autoloader
fi

mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache
chown -R user:laravel storage bootstrap/cache || true

[ -L public/storage ] || [ -e public/storage ] || php artisan storage:link || true
php artisan optimize:clear || true

exec "$@"
