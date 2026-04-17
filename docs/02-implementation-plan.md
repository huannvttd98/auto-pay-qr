# Kế hoạch triển khai AutoPay (v3 — Sprint 2 tuần)

> Phiên bản v3 — timeline gấp, scope cắt gọn theo [03-decisions.md](03-decisions.md)
> Stack: **Laravel 13 + MySQL 8 + Redis + Horizon + Docker**
> Scope MVP: **API-only** + SePay + Callback + Payment Link. Admin Filament + Telegram bot lùi v1.1.

---

## Tổng quan kiến trúc

```
┌─────────────┐
│  Merchant   │
│   Server    │
└──────┬──────┘
       │ 1. POST /api/v1/orders (API key + HMAC)
       ▼
┌────────────────────────────────────────────────┐
│         AutoPay Gateway (Laravel API)          │
│                                                │
│  ┌──────────┐   ┌─────────────┐                │
│  │  API     │──▶│  Order +    │                │
│  │ (REST)   │   │  QR Gen     │                │
│  └──────────┘   └──────┬──────┘                │
│                        │                        │
│  ┌─────────────────────▼──────────────┐        │
│  │  MySQL (single DB, multi-merchant) │        │
│  └─────────────────────┬──────────────┘        │
│                        │                        │
│  ┌──────────┐  ┌───────▼──────┐                │
│  │ Webhook  │─▶│   Matcher    │                │
│  │ Receiver │  │   (Queue)    │                │
│  └────▲─────┘  └───────┬──────┘                │
│       │                │                        │
│  ┌────┴─────┐   ┌──────▼──────┐   ┌──────────┐ │
│  │ /admin   │   │  Callback   │   │ Telegram │ │
│  │ Filament │   │  Dispatcher │   │  Notify  │ │
│  └──────────┘   └──────┬──────┘   └─────┬────┘ │
│                        │                │       │
│  ┌──────────────────┐  │                │       │
│  │ /p/{id} (HTML)   │  │                │       │
│  │ Payment Link     │  │                │       │
│  └──────────────────┘  │                │       │
└────────────────────────┼────────────────┼──────┘
        ▲                │                │
        │ SePay Webhook  ▼                ▼
   ┌────┴────┐    ┌────────────┐    ┌──────────┐
   │  SePay  │    │ Merchant   │    │ Telegram │
   │         │    │ Callback   │    │  Bot API │
   └─────────┘    └────────────┘    └──────────┘

Docker Compose: app · nginx · mysql · redis · horizon · scheduler
```

---

## Sprint 2 tuần — tổng quan

| Tuần | Phase | Mục tiêu |
|------|-------|----------|
| Tuần 1 — Ngày 1-3 | **Phase 1** — Nền tảng + Docker | Init Laravel + Docker + DB schema + CLI seeder |
| Tuần 1 — Ngày 4-7 | **Phase 2** — Core Payment API | Tạo order, QR VietQR, Payment Link |
| Tuần 2 — Ngày 8-11 | **Phase 3** — SePay + Auto-match | Webhook receiver, matcher, state machine |
| Tuần 2 — Ngày 12-14 | **Phase 4** — Callback + Smoke test | Callback retry, end-to-end test, deploy |

---

## Phase 1 — Nền tảng + Docker (Ngày 1-3)

### Mục tiêu
Init Laravel, Docker stack chạy được, DB schema đầy đủ, có CLI commands thay cho admin UI.

### Việc cần làm

1. **Init Laravel 13 project**
   - `composer create-project laravel/laravel app`, timezone `Asia/Ho_Chi_Minh`, locale `vi`
   - Logging: channel riêng `payment`, `callback`, `webhook` (daily rotation, giữ 14 ngày)

2. **Docker Compose stack** (tối giản)
   - Services: `app` (PHP-FPM 8.3), `nginx`, `mysql` (8.0), `redis` (7), `horizon`
   - `docker-compose.yml` + `Dockerfile` + `docker/nginx.conf` + `docker/supervisor.conf`
   - `.env.example` đầy đủ biến cần thiết

3. **Auth**
   - Merchant API: **API key + HMAC signature** (custom middleware, không dùng Sanctum)
   - Không có admin UI ở MVP → bỏ qua auth session

4. **Database schema** (migrations)
   - `merchants` — id, code (slug), name, email, status, webhook_url, webhook_secret, created_at
   - `api_keys` — id, merchant_id, key (unique), secret_hash, last_used_at, revoked_at
   - `bank_accounts` — id, bank_code, account_number, account_name, status, priority, created_at
   - `payment_orders` — id (apo_xxx), merchant_id, order_code, amount, transfer_content, bank_account_id, status (pending/matched/completed/expired/cancelled), qr_url, callback_url, expires_at, matched_at, completed_at, metadata (JSON)
     - Unique partial index: `(bank_account_id, transfer_content)` WHERE status='pending'
   - `transactions` — id, bank_account_id, sepay_ref_id (unique), amount, transfer_content, received_at, raw_payload (JSON), matched_order_id (nullable)
   - `callbacks` — id, order_id, event_type, payload (JSON), status, attempts, next_retry_at, last_error
   - `callback_logs` — id, callback_id, attempt, http_code, response_body, duration_ms, created_at

5. **CLI commands thay cho admin UI** (quan trọng vì không có Filament)
   - `php artisan merchant:create {name} {email} --webhook-url=... --webhook-secret=...`
   - `php artisan merchant:list`
   - `php artisan merchant:api-key {merchant_id}` — tạo API key mới, print secret 1 lần duy nhất
   - `php artisan bank:add {code} {number} {name} --priority=1`
   - `php artisan bank:list`
   - `php artisan callback:retry {callback_id}` — retry thủ công khi cần

### Deliverable
- `docker compose up -d` → app sẵn sàng tại `http://localhost:8000`
- `php artisan migrate --seed` → DB có 1 merchant demo + 1 bank account demo
- README setup hướng dẫn dev (clone → docker up → seed → test bằng Postman)

---

## Phase 2 — Core Payment API (Ngày 4-7)

### Endpoints

```http
POST   /api/v1/orders            — tạo order
GET    /api/v1/orders/{id}       — lấy trạng thái
POST   /api/v1/orders/{id}/cancel — hủy order
GET    /api/v1/bank-accounts     — list TK NH đang active của merchant
```

### Chi tiết API `POST /api/v1/orders`

```http
Headers:
  X-API-Key:   apk_xxxxx
  X-Timestamp: 1713345600
  X-Signature: hex(hmac_sha256(timestamp + "." + raw_body, api_secret))
  Content-Type: application/json

Body:
{
  "order_code":    "ORDER123",
  "amount":        500000,
  "description":   "Thanh toan don 123",
  "callback_url":  "https://merchant.com/webhook",
  "expires_in":    900,
  "bank_account_id": "ba_xxx"   // optional — nếu không có thì auto-assign
}

Response 201:
{
  "order_id":         "apo_01HX...",
  "order_code":       "ORDER123",
  "transfer_content": "APY ORD123 X7K9",
  "amount":           500000,
  "bank": {
    "code":    "MB",
    "name":    "MB Bank",
    "account": "0123456789",
    "holder":  "NGUYEN VAN A"
  },
  "qr_url":        "https://pay.domain/qr/apo_01HX.png",
  "payment_link":  "https://pay.domain/p/apo_01HX",
  "status":        "pending",
  "expires_at":    "2026-04-17T15:00:00+07:00"
}
```

### Việc cần làm

1. **Middleware `ApiKeyAuth`**
   - Parse header, lookup `api_keys`, verify HMAC, check timestamp ±5 phút
   - Attach `$request->merchant`

2. **Middleware `Idempotency`**
   - Cache `merchant_id:order_code` trong Redis 10 phút → trả lại response cũ

3. **Service `TransferContentGenerator`**
   - Format: `APY {ORDER_CODE_CLEAN} {RAND4}` (uppercase, bỏ dấu, tối đa 25 ký tự)
   - Check unique với orders còn `pending` trong cùng bank_account
   - Retry tối đa 3 lần nếu trùng

4. **Service `BankAccountSelector`**
   - Nếu merchant có `assigned_bank_account_id` → dùng
   - Nếu không → round-robin theo `priority` trong pool active
   - Config qua `config/autopay.php`

5. **Service `VietQRGenerator`**
   - Build EMVCo chuẩn VietQR (library `vietnam-qr` hoặc tự implement)
   - Render PNG qua `simplesoftwareio/simple-qrcode` → lưu `storage/app/public/qr/{order_id}.png`
   - Trả public URL

6. **Payment Link page** (`/p/{order_id}`)
   - HTML thuần Blade — không auth, public
   - Hiển thị: QR image, số tiền, nội dung CK, TK NH, countdown đến `expires_at`
   - Auto poll trạng thái mỗi 5s qua `/p/{order_id}/status` (JSON)
   - Khi matched → show "Thanh toán thành công"

7. **Rate limiting** (Laravel RateLimiter)
   - `orders.create`: 60/phút/merchant
   - `orders.read`: 300/phút/merchant

### Deliverable
- Postman collection đầy đủ với example signed request
- Quét QR test được bằng app ngân hàng thật
- Payment link truy cập được

---

## Phase 3 — SePay Integration + Auto-match (Ngày 8-11)

### Việc cần làm

1. **SePay webhook endpoint** `POST /webhooks/sepay`
   - Verify `Authorization: Apikey {SEPAY_API_KEY}` (theo docs SePay)
   - Payload SePay format:
     ```json
     {
       "id": 92704,
       "gateway": "MBBank",
       "transactionDate": "2026-04-17 14:30:00",
       "accountNumber": "0123456789",
       "content": "APY ORD123 X7K9",
       "transferType": "in",
       "transferAmount": 500000,
       "referenceCode": "FT20261XXX",
       "description": "..."
     }
     ```
   - Lưu raw payload ngay, trả 200 nhanh, sau đó dispatch `ProcessTransactionJob`

2. **Job `ProcessTransactionJob`**
   - Insert vào `transactions` (unique trên `sepay_ref_id`)
   - Nếu `transferType != "in"` → skip (chỉ xử lý tiền vào)
   - Dispatch `MatchTransactionJob`

3. **Job `MatchTransactionJob`**
   - Extract `order_code` từ `transfer_content` (regex `APY\s+(\S+)\s+\w{4}`)
   - Query `payment_orders` WHERE `status=pending` AND `transfer_content` LIKE/exact match
   - Check `amount` khớp chính xác (strict, không tolerance ở MVP)
   - Nếu match:
     - Lock bằng `Cache::lock("order:{id}")`
     - Update `status=matched`, `matched_at=now()`, `transaction_id`
     - Dispatch `SendCallbackJob` + `SendTelegramNotifyJob`
   - Nếu không match → giữ transaction với `matched_order_id = null`, admin xử lý thủ công

4. **Chống duplicate**
   - `transactions.sepay_ref_id` UNIQUE constraint
   - Redis lock `order:{id}` khi matching
   - `payment_orders.status` transition chỉ đi một chiều (pending → matched → completed)

5. **State machine**
   ```
   pending ─match──▶ matched ─callback_ok──▶ completed
      │                 │
      │                 └─callback_fail_5x─▶ callback_failed (admin retry)
      └─timeout───────▶ expired
   ```

6. **Cron jobs** (`app/Console/Kernel.php`)
   - `orders:expire` mỗi phút — mark `pending` quá hạn thành `expired`
   - `callbacks:retry` mỗi phút — lấy callback có `next_retry_at <= now()` dispatch lại
   - `cleanup:old-qr` daily — xóa QR image của orders > 30 ngày

### Deliverable
- Test gửi fake SePay payload → order auto match
- Admin Filament thấy được transaction trong list với trạng thái matched

---

## Phase 4 — Callback Dispatcher + Smoke Test (Ngày 12-14)

### Callback Dispatcher

1. **Job `SendCallbackJob`** (queue: `callbacks`)
   - POST JSON tới `callback_url`:
     ```json
     {
       "event":       "order.completed",
       "order_id":    "apo_xxx",
       "order_code":  "ORDER123",
       "amount":      500000,
       "transaction": { "ref": "FT...", "received_at": "..." },
       "timestamp":   1713345600
     }
     ```
   - Headers: `X-AutoPay-Signature` (HMAC merchant secret), `X-AutoPay-Event`, `X-AutoPay-Delivery` (UUID)
   - Timeout 10s, accept 2xx
   - Lưu request/response vào `callback_logs`

2. **Retry**
   - Exponential: 1m → 5m → 15m → 1h → 6h (5 lần)
   - Sau 5 lần fail → `status=failed`, ghi log WARNING
   - Retry thủ công bằng `php artisan callback:retry {id}`

3. **Events gửi callback**
   - `order.completed` — khi matched thành công
   - `order.expired` — khi hết hạn
   - `order.cancelled` — khi merchant gọi API cancel

### Smoke test end-to-end

1. **Test script `php artisan test:full-flow {merchant_id}`**
   - Tạo 1 order qua API (có sign HMAC)
   - Gửi fake SePay webhook payload khớp nội dung CK
   - Verify: order → matched, callback → sent, merchant nhận được signed request
   - In log từng bước

2. **Load test nhẹ** (nếu còn thời gian)
   - Apache Bench 10 order/s × 60s → check queue không backup

### Deploy
1. VPS Ubuntu 22.04 + Docker + Docker Compose
2. Domain + Let's Encrypt (Certbot qua nginx)
3. Cron MySQL backup daily
4. Healthcheck `/health` endpoint + UptimeRobot ping

### Deliverable
- End-to-end chạy production: merchant gọi API → khách chuyển khoản thật → callback về merchant
- Postman collection + README merchant integration ngắn gọn

---

---

## Timeline Sprint 2 tuần

| Ngày | Phase | Công việc chính |
|------|-------|-----------------|
| 1-3 | Phase 1 | Init Laravel + Docker + DB migrations + CLI commands |
| 4-7 | Phase 2 | API tạo order + QR VietQR + Payment Link + HMAC middleware |
| 8-11 | Phase 3 | SePay webhook + matcher + state machine + cron expire |
| 12-13 | Phase 4 | Callback dispatcher + retry logic + smoke test |
| 14 | Phase 4 | Deploy VPS + smoke test production |

**MVP hoàn chỉnh:** 14 ngày

---

## Rủi ro & giảm thiểu

| Rủi ro | Giảm thiểu |
|--------|------------|
| SePay down hoặc delay webhook | Queue không mất data, có cron polling SePay API làm fallback (bổ sung sau) |
| Duplicate callback → merchant cộng tiền 2 lần | `X-AutoPay-Delivery` UUID để merchant dedupe; DB unique trên `sepay_ref_id` |
| Fake transfer_content cố ý tạo xung đột | `order_code` + random suffix 4 ký tự, unique check khi generate |
| QR hết hạn nhưng khách vẫn chuyển | Match trễ → status `late_payment`, Telegram alert admin xử lý thủ công |
| Queue backup khi traffic cao | Horizon auto-scale worker, Telegram alert khi queue > 500 |
| Telegram Bot token leak | Token trong env, rotate khi nghi ngờ |
| Nhiều merchant dùng cùng nội dung CK | DB: partial unique index `(transfer_content, status=pending)` theo `bank_account` |

---

## Những thứ KHÔNG làm ở MVP 2 tuần (lùi sang v1.1)

- ❌ **Admin Filament** — tạm dùng CLI commands
- ❌ **Telegram Bot notify** — merchant dùng callback hoặc Payment Link
- ❌ Merchant UI / dashboard web
- ❌ Billing / subscription
- ❌ Zalo OA notify
- ❌ Refund flow
- ❌ Multi-user per merchant
- ❌ Webhook signature rotation
- ❌ 2FA
- ❌ Fallback polling SePay API
- ❌ API docs tự động (Scribe) — viết Postman collection + README thay thế
- ❌ CI/CD tự động — deploy thủ công qua SSH
- ❌ Sentry — chỉ dùng log file ở MVP
- ❌ Load test nặng (k6) — chỉ smoke test nhẹ bằng Apache Bench

## Plan v1.1 sau khi MVP chạy ổn (~1-2 tuần thêm)

1. Filament admin — quản merchant, bank, orders, retry callback bằng UI
2. Telegram bot notify
3. Sentry + monitoring
4. API docs Scribe
5. CI/CD Github Actions
