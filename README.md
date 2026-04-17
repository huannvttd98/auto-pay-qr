# AutoPay — Cổng Thanh Toán Chuyển Khoản Tự Động

Nền tảng trung gian giúp website / game / shop online nhận thanh toán chuyển khoản ngân hàng tự động và xác nhận giao dịch theo thời gian thực.

## Tính năng MVP

- REST API tạo / xem / hủy payment order
- Sinh nội dung chuyển khoản duy nhất + QR code VietQR
- Payment Link public `/p/{id}` — trang HTML hiển thị QR + auto-poll trạng thái
- Nhận webhook SePay, auto-match giao dịch với order (bank + amount + content)
- Callback tới merchant (HMAC SHA-256 signed), retry exponential 1m/5m/15m/1h/6h
- CLI commands cho quản lý: merchant, API key, bank account, callback retry
- Cron: expire order quá hạn, dispatch callback pending

## Stack

- Laravel 13.5 (PHP 8.3)
- MySQL 5.7+ / 8
- Redis (production) / File cache (dev)
- Horizon (production queue) / Sync (dev)

## Setup nhanh (dev)

```bash
# 1. Cài đặt
composer install
cp .env.example .env
php artisan key:generate

# 2. Cấu hình .env
#   DB_DATABASE=autopay
#   DB_USERNAME=root
#   SEPAY_WEBHOOK_API_KEY=<your-secret>

# 3. Tạo DB
mysql -u root -e "CREATE DATABASE autopay CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 4. Migrate
php artisan migrate

# 5. Tạo merchant + bank account
php artisan merchant:create "Demo Shop" "demo@shop.vn" --webhook-url="https://yourshop.com/webhook"
php artisan merchant:api-key demo-shop
php artisan bank:add MB 0123456789 "NGUYEN VAN A" --priority=10

# 6. Chạy
php artisan serve
php artisan schedule:work   # ở terminal khác — chạy cron

# 7. Smoke test
php artisan test:smoke
```

## API usage

### Headers (tất cả request đều cần)
```
X-API-Key:   apk_xxxxxxxxxxxxxxxx
X-Timestamp: 1776409865
X-Signature: <hex hmac_sha256(timestamp + "." + raw_body, api_secret)>
```

### Tạo order
```http
POST /api/v1/orders
Content-Type: application/json

{
  "order_code":   "ORDER-123",
  "amount":       150000,
  "description":  "Thanh toán đơn 123",
  "callback_url": "https://yourshop.com/webhook",
  "expires_in":   900
}
```

Response `201`:
```json
{
  "data": {
    "order_id": "apo_01KPD2DW6E21SPTEZFKR1ZGJ75",
    "order_code": "ORDER-123",
    "amount": 150000,
    "transfer_content": "APY ORDER123 XW2A",
    "status": "pending",
    "bank": { "code": "MB", "account_number": "0123456789", "account_name": "..." },
    "qr_url": "https://img.vietqr.io/image/MB-0123456789-compact.png?...",
    "payment_link": "http://your-domain/p/apo_01KPD2DW6E21SPTEZFKR1ZGJ75",
    "expires_at": "2026-04-17T14:00:00+07:00"
  }
}
```

### Các endpoint khác
- `GET  /api/v1/orders/{id}` — xem trạng thái
- `POST /api/v1/orders/{id}/cancel` — hủy order
- `GET  /api/v1/bank-accounts` — list TK nhận đang active
- `POST /api/webhooks/sepay` — endpoint cho SePay (header `Authorization: Apikey {SEPAY_WEBHOOK_API_KEY}`)

## Callback merchant

Merchant nhận POST tới `callback_url` với:

**Headers**
```
Content-Type: application/json
X-AutoPay-Event: order.completed
X-AutoPay-Delivery: <uuid>
X-AutoPay-Timestamp: <unix>
X-AutoPay-Signature: <hex hmac_sha256(timestamp + "." + body, merchant.webhook_secret)>
```

**Events**: `order.completed`, `order.expired`, `order.cancelled`

Merchant verify signature bằng `webhook_secret` (nhận khi tạo merchant), sau đó trả HTTP 2xx. Nếu trả non-2xx, AutoPay retry theo lịch: 1m, 5m, 15m, 1h, 6h (tối đa 6 lần total).

Dùng `X-AutoPay-Delivery` (UUID) để dedupe bên merchant.

## Artisan commands

```bash
# Merchants
php artisan merchant:create <name> <email> [--webhook-url=] [--webhook-secret=]
php artisan merchant:list
php artisan merchant:api-key <merchant_id|code>

# Banks
php artisan bank:add <code> <number> <name> [--priority=0]
php artisan bank:list

# Callbacks
php artisan callback:retry <id>        # retry một callback cụ thể
php artisan callbacks:dispatch         # dispatch tất cả pending (chạy qua cron)

# Orders
php artisan orders:expire              # mark pending quá hạn → expired (chạy qua cron)

# End-to-end smoke test
php artisan test:smoke                 # cần dev server đang chạy
```

## Docs thêm

- [docs/01-questions.md](docs/01-questions.md) — câu hỏi thiết kế đã trả lời
- [docs/02-implementation-plan.md](docs/02-implementation-plan.md) — plan chi tiết
- [docs/03-decisions.md](docs/03-decisions.md) — quyết định đã chốt
- [docs/04-deployment.md](docs/04-deployment.md) — hướng dẫn deploy production

## License

Proprietary — All rights reserved.
