<?php

namespace App\Jobs;

use App\Models\Callback;
use App\Models\CallbackLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class SendCallbackJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public int $callbackId)
    {
    }

    public function handle(): void
    {
        $lock = Cache::lock('callback:send:' . $this->callbackId, 30);
        if (! $lock->get()) {
            return;
        }

        try {
            $callback = Callback::with('order.merchant')->find($this->callbackId);

            if (! $callback || $callback->status !== Callback::STATUS_PENDING) {
                return;
            }

            $order = $callback->order;
            $merchant = $order?->merchant;
            $url = $order?->callback_url ?: $merchant?->webhook_url;

            if (! $url || ! $merchant?->webhook_secret) {
                $this->markFailed($callback, 'No callback URL or webhook secret configured');
                return;
            }

            $attempt = $callback->attempts + 1;
            $body = json_encode($callback->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $timestamp = (string) now()->timestamp;
            $deliveryId = (string) Str::uuid();
            $signature = hash_hmac('sha256', $timestamp . '.' . $body, $merchant->webhook_secret);

            $start = microtime(true);
            $httpCode = null;
            $responseBody = null;
            $error = null;

            try {
                $response = Http::timeout((int) config('autopay.callback.timeout', 10))
                    ->withHeaders([
                        'Content-Type' => 'application/json',
                        'X-AutoPay-Event' => $callback->event_type,
                        'X-AutoPay-Delivery' => $deliveryId,
                        'X-AutoPay-Timestamp' => $timestamp,
                        'X-AutoPay-Signature' => $signature,
                    ])
                    ->withBody($body, 'application/json')
                    ->post($url);

                $httpCode = $response->status();
                $responseBody = Str::limit($response->body(), 2000, '');
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }

            $durationMs = (int) ((microtime(true) - $start) * 1000);

            CallbackLog::create([
                'callback_id' => $callback->id,
                'attempt' => $attempt,
                'http_code' => $httpCode,
                'response_body' => $responseBody ?? $error,
                'duration_ms' => $durationMs,
                'created_at' => now(),
            ]);

            $success = $httpCode !== null && $httpCode >= 200 && $httpCode < 300;

            Log::channel('callback')->info('Callback attempt', [
                'callback_id' => $callback->id,
                'order_id' => $callback->order_id,
                'attempt' => $attempt,
                'http_code' => $httpCode,
                'duration_ms' => $durationMs,
                'success' => $success,
            ]);

            if ($success) {
                $callback->forceFill([
                    'status' => Callback::STATUS_SUCCESS,
                    'attempts' => $attempt,
                    'next_retry_at' => null,
                    'last_error' => null,
                ])->save();
                return;
            }

            $this->scheduleRetry($callback, $attempt, $error ?? "HTTP {$httpCode}");
        } finally {
            $lock->release();
        }
    }

    private function scheduleRetry(Callback $callback, int $attempt, string $lastError): void
    {
        $delays = (array) config('autopay.callback.retry_delays', [60, 300, 900, 3600, 21600]);

        if ($attempt > count($delays)) {
            $this->markFailed($callback, $lastError, $attempt);
            return;
        }

        $callback->forceFill([
            'status' => Callback::STATUS_PENDING,
            'attempts' => $attempt,
            'next_retry_at' => now()->addSeconds($delays[$attempt - 1]),
            'last_error' => Str::limit($lastError, 500, ''),
        ])->save();
    }

    private function markFailed(Callback $callback, string $lastError, ?int $attempts = null): void
    {
        $callback->forceFill([
            'status' => Callback::STATUS_FAILED,
            'attempts' => $attempts ?? $callback->attempts,
            'next_retry_at' => null,
            'last_error' => Str::limit($lastError, 500, ''),
        ])->save();

        Log::channel('callback')->warning('Callback permanently failed', [
            'callback_id' => $callback->id,
            'order_id' => $callback->order_id,
            'attempts' => $callback->attempts,
            'last_error' => $callback->last_error,
        ]);
    }
}
