# AutoPay - Cổng Thanh Toán Chuyển Khoản Tự Động

Nền tảng trung gian giúp cá nhân / website / game / shop online nhận thanh toán chuyển khoản ngân hàng tự động và xác nhận giao dịch theo thời gian thực.

## Tính năng chính

- **Tạo Payment Order** — Tạo đơn thanh toán với số tiền, nội dung chuyển khoản duy nhất
- **Sinh QR chuyển khoản** — Tự động tạo mã QR theo chuẩn VietQR
- **Auto-match giao dịch** — Đối chiếu tự động nội dung chuyển khoản với đơn hàng
- **Callback API** — Gọi webhook về server merchant khi giao dịch thành công
- **Retry callback** — Tự động thử lại khi callback thất bại
- **Dashboard** — Quản lý giao dịch, báo cáo doanh thu theo thời gian thực
- **Multi bank account** — Hỗ trợ nhiều tài khoản ngân hàng
- **Quản lý Merchant** — Đăng ký, cấp API key, quản lý merchant

## Luồng hoạt động

```
Merchant -> call api -> tạo order → Sinh QR -> trả về Link ảnh -> Merchant show ảnh lên → Khách chuyển khoản
    → Ngân hàng thông báo biến động số dư
    → Hệ thống auto-match nội dung CK
    → Callback API về merchant
    → Cộng tiền / xác nhận đơn hàng
```

## Bảo mật

- API key + secret cho mỗi merchant
- HMAC signature xác thực callback
- Rate limiting trên webhook endpoint
- Chống duplicate callback bằng idempotency key
- Validate nội dung chuyển khoản chống fake

## Khách hàng mục tiêu

- Website bán hàng
- Game nạp tiền
- Dịch vụ online
- SaaS subscription
- Shop nhỏ và vừa

## KPI

- 10 merchant đầu tiên
- 1,00 giao dịch thành công
- Callback success > 99%
- Xử lý giao dịch < 3 giây

## License

Proprietary — All rights reserved.
