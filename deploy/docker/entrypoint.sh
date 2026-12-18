#!/bin/sh
# Prepares /data on the first start (database, documents, application key),
# runs the migrations, then starts what the container was asked to run.
# It runs as the unprivileged user of the image (uid 10001), not as root.
set -e

# What is created here (database, documents, caches) is not readable by others.
umask 027

# A volume made by an image older than the non-root one still belongs to root:
# say how to give it to this user once, instead of failing later on a write.
for path in /data /data/files /data/database.sqlite /data/app-key /data/caddy; do
    if [ -e "$path" ] && [ ! -w "$path" ]; then
        echo "mizarel: $path is not writable by uid $(id -u). If the volume was made by an older image (which ran as root), give it to this user once:" >&2
        echo "  docker compose run --rm --user root --entrypoint chown mizarel -R $(id -u):$(id -g) /data" >&2
        exit 1
    fi
done

mkdir -p /data/files
[ -f /data/database.sqlite ] || touch /data/database.sqlite

# The application key: from the environment, or made once and kept in the volume.
if [ -z "$APP_KEY" ]; then
    if [ ! -s /data/app-key ]; then
        # umask 077: the file is never readable by others, not even for an instant.
        (umask 077 && php -r 'echo "base64:".base64_encode(random_bytes(32));' > /data/app-key)
    fi
    APP_KEY="$(cat /data/app-key)"
    export APP_KEY
fi

# The scheduler container shares the volume: only the web container migrates.
if [ "${MIZAREL_SKIP_MIGRATIONS:-0}" != "1" ]; then
    php artisan migrate --force --no-interaction
fi

php artisan config:cache >/dev/null
php artisan route:cache >/dev/null
php artisan view:cache >/dev/null

exec "$@"
