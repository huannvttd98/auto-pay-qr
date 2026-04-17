<?php

namespace App\Services;

use App\Jobs\SendCallbackJob;
use App\Models\Callback;
use App\Models\Merchant;
use App\Models\PaymentOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderService
{
    public function __construct(
        private BankAccountSelector $bankSelector,
        private TransferContentGenerator $contentGenerator,
        private VietQRGenerator $qrGenerator,
    ) {
    }

    public function create(Merchant $merchant, array $data): PaymentOrder
    {
        $bank = $this->bankSelector->pick($data['bank_account_id'] ?? null);

        $transferContent = $this->contentGenerator->generate($bank->id, $data['order_code']);
        $qrUrl = $this->qrGenerator->imageUrl($bank, $data['amount'], $transferContent);

        $expiresIn = $data['expires_in'] ?? (int) config('autopay.order.expires_default', 900);

        $order = DB::transaction(function () use ($merchant, $bank, $data, $transferContent, $qrUrl, $expiresIn) {
            return PaymentOrder::create([
                'merchant_id' => $merchant->id,
                'order_code' => $data['order_code'],
                'amount' => $data['amount'],
                'transfer_content' => $transferContent,
                'bank_account_id' => $bank->id,
                'status' => PaymentOrder::STATUS_PENDING,
                'qr_url' => $qrUrl,
                'callback_url' => $data['callback_url'] ?? $merchant->webhook_url,
                'expires_at' => now()->addSeconds($expiresIn),
                'metadata' => array_filter([
                    'description' => $data['description'] ?? null,
                ]),
            ]);
        });

        Log::channel('payment')->info('Order created', [
            'order_id' => $order->id,
            'merchant_id' => $merchant->id,
            'amount' => $order->amount,
            'bank_account_id' => $bank->id,
            'transfer_content' => $order->transfer_content,
        ]);

        return $order->load('bankAccount');
    }

    public function cancel(PaymentOrder $order): PaymentOrder
    {
        if ($order->status !== PaymentOrder::STATUS_PENDING) {
            return $order;
        }

        $callbackId = DB::transaction(function () use ($order) {
            $order->forceFill(['status' => PaymentOrder::STATUS_CANCELLED])->save();

            $callback = Callback::create([
                'order_id' => $order->id,
                'event_type' => Callback::EVENT_ORDER_CANCELLED,
                'payload' => [
                    'event' => Callback::EVENT_ORDER_CANCELLED,
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                    'timestamp' => now()->timestamp,
                ],
                'status' => Callback::STATUS_PENDING,
            ]);

            return $callback->id;
        });

        SendCallbackJob::dispatch($callbackId);

        Log::channel('payment')->info('Order cancelled', ['order_id' => $order->id]);

        return $order;
    }
}
