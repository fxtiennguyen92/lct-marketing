#!/usr/bin/env bash
# Cài đặt VPS IONOS (Ubuntu 24.04) cho LicorMarketing (LiMar). Chạy MỘT LẦN bằng root:
#   sudo DOMAIN=dashboard.lct.vn EMAIL=admin@lct.vn DB_PASSWORD='mat-khau-manh' bash server-setup.sh
#
# Cài: Nginx, PHP 8.3-FPM, MySQL 8, Supervisor (queue worker), cron (scheduler), Certbot (SSL), UFW.
set -euo pipefail

: "${DOMAIN:?Thiếu DOMAIN}"
: "${EMAIL:?Thiếu EMAIL (dùng cho chứng chỉ SSL)}"
: "${DB_PASSWORD:?Thiếu DB_PASSWORD}"
APP_PATH="${APP_PATH:-/var/www/lct-marketing}"
DEPLOY_USER="${DEPLOY_USER:-deploy}"
DB_NAME="${DB_NAME:-lct_marketing}"
DB_USER="${DB_USER:-lct}"

export DEBIAN_FRONTEND=noninteractive
apt-get update
apt-get install -y software-properties-common curl unzip git ufw
add-apt-repository -y ppa:ondrej/php
apt-get update
apt-get install -y nginx mysql-server supervisor certbot python3-certbot-nginx \
    php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip php8.3-intl php8.3-bcmath php8.3-opcache

# --- User deploy (GitHub Actions đăng nhập bằng user này) ---
id "$DEPLOY_USER" >/dev/null 2>&1 || adduser --disabled-password --gecos "" "$DEPLOY_USER"
usermod -aG www-data "$DEPLOY_USER"
mkdir -p "/home/$DEPLOY_USER/.ssh" && chmod 700 "/home/$DEPLOY_USER/.ssh"
touch "/home/$DEPLOY_USER/.ssh/authorized_keys" && chmod 600 "/home/$DEPLOY_USER/.ssh/authorized_keys"
chown -R "$DEPLOY_USER:$DEPLOY_USER" "/home/$DEPLOY_USER/.ssh"
# Chỉ cho phép đúng một lệnh sudo: reload PHP-FPM
echo "$DEPLOY_USER ALL=(root) NOPASSWD: /usr/bin/systemctl reload php8.3-fpm" > /etc/sudoers.d/lct-deploy
chmod 440 /etc/sudoers.d/lct-deploy

# --- Thư mục ứng dụng ---
mkdir -p "$APP_PATH"/{releases,shared/storage/{app/public,framework/{cache/data,sessions,views},logs}}
touch "$APP_PATH/shared/.env"
chown -R "$DEPLOY_USER:www-data" "$APP_PATH"
chmod -R 775 "$APP_PATH/shared/storage"
chmod 640 "$APP_PATH/shared/.env"

# --- MySQL ---
mysql -e "CREATE DATABASE IF NOT EXISTS \`$DB_NAME\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -e "CREATE USER IF NOT EXISTS '$DB_USER'@'localhost' IDENTIFIED BY '$DB_PASSWORD';"
mysql -e "GRANT ALL PRIVILEGES ON \`$DB_NAME\`.* TO '$DB_USER'@'localhost'; FLUSH PRIVILEGES;"

# --- PHP-FPM chạy bằng user deploy để quyền ghi storage nhất quán ---
sed -i "s/^user = .*/user = $DEPLOY_USER/; s/^group = .*/group = www-data/" /etc/php/8.3/fpm/pool.d/www.conf
sed -i "s/^;\?opcache.validate_timestamps=.*/opcache.validate_timestamps=0/" /etc/php/8.3/fpm/php.ini
systemctl restart php8.3-fpm

# --- Nginx ---
cat > /etc/nginx/sites-available/lct-marketing <<NGINX
server {
    listen 80;
    server_name $DOMAIN;
    root $APP_PATH/current/public;
    index index.php;
    client_max_body_size 20m;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }
    location ~ \.php\$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT \$realpath_root;
        include fastcgi_params;
    }
    location /build/ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
    location ~ /\.(?!well-known) { deny all; }
}
NGINX
ln -sfn /etc/nginx/sites-available/lct-marketing /etc/nginx/sites-enabled/lct-marketing
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx

# --- Queue worker ---
cat > /etc/supervisor/conf.d/lct-worker.conf <<SUP
[program:lct-worker]
command=php $APP_PATH/current/artisan queue:work --sleep=3 --tries=2 --max-time=3600 --timeout=1800
user=$DEPLOY_USER
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=1800
redirect_stderr=true
stdout_logfile=$APP_PATH/shared/storage/logs/worker.log
SUP
supervisorctl reread && supervisorctl update

# --- Scheduler ---
echo "* * * * * $DEPLOY_USER cd $APP_PATH/current && php artisan schedule:run >> /dev/null 2>&1" > /etc/cron.d/lct-scheduler

# --- Backup MySQL hằng ngày, giữ 14 bản ---
mkdir -p /var/backups/lct
cat > /etc/cron.d/lct-backup <<CRON
30 3 * * * root mysqldump --single-transaction $DB_NAME | gzip > /var/backups/lct/db-\$(date +\%F).sql.gz && find /var/backups/lct -name 'db-*.sql.gz' -mtime +14 -delete
CRON

# --- Firewall + SSL ---
ufw allow OpenSSH && ufw allow 'Nginx Full' && ufw --force enable
certbot --nginx -d "$DOMAIN" -m "$EMAIL" --agree-tos --non-interactive --redirect || echo "!! Chưa cấp được SSL: kiểm tra DNS của $DOMAIN rồi chạy lại certbot."

cat <<DONE

Xong. Việc còn lại:
 1. Dán public key của GitHub Actions vào /home/$DEPLOY_USER/.ssh/authorized_keys
 2. Điền $APP_PATH/shared/.env (xem .env.example), gồm:
      APP_ENV=production  APP_DEBUG=false  APP_URL=https://$DOMAIN
      DB_DATABASE=$DB_NAME  DB_USERNAME=$DB_USER  DB_PASSWORD=<mật khẩu vừa đặt>
      APP_KEY=   (tạo bằng: php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;")
 3. Merge vào main → GitHub Actions tự deploy.
 4. Sau lần deploy đầu: cd $APP_PATH/current && php artisan db:seed --force   (tạo admin + Công ty Demo)
DONE
