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

# Installs from before the code belonged to root have it owned by the web user, and git
# refuses such a repository unless told it is safe: said here, for this folder and these
# commands only. No hooks: root never runs a script it finds in .git.
git_app() { git -c safe.directory="$APP" -c core.hooksPath=/dev/null "$@"; }

git_app pull --ff-only
composer install --no-dev --optimize-autoloader --no-interaction

# The Vue frontend is built here, with the node of the server.
npm ci --no-audit --no-fund
npm run build

# The code belongs to root and the web user writes only where Laravel writes. Root runs scripts of
# this folder (this one, and deploy/repo-docs.sh every night): if the web user could change them,
# whoever took over the web user would become root.
chown -R root:root "$APP"
chown -R "$WEB_USER":"$WEB_USER" "$APP/storage" "$APP/bootstrap/cache"
if [ -f "$APP/.env" ]; then chown root:"$WEB_USER" "$APP/.env" && chmod 640 "$APP/.env"; fi

as_web() { runuser -u "$WEB_USER" -- "$@"; }
as_web php artisan migrate --force
as_web php artisan config:cache
as_web php artisan route:cache
as_web php artisan view:cache

echo "Mizarel updated to $(git_app log --oneline -1)"
