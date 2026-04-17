<?php

namespace App\Console\Commands;

use App\Models\BankAccount;
use Illuminate\Console\Command;

class BankAddCommand extends Command
{
    protected $signature = 'bank:add
                            {bank_code : Short code of the bank (e.g. MB, VCB, TPB)}
                            {account_number : Account number}
                            {account_name : Account holder name}
                            {--priority=0 : Selection priority (higher = preferred)}';

    protected $description = 'Add a new bank account to the receiving pool';

    public function handle(): int
    {
        $bankCode = strtoupper($this->argument('bank_code'));
        $accountNumber = $this->argument('account_number');

        $exists = BankAccount::where('bank_code', $bankCode)
            ->where('account_number', $accountNumber)
            ->exists();

        if ($exists) {
            $this->error("Bank account {$bankCode} / {$accountNumber} already exists.");
            return self::FAILURE;
        }

        $bank = BankAccount::create([
            'bank_code' => $bankCode,
            'account_number' => $accountNumber,
            'account_name' => $this->argument('account_name'),
            'status' => BankAccount::STATUS_ACTIVE,
            'priority' => (int) $this->option('priority'),
        ]);

        $this->info('Bank account added.');
        $this->table(['Field', 'Value'], [
            ['ID', $bank->id],
            ['Bank', $bank->bank_code],
            ['Number', $bank->account_number],
            ['Holder', $bank->account_name],
            ['Status', $bank->status],
            ['Priority', $bank->priority],
        ]);

        return self::SUCCESS;
    }
}
