# Deployment checklist — AutoPay MVP

## 1. Chuẩn bị VPS

- [ ] Ubuntu 22.04 LTS, tối thiểu 2 vCPU / 2GB RAM / 20GB disk
- [ ] Mở port 80, 443
- [ ] Cài: `nginx`, `php8.3-fpm php8.3-mysql php8.3-redis php8.3-bcmath php8.3-mbstring php8.3-xml php8.3-curl php8.3-zip`, `mysql-server-8.0`, `redis-server`, `supervisor`, `composer`, `certbot`

## 2. Cấu hình DB + Redis

```sql
CREATE DATABASE autopay CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'autopay'@'localhost' IDENTIFIED BY '<strong_password>';
GRANT ALL PRIVILEGES ON autopay.* TO 'autopay'@'localhost';
```

- [ ] Redis bật, bind 127.0.0.1, đặt password trong `/etc/redis/redis.conf`

## 3. Deploy code

```bash
cd /var/www
git clone <repo> autopay
cd autopay
composer install --no-dev --optimize-autoloader
cp .env.example .env
# ... điền các biến production
php artisan key:generate
php artisan config:cache route:cache view:cache
php artisan migrate --force
chown -R www-data:www-data storage bootstrap/cache
```

Biến `.env` cần ý đối với production:

```env
APP_ENV=production
APP_DEBUG=false
APP_URL=https://pay.yourdomain.vn

DB_PASSWORD=<strong>
REDIS_PASSWORD=<strong>

CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

SEPAY_WEBHOOK_API_KEY=<secret from SePay dashboard>
SEPAY_WEBHOOK_IP_ALLOWLIST=1.2.3.4,5.6.7.8   # lấy từ SePay docs nếu có
```

## 4. Nginx

`/etc/nginx/sites-available/autopay.conf`:
```nginx
server {
    listen 80;
    server_name pay.yourdomain.vn;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name pay.yourdomain.vn;
    root /var/www/autopay/public;
    index index.php;

    ssl_certificate     /etc/letsencrypt/live/pay.yourdomain.vn/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/pay.yourdomain.vn/privkey.pem;
    add_header Strict-Transport-Security "max-age=63072000" always;

    # Rate limit webhook endpoint
    limit_req_zone $binary_remote_addr zone=webhook:10m rate=30r/s;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ ^/api/webhooks/ {
        limit_req zone=webhook burst=60 nodelay;
        try_files $uri /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }
}
```

- [ ] `certbot --nginx -d pay.yourdomain.vn`
- [ ] `nginx -t && systemctl reload nginx`

## 5. Queue worker + scheduler (Supervisor)

`/etc/supervisor/conf.d/autopay.conf`:
```ini
[program:autopay-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/autopay/artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/autopay/storage/logs/worker.log

[program:autopay-scheduler]
command=php /var/www/autopay/artisan schedule:work
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/autopay/storage/logs/scheduler.log
```

- [ ] `supervisorctl reread && supervisorctl update && supervisorctl start autopay-worker:* autopay-scheduler`

## 6. Security checklist

- [ ] `APP_DEBUG=false`
- [ ] Firewall: chỉ mở 22, 80, 443
- [ ] `fail2ban` bảo vệ SSH
- [ ] MySQL + Redis chỉ bind 127.0.0.1
- [ ] `.env` chmod 600, owner www-data
- [ ] `storage/logs` quay vòng 14 ngày (config đã có)
- [ ] Backup MySQL daily → S3/R2 bằng `mysqldump | gzip | aws s3 cp`
- [ ] Cron snapshot VPS (DigitalOcean/Vultr cung cấp) hàng ngày
- [ ] Cấu hình SePay IP allowlist trong `.env`
- [ ] Webhook API key đủ mạnh (> 32 ký tự random)
- [ ] Kiểm tra `php artisan route:list` không lộ endpoint debug

## 7. Monitoring

- [ ] UptimeRobot ping `https://pay.yourdomain.vn/up` mỗi phút
- [ ] Alert khi log chứa `Callback permanently failed` (grep + mail)
- [ ] Daily cron check callback success rate:
  ```sql
  SELECT DATE(created_at), status, COUNT(*) FROM callbacks
  WHERE created_at > NOW() - INTERVAL 7 DAY GROUP BY 1, 2;
  ```

## 8. Đăng ký SePay

- [ ] Tạo tài khoản tại https://sepay.vn
- [ ] Add bank account (cùng thông tin với `php artisan bank:add` đã chạy)
- [ ] Cấu hình webhook URL: `https://pay.yourdomain.vn/api/webhooks/sepay`
- [ ] Copy API key SePay → `.env` `SEPAY_WEBHOOK_API_KEY`
- [ ] Test: chuyển 10k vào TK đã đăng ký → verify webhook hit + order (nếu có) được match

## 9. Smoke test production

Sau deploy, chạy một lần:
```bash
php artisan test:smoke --api-url=https://pay.yourdomain.vn
# --keep nếu muốn giữ lại record
```

Phải pass toàn bộ 6 bước. Nếu fail — rollback và check logs:
```bash
tail -f /var/www/autopay/storage/logs/payment-*.log
tail -f /var/www/autopay/storage/logs/callback-*.log
tail -f /var/www/autopay/storage/logs/webhook-*.log
```

## 10. Rollback plan

```bash
cd /var/www/autopay
git log --oneline -10                     # xem commit gần nhất
git checkout <previous-commit>
composer install --no-dev
php artisan migrate:rollback --step=N      # nếu có migration mới
supervisorctl restart autopay-worker:*
systemctl reload nginx
```

Backup DB trước khi deploy mỗi lần.
