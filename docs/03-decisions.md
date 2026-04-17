# Tổng hợp quyết định

> Chốt ngày 2026-04-17 dựa trên [01-questions.md](01-questions.md)

## Các quyết định đã chốt

| # | Hạng mục | Quyết định |
|---|----------|-----------|
| 1 | Stack | **PHP Laravel** |
| 2 | Nguồn biến động số dư | **SePay** (webhook real-time, gói free) |
| 3 | Multi-tenant | **Single DB, shared tables** (có `merchant_id`) |
| 4 | Hosting | **Docker + VPS** |
| 5 | Số tài khoản NH | **2-5 tài khoản** (cần logic rotate/assign) |
| 6 | Mô hình kinh doanh | **Miễn phí** giai đoạn đầu (nội bộ), sau thu phí theo giao dịch |
| 7 | Frontend | **Chỉ làm API**, không làm UI merchant |
| 8 | Realtime | **Bỏ qua** (không có UI) |
| 9 | Timeline | **Gấp — 2 tuần** (core flow + SePay + callback, lùi admin + bot sang v1.1) |
| 10 | Nice-to-have | **Telegram/Zalo bot notify** + **Payment link** |

## Ảnh hưởng đến Plan

### Bỏ khỏi scope
- ❌ Phase 5 — Merchant Dashboard (không làm UI)
- ❌ Billing / subscription module (miễn phí giai đoạn đầu)
- ❌ WebSocket / Broadcasting
- ❌ Realtime updates, charts, export CSV cho merchant

### Thêm vào scope
- ✅ **Admin panel Filament** tối giản (để nội bộ quản merchant, bank account, xem orders — vì không có UI merchant)
- ✅ **Telegram Bot notify** — gửi thông báo giao dịch thành công/thất bại về chat Telegram của merchant
- ✅ **Zalo OA notify** (tùy chọn — phức tạp hơn Telegram, có thể làm sau)
- ✅ **Payment link** — public URL `https://pay.domain/p/{order_id}` hiển thị trang QR đơn giản (trang này là HTML thuần, không tính là "UI merchant")
- ✅ **Logic chọn/rotate bank account** — assign TK NH nào cho đơn nào (round-robin hoặc theo merchant config)

### Kiến trúc chốt

```
Merchant Server ──REST API──▶ AutoPay Laravel API
                                    │
                                    ├─▶ MySQL (single DB)
                                    ├─▶ Redis (queue, cache, lock)
                                    ├─▶ Horizon (queue worker)
                                    │
                                    ├─◀ SePay Webhook (biến động số dư)
                                    │
                                    ├─▶ Merchant Callback (HMAC signed)
                                    ├─▶ Telegram Bot API (notify)
                                    └─▶ Public Payment Link page (HTML đơn giản)

Docker Compose: app + nginx + mysql + redis + horizon
Admin nội bộ: Filament tại /admin
```

## Timeline đã chốt — Gấp, 2 tuần

Scope cắt gọn để kịp 2 tuần:

### ✅ Trong MVP 2 tuần
- Laravel + Docker Compose tối giản
- DB schema core (merchants, api_keys, bank_accounts, payment_orders, transactions, callbacks, callback_logs)
- API: create order, get status, cancel
- HMAC auth + idempotency
- QR VietQR generation
- **Payment Link** `/p/{id}` (HTML tĩnh đơn giản — giữ vì rẻ và rất hữu ích khi test)
- SePay webhook receiver + auto-match
- Callback dispatcher + retry
- Seeder tạo merchant + bank account demo
- Postman collection cơ bản

### ⏸️ Lùi sang v1.1 (sau khi MVP chạy được)
- **Admin panel Filament** — tạm thời quản qua Tinker / seeder / SQL trực tiếp
- **Telegram Bot notify** — khách muốn biết trạng thái dùng Payment Link hoặc merchant tự gọi callback
- Load test (k6)
- API docs tự động (Scribe)
- CI/CD
- Sentry monitoring (chỉ bật log file ở MVP)

### Rủi ro của timeline gấp
- **Không có admin UI** → thao tác quản merchant/bank account qua CLI (`php artisan tinker`), dễ sai sót → cần cẩn thận khi seed production
- **Test mỏng** → chỉ viết test cho service quan trọng (matcher, HMAC), bỏ qua feature test toàn diện
- **Chưa có alerting** → nếu queue backup hoặc callback fail hàng loạt, phát hiện muộn
- **Bank account selector đơn giản** → chỉ round-robin, không có logic priority phức tạp

### Gợi ý giảm rủi ro
- Viết 1 CLI command `php artisan merchant:create` để tránh thao tác Tinker thủ công
- Script `monitor.sh` chạy định kỳ gửi email/curl khi queue > 100 hoặc callback fail
- Giữ log chi tiết ngay từ đầu để debug sau
