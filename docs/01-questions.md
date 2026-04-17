# Câu hỏi cần xác nhận trước khi triển khai

> Những câu hỏi dưới đây cần được trả lời trước khi bắt đầu Phase 1. Câu trả lời sẽ quyết định kiến trúc, chi phí và timeline dự án.

---

## 1. Stack công nghệ

**Câu hỏi:** Ngôn ngữ / framework nào được ưu tiên?

- [x] **PHP Laravel** (khuyến nghị — phù hợp với Laragon, dev nhanh, ecosystem webhook/queue tốt)
- [ ] **Node.js (NestJS / Express)**
- [ ] **Go (Gin / Fiber)** — performance cao, phù hợp xử lý webhook lớn
- [ ] **Python (FastAPI / Django)**
- [ ] Khác: ___________

**Tác động:**
- Laravel: dev nhanh 4-6 tuần, dễ tuyển dev, có sẵn queue/cron/broadcasting
- Go: performance gấp 3-5 lần nhưng dev chậm hơn, phù hợp khi scale > 1000 TPS

**Trả lời:**

---

## 2. Nguồn biến động số dư (Quan trọng nhất)

**Câu hỏi:** Lấy dữ liệu giao dịch ngân hàng từ đâu?

- [ ] **Bên thứ 3 — Casso** (https://casso.vn) — dễ, có webhook, phí theo tháng
- [x] **Bên thứ 3 — SePay** (https://sepay.vn) — miễn phí gói cơ bản, webhook real-time
- [ ] **Tự tích hợp API ngân hàng** (MB Bank, Sacombank, VCB, TPBank...) — phức tạp, cần hợp đồng doanh nghiệp
- [ ] **Scraping Internet Banking** — không khuyến nghị (vi phạm TOS, dễ bị khóa)
- [ ] Kết hợp nhiều nguồn

**Tác động:**
- Bên thứ 3: setup 1-2 ngày, chi phí 200k-2tr/tháng
- Tự tích hợp: 2-4 tuần/bank, cần pháp nhân doanh nghiệp, phí setup cao

**Trả lời:**

---

## 3. Multi-tenant / Data isolation

**Câu hỏi:** Cấu trúc dữ liệu giữa các merchant?

- [x] **Single DB, shared tables** (có `merchant_id` — khuyến nghị cho < 100 merchant)
- [ ] **Single DB, schema per merchant**
- [ ] **Database per merchant** (isolation cao, chi phí lớn)

**Tác động:**
- Shared: đơn giản, dễ query tổng hợp, rủi ro bug lộ dữ liệu chéo
- Per-tenant DB: an toàn, phù hợp khách enterprise, tốn resource

**Trả lời:**

---

## 4. Hosting / Deploy

**Câu hỏi:** Triển khai ở đâu?

- [ ] **VPS self-host** (DigitalOcean, Vultr, Hetzner — rẻ, ~5-20$/tháng)
- [x] **Docker + VPS**
- [ ] **Cloud managed** (AWS, GCP — đắt nhưng auto-scale)
- [ ] **Shared hosting** (không khuyến nghị — không chạy được queue worker)

**Tác động:**
- VPS: chi phí thấp, tự quản lý backup/security
- Cloud: chi phí cao, auto-scale, managed DB/Redis

**Trả lời:**

---

## 5. Số lượng tài khoản ngân hàng

**Câu hỏi:** Dự kiến bao nhiêu tài khoản NH ban đầu?

- [ ] 1 tài khoản (đơn giản, dễ match)
- [x] 2-5 tài khoản
- [ ] 10+ tài khoản (cần load-balance, rotate theo merchant)

**Trả lời:**

---

## 6. Mô hình kinh doanh

**Câu hỏi:** Tính phí merchant như thế nào?

- [ ] **Theo giao dịch** (% hoặc fixed/tx)
- [ ] **Theo gói tháng** (subscription)
- [ ] **Combo** (gói + phí vượt mức)
- [x] Miễn phí (tự dùng nội bộ, sau sẽ thu phí trên giao dịch)


**Tác động:**
- Nếu tính phí → cần module billing, invoice, số dư merchant
- Nếu miễn phí → bỏ qua Phase billing

**Trả lời:**

---

## 7. Frontend Dashboard


**Câu hỏi:** Dashboard dùng công nghệ gì?

- [ ] **Blade + Alpine.js + Tailwind** (cùng Laravel, dev nhanh)
- [ ] **Livewire / Inertia + Vue/React**
- [ ] **SPA tách riêng** (Next.js / Nuxt)
- [ ] Chỉ cần **admin panel** đơn giản (Filament / Nova)

**Trả lời:**
chỉ làm api cho frontend không làm ui
---

## 8. Realtime updates

**Câu hỏi:** Merchant có cần thấy giao dịch realtime trên dashboard?

- [ ] **Có** — dùng WebSocket (Laravel Reverb / Pusher / Socket.io)
- [ ] **Không** — polling mỗi 5s là đủ
- [ ] **Chỉ notification** — push qua browser notification / email

**Trả lời:**
Không làm ui, nên bỏ qua
---

## 9. Timeline & ưu tiên

**Câu hỏi:** Deadline MVP?

- [ ] Gấp — cần MVP trong 2 tuần (chỉ core flow)
- [ ] Bình thường — 4-6 tuần (đủ Phase 1-5)
- [ ] Thoải mái — 8+ tuần (full feature + test + docs)

**Trả lời:**

---

## 10. Tính năng bổ sung (Nice-to-have)

Chọn những cái cần có ở MVP:

- [ ] Xuất báo cáo Excel/PDF
- [ ] Email notification khi có giao dịch
- [x] Telegram/Zalo bot notify
- [ ] Refund / hoàn tiền
- [x] Payment link (không cần tích hợp, chỉ gửi link)
- [ ] Phân quyền multi-user cho 1 merchant
- [ ] API rate plan (free / pro / enterprise)
- [ ] 2FA cho merchant login
- [ ] Webhook signature rotation

**Trả lời:**

---

## Ghi chú thêm

<!-- Bạn có yêu cầu đặc biệt gì khác không? -->
