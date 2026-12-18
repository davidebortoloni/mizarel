# Mizarel in one container: PHP served by FrankenPHP, the SQLite database and
# the uploaded documents in /data (a volume, so updates never touch them).
# It runs as the unprivileged user `mizarel` (uid 10001) and listens on 8080.
#
#   docker compose up -d
#   docker compose exec mizarel php artisan mizarel:user you@example.com "Your Name" --role=admin

# The interface (Vue), built once.
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --no-audit --no-fund
COPY resources ./resources
COPY public ./public
RUN npm run build

# The PHP dependencies, without the development ones.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions pdo_sqlite zip intl opcache pcntl

# The user everything runs as, with a fixed id so the files in the volume keep
# their owner from one image to the next. As in FrankenPHP's "non-root" guide:
# it owns Caddy's folders (/config/caddy, /data/caddy) and, since the server
# listens on 8080, the binary does not need the capability to bind port 80
# (removed, so the container also starts with cap_drop: [ALL]).
# /data is made here, owned by the user: a new named volume takes its owner.
ARG MIZAREL_UID=10001
RUN groupadd --gid ${MIZAREL_UID} mizarel \
    && useradd --uid ${MIZAREL_UID} --gid mizarel --create-home --shell /usr/sbin/nologin mizarel \
    && (setcap -r /usr/local/bin/frankenphp 2>/dev/null || true) \
    && mkdir -p /data/caddy /config/caddy \
    && chown -R mizarel:mizarel /data /config/caddy

# The code belongs to root and the user can only read it; it writes only in
# storage/ and bootstrap/cache (logs, compiled views, config and route caches).
WORKDIR /app
COPY --from=vendor /app /app
COPY --from=assets /app/public/build /app/public/build
COPY deploy/docker/entrypoint.sh /usr/local/bin/mizarel-entrypoint
RUN chmod 755 /usr/local/bin/mizarel-entrypoint \
    && rm -f .env \
    && php artisan package:discover --ansi \
    && mkdir -p storage/app/private storage/app/public storage/framework/cache/data \
        storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R mizarel:mizarel storage bootstrap/cache

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/data/database.sqlite \
    MIZAREL_FILES_ROOT=/data/files \
    SESSION_DRIVER=database \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    SERVER_NAME=:8080

USER ${MIZAREL_UID}:${MIZAREL_UID}

VOLUME /data
EXPOSE 8080

ENTRYPOINT ["mizarel-entrypoint"]
CMD ["frankenphp", "php-server", "--root", "/app/public", "--listen", ":8080"]
