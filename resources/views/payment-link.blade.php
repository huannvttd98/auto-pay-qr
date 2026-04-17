<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Thanh toán {{ $order->order_code }} — {{ config('app.name') }}</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f3f4f6; color: #111827; min-height: 100vh; display: flex; align-items: center; justify-content: center; padding: 16px; }
        .card { background: white; border-radius: 16px; box-shadow: 0 10px 25px rgba(0,0,0,0.08); max-width: 420px; width: 100%; padding: 24px; }
        h1 { font-size: 18px; margin-bottom: 4px; }
        .muted { color: #6b7280; font-size: 14px; }
        .amount { font-size: 32px; font-weight: 700; color: #059669; margin: 16px 0 8px; }
        .qr { display: flex; justify-content: center; margin: 16px 0; }
        .qr img { width: 280px; height: 280px; border: 1px solid #e5e7eb; border-radius: 12px; }
        .row { display: flex; justify-content: space-between; align-items: center; padding: 10px 0; border-bottom: 1px solid #f3f4f6; font-size: 14px; }
        .row:last-child { border-bottom: none; }
        .row .label { color: #6b7280; }
        .row .value { font-weight: 600; }
        .copy { background: #f3f4f6; border: none; border-radius: 6px; padding: 4px 8px; font-size: 12px; cursor: pointer; margin-left: 8px; }
        .copy:hover { background: #e5e7eb; }
        .countdown { text-align: center; padding: 12px; background: #fef3c7; color: #92400e; border-radius: 8px; margin: 16px 0; font-weight: 600; }
        .status { text-align: center; padding: 12px; border-radius: 8px; margin: 16px 0; font-weight: 600; }
        .status.pending { background: #dbeafe; color: #1e40af; }
        .status.matched, .status.completed { background: #d1fae5; color: #065f46; }
        .status.expired, .status.cancelled { background: #fee2e2; color: #991b1b; }
        .status-icon { font-size: 36px; display: block; margin-bottom: 4px; }
        .transfer-content { font-family: monospace; font-size: 16px; background: #fef3c7; padding: 8px 12px; border-radius: 6px; display: inline-block; }
    </style>
</head>
<body>
    <div class="card" id="app" data-order-id="{{ $order->id }}">
        <h1>Thanh toán chuyển khoản</h1>
        <p class="muted">Đơn hàng: <strong>{{ $order->order_code }}</strong></p>

        <div class="amount" id="amount">{{ number_format($order->amount, 0, ',', '.') }} đ</div>

        <div id="status-box" class="status {{ $order->status }}">
            @if ($order->status === 'pending')
                <span class="status-icon">⏳</span>
                <span id="status-text">Đang chờ thanh toán</span>
            @elseif (in_array($order->status, ['matched', 'completed']))
                <span class="status-icon">✅</span>
                Thanh toán thành công
            @elseif ($order->status === 'expired')
                <span class="status-icon">⛔</span>
                Đã hết hạn
            @elseif ($order->status === 'cancelled')
                <span class="status-icon">⛔</span>
                Đã hủy
            @endif
        </div>

        @if ($order->status === 'pending')
            <div class="countdown" id="countdown">Còn lại: --:--</div>

            <div class="qr">
                <img src="{{ $order->qr_url }}" alt="QR chuyển khoản" loading="eager">
            </div>

            <div class="row">
                <span class="label">Ngân hàng</span>
                <span class="value">{{ $bank->bank_code }}</span>
            </div>
            <div class="row">
                <span class="label">Số tài khoản</span>
                <span class="value">
                    <span id="acc-number">{{ $bank->account_number }}</span>
                    <button class="copy" onclick="copyText('{{ $bank->account_number }}', this)">Copy</button>
                </span>
            </div>
            <div class="row">
                <span class="label">Chủ tài khoản</span>
                <span class="value">{{ $bank->account_name }}</span>
            </div>
            <div class="row">
                <span class="label">Số tiền</span>
                <span class="value">
                    {{ number_format($order->amount, 0, ',', '.') }} đ
                    <button class="copy" onclick="copyText('{{ $order->amount }}', this)">Copy</button>
                </span>
            </div>
            <div class="row">
                <span class="label">Nội dung CK</span>
                <span class="value">
                    <span class="transfer-content">{{ $order->transfer_content }}</span>
                    <button class="copy" onclick="copyText('{{ $order->transfer_content }}', this)">Copy</button>
                </span>
            </div>
        @endif
    </div>

    <script>
        const app = document.getElementById('app');
        const orderId = app.dataset.orderId;
        const expiresAt = new Date(@json($order->expires_at->toIso8601String())).getTime();
        let pollTimer, countdownTimer;

        function copyText(text, btn) {
            navigator.clipboard.writeText(text).then(() => {
                const original = btn.textContent;
                btn.textContent = '✓';
                setTimeout(() => btn.textContent = original, 1200);
            });
        }

        function updateCountdown() {
            const el = document.getElementById('countdown');
            if (!el) return;
            const remaining = Math.max(0, Math.floor((expiresAt - Date.now()) / 1000));
            const m = String(Math.floor(remaining / 60)).padStart(2, '0');
            const s = String(remaining % 60).padStart(2, '0');
            el.textContent = `Còn lại: ${m}:${s}`;
            if (remaining <= 0) { clearInterval(countdownTimer); pollStatus(); }
        }

        async function pollStatus() {
            try {
                const res = await fetch(`/p/${orderId}/status`, { cache: 'no-store' });
                const data = await res.json();
                if (data.status !== 'pending') {
                    clearInterval(pollTimer);
                    clearInterval(countdownTimer);
                    window.location.reload();
                }
            } catch (e) {
                console.warn('poll failed', e);
            }
        }

        @if ($order->status === 'pending')
            countdownTimer = setInterval(updateCountdown, 1000);
            pollTimer = setInterval(pollStatus, 5000);
            updateCountdown();
        @endif
    </script>
</body>
</html>
