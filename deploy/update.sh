#!/usr/bin/env bash
# Updates Mizarel on the server to the latest commit of its branch.
# Run as root: bash /var/www/mizarel/deploy/update.sh
# Composer runs as root (it may need root's access to the repository), artisan
# runs as the web user, so nothing in storage or bootstrap/cache ends up owned by root.
set -euo pipefail

APP="${MIZAREL_APP:-/var/www/mizarel}"
WEB_USER="${MIZAREL_WEB_USER:-www-data}"
cd "$APP"

# Composer asks for confirmation when it runs as root: answer it here.
export COMPOSER_ALLOW_SUPERUSER=1

# The code belongs to the web user and git runs as root: git refuses such a
# repository unless told it is safe. Said here, for this folder and these
# commands only, without touching the global git configuration of the server.
git_app() { git -c safe.directory="$APP" "$@"; }

git_app pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction

# The Vue frontend is built here, with the node of the server.
npm ci --no-audit --no-fund
npm run build

chown -R "$WEB_USER":"$WEB_USER" "$APP"

as_web() { runuser -u "$WEB_USER" -- "$@"; }
as_web php artisan migrate --force
as_web php artisan config:cache
as_web php artisan route:cache
as_web php artisan view:cache

echo "Mizarel aggiornato a $(git_app log --oneline -1)"
