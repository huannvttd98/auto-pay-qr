<?php

namespace App\Console\Commands;

use App\Models\BankAccount;
use Illuminate\Console\Command;

class BankListCommand extends Command
{
    protected $signature = 'bank:list {--status= : Filter by status}';

    protected $description = 'List all bank accounts';

    public function handle(): int
    {
        $query = BankAccount::query();

        if ($status = $this->option('status')) {
            $query->where('status', $status);
        }

        $banks = $query->orderByDesc('priority')->orderBy('id')->get();

        if ($banks->isEmpty()) {
            $this->line('No bank accounts found.');
            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Bank', 'Number', 'Holder', 'Status', 'Priority'],
            $banks->map(fn ($b) => [
                $b->id,
                $b->bank_code,
                $b->account_number,
                $b->account_name,
                $b->status,
                $b->priority,
            ])->all()
        );

        return self::SUCCESS;
    }
}
