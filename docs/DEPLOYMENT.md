# Deploying on an Ubuntu server

Install the packages (PHP 8.4+ from the `ppa:ondrej/php` repository if your release has an older one):

```bash
sudo apt install nginx mysql-server supervisor poppler-utils tesseract-ocr tesseract-ocr-urd libreoffice-writer \
  php8.4-{fpm,cli,mysql,mbstring,xml,zip,gd,intl,curl,bcmath} composer nodejs npm certbot python3-certbot-nginx
```

Put the project in `/var/www/cv-screening`, then:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build
cp .env.example .env && php artisan key:generate
# Edit .env: APP_ENV=production, APP_DEBUG=false, APP_URL=https://..., SESSION_SECURE_COOKIE=true,
# a database user that is not root, real MAIL_ settings, and plain program names (pdftotext, pdftoppm, tesseract, soffice)
php artisan migrate --seed --force
php artisan optimize
sudo chown -R www-data:www-data storage bootstrap/cache
```

**Nginx**, `/etc/nginx/sites-available/cv-screening`. Only `public` is served; CVs are in `storage/app/private`.

```nginx
server {
    listen 80;
    server_name cv.example.com;
    root /var/www/cv-screening/public;
    index index.php;
    client_max_body_size 25M;   # large files arrive in 4 MB pieces

    location / { try_files $uri $uri/ /index.php?$query_string; }
    location ~ ^/index\.php(/|$) {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 180;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

In the PHP-FPM `php.ini`, set `upload_max_filesize=20M`, `post_max_size=25M` and `memory_limit=512M`.

**SSL:** `sudo certbot --nginx -d cv.example.com`

**Supervisor**, `/etc/supervisor/conf.d/cv-screening.conf`, then `sudo supervisorctl reread && sudo supervisorctl update`:

```ini
[program:cv-screening]
command=php /var/www/cv-screening/artisan queue:work --timeout=1800 --max-time=3600
process_name=%(program_name)s_%(process_num)02d
numprocs=2
user=www-data
autostart=true
autorestart=true
stopwaitsecs=1810
stdout_logfile=/var/log/cv-screening-worker.log
redirect_stderr=true
```

**Cron**, `sudo crontab -u www-data -e`:

```
* * * * * cd /var/www/cv-screening && php artisan schedule:run >> /dev/null 2>&1
```

**Daily backup** of the database and CV files, `/etc/cron.daily/cv-screening-backup` (make it executable, and copy the results to another server). Put the database login in `/root/.my.cnf`:

```bash
#!/bin/bash
set -euo pipefail
umask 077
dir=/var/backups/cv-screening; mkdir -p "$dir"; day=$(date +%F)
mysqldump --single-transaction cv_screening | gzip > "$dir/db-$day.sql.gz"
tar -czf "$dir/files-$day.tar.gz" -C /var/www/cv-screening storage/app/private/cvs .env
find "$dir" -type f -mtime +14 -delete
```

Deleted candidates remain in old backups until those expire, here after 14 days.

To update: `php artisan down`, get the new code, repeat the install, build, migrate and optimize steps, `php artisan queue:restart`, `php artisan up`.

Back to the [README](../README.md).
