# Mizarel su un server

Questa guida installa Mizarel su un server Linux con nginx, PHP-FPM e Let's Encrypt. Gli esempi usano:
- `mizarel.example.com` come nome;
- `/var/www/mizarel` per il codice;
- `/var/lib/mizarel` per i dati;
- `www-data` come utente web (Debian e Ubuntu; su CentOS, Rocky e simili di solito è `nginx`).

Se i tuoi sono diversi, cambiali nei comandi e nei file di `deploy/`. Gli script `update.sh` e `repo-docs.sh` leggono `MIZAREL_APP`, `MIZAREL_DATA` e `MIZAREL_WEB_USER`.

Due scelte di fondo:
- **i dati stanno fuori dal codice**, in `/var/lib/mizarel`: il database SQLite e i file dei documenti. Un aggiornamento non li tocca mai;
- **Mizarel ha un pool PHP-FPM suo** (`deploy/php-fpm/mizarel.conf`), con un `open_basedir` che copre il codice, i dati e `/tmp`.

I comandi si lanciano come root. `artisan` invece si lancia come utente web, così nessun file finisce di proprietà di root.

## Prima installazione

**0. Il nome deve già puntare al server:**

```sh
getent hosts mizarel.example.com
```

**1. Codice.** Il frontend in Vue si compila con Node:

```sh
cd /var/www && git clone <indirizzo del repository> mizarel
cd mizarel && composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund && npm run build
```

**2. Cartella dei dati.** Se SELinux è attivo, va anche detto che l'utente web può scriverci:

```sh
mkdir -p /var/lib/mizarel/files && touch /var/lib/mizarel/database.sqlite
chown -R www-data:www-data /var/lib/mizarel && chmod 750 /var/lib/mizarel
if [ "$(getenforce 2>/dev/null)" = "Enforcing" ]; then semanage fcontext -a -t httpd_sys_rw_content_t "/var/lib/mizarel(/.*)?" && restorecon -Rv /var/lib/mizarel; fi
```

**3. Configurazione.** In `.env` vanno `APP_URL` e, per il backup, le chiavi dello storage S3 (`STORAGE_KEY`, `STORAGE_SECRET`, `STORAGE_BUCKET` e, se non è AWS, `STORAGE_ENDPOINT`):

```sh
cd /var/www/mizarel
cp deploy/env.production .env && nano .env
chown -R www-data:www-data /var/www/mizarel && chmod 640 .env
runuser -u www-data -- php artisan key:generate --force
runuser -u www-data -- php artisan migrate --force
runuser -u www-data -- php artisan config:cache && runuser -u www-data -- php artisan route:cache && runuser -u www-data -- php artisan view:cache
```

**4. Pool PHP-FPM.** Su Debian e Ubuntu i pool stanno in `/etc/php/<versione>/fpm/pool.d/`, su CentOS e simili in `/etc/php-fpm.d/`:

```sh
cp deploy/php-fpm/mizarel.conf /etc/php/8.3/fpm/pool.d/mizarel.conf && php-fpm8.3 -t && systemctl reload php8.3-fpm
```

**5. Nginx e certificato.** Prima si attiva solo la porta 80, poi si chiede il certificato, poi si attiva HTTPS:

```sh
mkdir -p /var/www/letsencrypt
cp deploy/nginx/mizarel-http.conf /etc/nginx/conf.d/mizarel.conf && nginx -t && systemctl reload nginx
certbot certonly --webroot -w /var/www/letsencrypt -d mizarel.example.com --cert-name mizarel --deploy-hook "systemctl reload nginx"
cp deploy/nginx/mizarel.conf /etc/nginx/conf.d/mizarel.conf && nginx -t && systemctl reload nginx
```

**6. Scheduler**, che fa girare il backup di notte (e, se configurato, lo specchio dei repository):

```sh
cp deploy/cron.d/mizarel /etc/cron.d/mizarel && chmod 644 /etc/cron.d/mizarel
```

**7. Primo admin.** Il comando stampa una password temporanea; gli altri si invitano dalla pagina Persone:

```sh
runuser -u www-data -- php artisan mizarel:user nome.cognome@example.com "Nome Cognome" --role=admin
```

**8. Prova del backup.** Deve rispondere «Backup mizarel-…zip»:

```sh
runuser -u www-data -- php artisan mizarel:backup
```

## Aggiornamenti

```sh
bash /var/www/mizarel/deploy/update.sh
```

Lo script aggiorna il branch su cui è il server, poi fa `composer install`, la build del frontend (`npm ci` e `npm run build`), le migration e le cache. Il database e i documenti in `/var/lib/mizarel` non vengono toccati.

## Documentazione dei repository

Ogni notte alle 2:30 `deploy/repo-docs.sh` scarica i repository del team in `/var/lib/mizarel/repos` e ne importa la documentazione (Markdown, testo, PDF, Word). L'elenco dei repository, il branch da leggere e l'ambito di Mizarel stanno in `config/mizarel.php`, alla voce `repository_docs`. Se l'elenco è vuoto, lo script non fa niente.

Lo script è leggero: ogni repository è un clone parziale (`--filter=blob:none`), quindi scarica la storia dei commit e l'elenco dei file, mai il contenuto del codice. Dei file prende solo quelli di documentazione. In Mizarel questi documenti si leggono e si cercano ma non si modificano: si cambiano nel repository e la notte dopo arrivano da soli. Un file tolto dal repository finisce in archivio. Un file che sembra contenere una password o una chiave non viene importato e compare nel registro.

Lo script gira come root, che deve poter leggere i repository (per esempio con una chiave di deploy in sola lettura); l'utente web non ne ha bisogno. Registro: `/var/log/mizarel-repo-docs.log`. Il primo giro si può lanciare a mano:

```sh
bash /var/www/mizarel/deploy/repo-docs.sh
```

## Backup e ripristino

Ogni notte alle 03:15 `mizarel:backup` copia nello storage S3, nella cartella privata indicata da `MIZAREL_BACKUP_PREFIX`, uno zip con `database.sqlite` e `files/`. Restano le ultime 30 copie.

Per ripristinare:
1. Si scarica lo zip.
2. `database.sqlite` va in `/var/lib/mizarel/`.
3. Il contenuto di `files/` va in `/var/lib/mizarel/files/`.
4. Si lancia `chown -R www-data:www-data /var/lib/mizarel`.
