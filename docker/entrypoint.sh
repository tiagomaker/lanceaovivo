#!/bin/sh
set -e
cd /app

role="${1:-web}"

case "$role" in
  web)
    mkdir -p /data

    # Keep one APP_KEY for the life of the volume unless one is passed in.
    if [ -z "$APP_KEY" ]; then
      if [ ! -s /data/app.key ]; then
        php -r 'echo "base64:".base64_encode(random_bytes(32));' > /data/app.key
      fi
      APP_KEY="$(cat /data/app.key)"
      export APP_KEY
    fi

    fresh=0
    if [ ! -f "$DB_DATABASE" ]; then
      touch "$DB_DATABASE"
      fresh=1
    fi

    php artisan migrate --force --no-interaction
    if [ "$fresh" = 1 ]; then
      echo "Banco novo: carregando times, jogos e o usuario admin..."
      php artisan db:seed --force --no-interaction
    fi

    # Uploaded files (team crests) live on the volume so they survive rebuilds.
    mkdir -p /data/public
    if [ ! -L storage/app/public ]; then
      rm -rf storage/app/public
      ln -s /data/public storage/app/public
    fi
    php artisan storage:link --force --no-interaction

    php artisan optimize --no-interaction

    exec frankenphp php-server --root /app/public --listen :8000
    ;;
  reverb)
    exec php artisan reverb:start --host=0.0.0.0 --port=8090
    ;;
  *)
    exec "$@"
    ;;
esac
