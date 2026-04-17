<?php

namespace App\Jobs;

use App\Models\Callback;
use App\Models\PaymentOrder;
use App\Models\Transaction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MatchTransactionJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public int $transactionId)
    {
    }

    public function handle(): void
    {
        $transaction = Transaction::find($this->transactionId);
        if (! $transaction || $transaction->isMatched()) {
            return;
        }

        $candidate = $this->findCandidate($transaction);
        if (! $candidate) {
            Log::channel('payment')->info('Transaction did not match any pending order', [
                'transaction_id' => $transaction->id,
                'content' => $transaction->transfer_content,
                'amount' => $transaction->amount,
            ]);
            return;
        }

        $lock = Cache::lock('order:match:' . $candidate->id, 10);
        if (! $lock->get()) {
            Log::channel('payment')->warning('Could not acquire match lock', ['order_id' => $candidate->id]);
            return;
        }

        try {
            DB::transaction(function () use ($transaction, $candidate) {
                $order = PaymentOrder::where('id', $candidate->id)
                    ->where('status', PaymentOrder::STATUS_PENDING)
                    ->lockForUpdate()
                    ->first();

                if (! $order) {
                    return;
                }

                $order->forceFill([
                    'status' => PaymentOrder::STATUS_MATCHED,
                    'matched_at' => now(),
                    'transaction_id' => $transaction->id,
                ])->save();

                $transaction->forceFill(['matched_order_id' => $order->id])->save();

                $callback = Callback::create([
                    'order_id' => $order->id,
                    'event_type' => Callback::EVENT_ORDER_COMPLETED,
                    'payload' => $this->buildCallbackPayload($order, $transaction),
                    'status' => Callback::STATUS_PENDING,
                ]);

                Log::channel('payment')->info('Order matched', [
                    'order_id' => $order->id,
                    'transaction_id' => $transaction->id,
                    'amount' => $order->amount,
                ]);

                \App\Jobs\SendCallbackJob::dispatch($callback->id)->afterCommit();
            });
        } finally {
            $lock->release();
        }
    }

    private function findCandidate(Transaction $transaction): ?PaymentOrder
    {
        $orderCode = $this->extractOrderCode($transaction->transfer_content);
        $normalizedContent = $this->normalizeContent($transaction->transfer_content);

        $query = PaymentOrder::where('bank_account_id', $transaction->bank_account_id)
            ->where('status', PaymentOrder::STATUS_PENDING)
            ->where('amount', $transaction->amount);

        $query->where(function ($q) use ($normalizedContent, $orderCode) {
            $q->where('transfer_content', 'LIKE', '%' . $normalizedContent . '%');
            if ($orderCode !== null) {
                $q->orWhere('order_code', $orderCode);
            }
        });

        return $query->orderBy('created_at')->first();
    }

    private function extractOrderCode(string $content): ?string
    {
        $prefix = preg_quote((string) config('autopay.transfer_content.prefix', 'APY'), '/');
        if (preg_match('/\b' . $prefix . '\s+(\S+)\s+[A-Z0-9]{2,8}\b/i', $content, $m)) {
            return strtoupper($m[1]);
        }
        return null;
    }

    private function normalizeContent(string $content): string
    {
        $upper = strtoupper($content);
        return preg_replace('/\s+/', ' ', trim($upper)) ?? $upper;
    }

    private function buildCallbackPayload(PaymentOrder $order, Transaction $transaction): array
    {
        return [
            'event' => Callback::EVENT_ORDER_COMPLETED,
            'order_id' => $order->id,
            'order_code' => $order->order_code,
            'amount' => $order->amount,
            'transaction' => [
                'sepay_ref_id' => $transaction->sepay_ref_id,
                'received_at' => $transaction->received_at?->toIso8601String(),
            ],
            'timestamp' => now()->timestamp,
        ];
    }
}
