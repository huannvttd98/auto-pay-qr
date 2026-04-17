<?php

namespace App\Services;

use App\Models\BankAccount;
use RuntimeException;

class BankAccountSelector
{
    public function pick(?int $requestedId = null): BankAccount
    {
        if ($requestedId !== null) {
            $bank = BankAccount::where('id', $requestedId)
                ->where('status', BankAccount::STATUS_ACTIVE)
                ->first();
            if (! $bank) {
                throw new RuntimeException("Bank account #{$requestedId} not found or inactive");
            }
            return $bank;
        }

        $bank = BankAccount::where('status', BankAccount::STATUS_ACTIVE)
            ->orderByDesc('priority')
            ->orderBy('id')
            ->first();

        if (! $bank) {
            throw new RuntimeException('No active bank account available');
        }

        return $bank;
    }
}
