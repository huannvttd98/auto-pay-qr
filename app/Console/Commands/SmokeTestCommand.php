<?php

namespace App\Console\Commands;

use App\Jobs\ProcessTransactionJob;
use App\Jobs\SendCallbackJob;
use App\Models\ApiKey;
use App\Models\BankAccount;
use App\Models\Callback;
use App\Models\CallbackLog;
use App\Models\Merchant;
use App\Models\PaymentOrder;
use App\Models\Transaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SmokeTestCommand extends Command
{
    protected $signature = 'test:smoke
                            {--api-url=http://127.0.0.1:8000 : Base URL of the running AutoPay instance}
                            {--keep : Keep created records (default: clean up)}';

    protected $description = 'Run a full end-to-end smoke test (requires the dev server to be running)';

    private array $createdIds = [];

    public function handle(): int
    {
        $baseUrl = rtrim((string) $this->option('api-url'), '/');

        $this->line("Base URL: {$baseUrl}");
        $this->newLine();

        $merchant = $this->step('Ensure merchant + API key + bank account', fn () => $this->ensureFixtures());
        $apiKey = $merchant['api_key'];
        $secret = $merchant['secret'];
        $merchantModel = $merchant['merchant'];
        $bank = $merchant['bank'];

        $orderId = $this->step('Create order via API', function () use ($baseUrl, $apiKey, $secret) {
            return $this->createOrder($baseUrl, $apiKey, $secret);
        });

        $transferContent = PaymentOrder::find($orderId)->transfer_content;

        $this->step('Send fake SePay webhook', function () use ($bank, $transferContent) {
            $this->dispatchWebhook($bank, $transferContent);
        });

        $this->step('Order should be matched', function () use ($orderId) {
            $order = PaymentOrder::findOrFail($orderId);
            if ($order->status !== 'matched') {
                throw new \RuntimeException("Expected matched, got {$order->status}");
            }
            $this->line("  matched_at={$order->matched_at} transaction_id={$order->transaction_id}");
        });

        $this->step('Callback was delivered', function () use ($orderId) {
            $cb = Callback::where('order_id', $orderId)->orderByDesc('id')->first();
            if (! $cb) {
                throw new \RuntimeException('No callback row found');
            }
            if ($cb->status !== 'success') {
                throw new \RuntimeException("Callback not successful: status={$cb->status}");
            }
            $log = CallbackLog::where('callback_id', $cb->id)->first();
            $this->line("  callback #{$cb->id} status=success http={$log?->http_code} duration={$log?->duration_ms}ms");
        });

        if (! $this->option('keep')) {
            $this->cleanup();
        }

        $this->newLine();
        $this->info('All smoke-test assertions passed.');
        return self::SUCCESS;
    }

    private function ensureFixtures(): array
    {
        $merchant = Merchant::where('code', 'smoke-test')->first();
        $secret = null;
        $apiKeyValue = null;

        if (! $merchant) {
            $secret = Str::random(48);
            $merchant = Merchant::create([
                'code' => 'smoke-test',
                'name' => 'Smoke Test',
                'email' => 'smoke@autopay.test',
                'status' => 'active',
                'webhook_url' => 'https://httpbin.org/post',
                'webhook_secret' => $secret,
            ]);
            $this->createdIds['merchant'] = $merchant->id;
        } else {
            $secret = $merchant->webhook_secret;
        }

        $apiKey = $merchant->apiKeys()->whereNull('revoked_at')->first();
        if (! $apiKey) {
            $plainSecret = Str::random(64);
            $apiKey = ApiKey::create([
                'merchant_id' => $merchant->id,
                'key' => 'apk_' . Str::random(32),
                'secret_encrypted' => $plainSecret,
            ]);
            $this->createdIds['api_key'] = $apiKey->id;
            $apiKeyValue = $plainSecret;
        } else {
            $apiKeyValue = $apiKey->secret_encrypted;
        }

        $bank = BankAccount::where('status', 'active')->orderByDesc('priority')->first();
        if (! $bank) {
            throw new \RuntimeException('No active bank account. Run: php artisan bank:add MB 0123456789 "NAME"');
        }

        return [
            'merchant' => $merchant,
            'api_key' => $apiKey->key,
            'secret' => $apiKeyValue,
            'bank' => $bank,
        ];
    }

    private function createOrder(string $baseUrl, string $apiKey, string $secret): string
    {
        $orderCode = 'SMOKE-' . Str::upper(Str::random(6));
        $body = json_encode(['order_code' => $orderCode, 'amount' => 123000]);
        $ts = (string) time();
        $sig = hash_hmac('sha256', $ts . '.' . $body, $secret);

        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
            'X-API-Key' => $apiKey,
            'X-Timestamp' => $ts,
            'X-Signature' => $sig,
        ])->withBody($body, 'application/json')->post("{$baseUrl}/api/v1/orders");

        if (! $response->successful()) {
            throw new \RuntimeException("Create order failed: HTTP {$response->status()} {$response->body()}");
        }

        $data = $response->json('data');
        $this->line("  order_id={$data['order_id']} transfer_content={$data['transfer_content']}");
        $this->createdIds['order'] = $data['order_id'];
        return $data['order_id'];
    }

    private function dispatchWebhook(BankAccount $bank, string $transferContent): void
    {
        $payload = [
            'id' => 'smoke-' . time(),
            'gateway' => $bank->bank_code,
            'transactionDate' => now()->toDateTimeString(),
            'accountNumber' => $bank->account_number,
            'content' => $transferContent,
            'transferType' => 'in',
            'transferAmount' => 123000,
            'referenceCode' => 'SMOKE' . time(),
        ];

        ProcessTransactionJob::dispatchSync($payload);
    }

    private function cleanup(): void
    {
        $this->step('Cleanup', function () {
            if (isset($this->createdIds['order'])) {
                $order = PaymentOrder::find($this->createdIds['order']);
                if ($order) {
                    Callback::where('order_id', $order->id)->delete();
                    Transaction::where('matched_order_id', $order->id)->update(['matched_order_id' => null]);
                    $order->delete();
                }
            }
            Transaction::where('sepay_ref_id', 'like', 'smoke-%')->delete();
        });
    }

    private function step(string $label, \Closure $fn)
    {
        $this->line("➜ {$label}");
        try {
            $result = $fn();
            $this->info("  OK");
            return $result;
        } catch (\Throwable $e) {
            $this->error("  FAIL: {$e->getMessage()}");
            throw $e;
        }
    }
}
