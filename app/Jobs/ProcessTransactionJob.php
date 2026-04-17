<?php

namespace App\Jobs;

use App\Models\BankAccount;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessTransactionJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(public array $payload)
    {
    }

    public function handle(): void
    {
        $type = $this->payload['transferType'] ?? null;
        if ($type !== 'in') {
            return;
        }

        $sepayId = (string) ($this->payload['id'] ?? '');
        $accountNumber = (string) ($this->payload['accountNumber'] ?? '');
        $amount = (int) ($this->payload['transferAmount'] ?? 0);
        $content = trim((string) ($this->payload['content'] ?? ''));

        if ($sepayId === '' || $accountNumber === '' || $amount <= 0) {
            Log::channel('webhook')->warning('Skipping SePay payload with missing fields', $this->payload);
            return;
        }

        $bank = BankAccount::where('account_number', $accountNumber)->first();
        if (! $bank) {
            Log::channel('webhook')->warning('Received transaction for unknown bank account', [
                'account' => $accountNumber,
                'sepay_id' => $sepayId,
            ]);
            return;
        }

        if (Transaction::where('sepay_ref_id', $sepayId)->exists()) {
            return;
        }

        $receivedAt = isset($this->payload['transactionDate'])
            ? Carbon::parse($this->payload['transactionDate'])
            : now();

        $transaction = Transaction::create([
            'bank_account_id' => $bank->id,
            'sepay_ref_id' => $sepayId,
            'amount' => $amount,
            'transfer_content' => $content,
            'received_at' => $receivedAt,
            'raw_payload' => $this->payload,
        ]);

        Log::channel('webhook')->info('Transaction stored', [
            'id' => $transaction->id,
            'sepay_id' => $sepayId,
            'amount' => $amount,
        ]);

        MatchTransactionJob::dispatch($transaction->id);
    }
}
