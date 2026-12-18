# Mizarel on a server

This guide installs Mizarel on a Linux server with nginx, PHP-FPM and Let's Encrypt. If you would rather use Docker, see [Run it with Docker](../README.md#run-it-with-docker).

The examples use:
- `mizarel.example.com` as the name;
- `/var/www/mizarel` for the code;
- `/var/lib/mizarel` for the data;
- `www-data` as the web user (Debian and Ubuntu; on CentOS, Rocky and similar it is usually `nginx`).

If yours differ, change them in the commands and in the files of `deploy/`. The scripts `update.sh` and `repo-docs.sh` read `MIZAREL_APP`, `MIZAREL_DATA` and `MIZAREL_WEB_USER`.

Two choices shape the setup:
- **data lives outside the code**, in `/var/lib/mizarel`: the SQLite database and the uploaded files. An update never touches them;
- **Mizarel has its own PHP-FPM pool** (`deploy/php-fpm/mizarel.conf`), with an `open_basedir` that covers the code, the data and `/tmp`.

Commands run as root. The code belongs to root: the web user can write only in `storage/`, `bootstrap/cache/` and the data folder, and can read `.env`. Root runs `deploy/update.sh` and, every night, `deploy/repo-docs.sh`: if the web user could change them, a hole in the web application would become root. `artisan` runs as the web user, so nothing in `storage/` ends up owned by root.

You need PHP 8.3 or newer with `pdo_sqlite`, `mbstring`, `zip`, `fileinfo` and `intl`, Composer, Node 22 and nginx.

## First installation

**0. The name must already point to the server:**

```sh
getent hosts mizarel.example.com
```

**1. Code.** The Vue interface is built with Node:

```sh
cd /var/www && git clone https://github.com/davidebortoloni/mizarel.git mizarel
cd mizarel && composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund && npm run build
```

**2. Data folder.** If SELinux is on, the web user must be allowed to write there too:

```sh
mkdir -p /var/lib/mizarel/files && touch /var/lib/mizarel/database.sqlite
chown -R www-data:www-data /var/lib/mizarel && chmod 750 /var/lib/mizarel
if [ "$(getenforce 2>/dev/null)" = "Enforcing" ]; then semanage fcontext -a -t httpd_sys_rw_content_t "/var/lib/mizarel(/.*)?" && restorecon -Rv /var/lib/mizarel; fi
```

**3. Configuration.** Set `APP_URL` in `.env` and, for the backup, the keys of your S3 storage (`STORAGE_KEY`, `STORAGE_SECRET`, `STORAGE_BUCKET` and, if it is not AWS, `STORAGE_ENDPOINT`):

```sh
cd /var/www/mizarel
cp deploy/env.production .env && nano .env
chown -R root:root /var/www/mizarel && chown -R www-data:www-data storage bootstrap/cache
chown root:www-data .env && chmod 660 .env
runuser -u www-data -- php artisan key:generate --force
chmod 640 .env
runuser -u www-data -- php artisan migrate --force
runuser -u www-data -- php artisan config:cache && runuser -u www-data -- php artisan route:cache && runuser -u www-data -- php artisan view:cache
```

**4. PHP-FPM pool.** On Debian and Ubuntu pools live in `/etc/php/<version>/fpm/pool.d/`, on CentOS and similar in `/etc/php-fpm.d/`:

```sh
cp deploy/php-fpm/mizarel.conf /etc/php/8.3/fpm/pool.d/mizarel.conf && php-fpm8.3 -t && systemctl reload php8.3-fpm
```

**5. nginx and certificate.** First only port 80, then the certificate, then HTTPS:

```sh
mkdir -p /var/www/letsencrypt
cp deploy/nginx/mizarel-http.conf /etc/nginx/conf.d/mizarel.conf && nginx -t && systemctl reload nginx
certbot certonly --webroot -w /var/www/letsencrypt -d mizarel.example.com --cert-name mizarel --deploy-hook "systemctl reload nginx"
cp deploy/nginx/mizarel.conf /etc/nginx/conf.d/mizarel.conf && nginx -t && systemctl reload nginx
```

**6. Scheduler**, which runs the nightly backup (and, if configured, the mirror of the repositories):

```sh
cp deploy/cron.d/mizarel /etc/cron.d/mizarel && chmod 644 /etc/cron.d/mizarel
```

**7. First admin.** The command prints a temporary password; everyone else is invited from the People page:

```sh
runuser -u www-data -- php artisan mizarel:user you@example.com "Your Name" --role=admin
```

**8. Try the backup.** It should answer «Backup mizarel-…zip»:

```sh
runuser -u www-data -- php artisan mizarel:backup
```

## Updates

```sh
bash /var/www/mizarel/deploy/update.sh
```

What changed in each version, and whether it needs anything by hand, is in the [releases](https://github.com/davidebortoloni/mizarel/releases).

The script pulls the branch the server is on, then runs `composer install`, the build of the interface (`npm ci` and `npm run build`), the migrations and the caches. The database and the files in `/var/lib/mizarel` are not touched.

## Documentation from your repositories

Every night at 2:30 `deploy/repo-docs.sh` fetches the team's repositories into `/var/lib/mizarel/repos` and imports their documentation (Markdown, text, PDF, Word). The list of repositories, the branch to read and the Mizarel scope are in `config/mizarel.php`, under `repository_docs`. If the list is empty the script does nothing.

The script is light on purpose: every repository is a partial clone (`--filter=blob:none`), so it fetches the history of the commits and the list of files, never the content of the code, and then only the documentation files. In Mizarel these documents can be read and searched but not changed: they are changed in the repository and arrive by themselves the next night. A file removed from the repository goes to the archive. A file that seems to contain a password or a key is not imported and shows up in the log.

The script runs as root, which must be able to read the repositories (for example with a read-only deploy key); the web user does not need to. Log: `/var/log/mizarel-repo-docs.log`. The first run can be started by hand:

```sh
bash /var/www/mizarel/deploy/repo-docs.sh
```

## Backup and restore

Every night at 03:15 `mizarel:backup` copies a zip with `database.sqlite` and `files/` to the S3 storage, in the private folder set by `MIZAREL_BACKUP_PREFIX`. The last 30 copies are kept.

The zip holds password hashes, key hashes and sessions: set `MIZAREL_BACKUP_PASSWORD` in `.env` and every file in it is encrypted with AES-256 (without it the command warns that the backup is not encrypted). Keep the password somewhere other than the server: without it the backups cannot be opened.

To restore:
1. Download the zip. If it is encrypted, open it with `7z x mizarel-….zip` (package `7zip` or `p7zip-full`), which asks for the password; `unzip` cannot open AES zips.
2. Put `database.sqlite` in `/var/lib/mizarel/`.
3. Put the content of `files/` in `/var/lib/mizarel/files/`.
4. Run `chown -R www-data:www-data /var/lib/mizarel`.

With Docker the same files go in `/data` of the `mizarel-data` volume (for example with `docker compose cp`), and then belong to uid 10001: `docker compose run --rm --user root --entrypoint chown mizarel -R 10001:10001 /data`.
