# syntax=docker/dockerfile:1.7

# Runtime base: FrankenPHP (Caddy + PHP 8.4) serves the app; the same image runs Reverb.
FROM dunglas/frankenphp:1-php8.4-bookworm AS base
RUN install-php-extensions pcntl intl zip bcmath opcache gd
WORKDIR /app

# PHP dependencies (no dev packages).
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# Front-end build. The Wayfinder Vite plugin calls `php artisan`, so this stage has PHP and Node.
FROM base AS assets
COPY --from=node:22-bookworm-slim /usr/local/bin/node /usr/local/bin/node
COPY --from=node:22-bookworm-slim /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s ../lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY package.json package-lock.json .npmrc ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /app /app
# The browser talks to Reverb through the published port, so these are baked into the bundle.
ARG VITE_APP_NAME="Lance ao Vivo"
ARG VITE_REVERB_APP_KEY=lanceaovivo-key
ARG VITE_REVERB_HOST=localhost
ARG VITE_REVERB_PORT=8090
ARG VITE_REVERB_SCHEME=http
ENV VITE_APP_NAME=$VITE_APP_NAME \
    VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY \
    VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT \
    VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME
RUN npm run build

# Final image.
FROM base AS app
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/data/database.sqlite
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY docker/entrypoint.sh /usr/local/bin/lance-entrypoint
RUN chmod +x /usr/local/bin/lance-entrypoint \
    && mkdir -p /data storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && php artisan package:discover --ansi
VOLUME /data
EXPOSE 8000 8090
ENTRYPOINT ["lance-entrypoint"]
CMD ["web"]
