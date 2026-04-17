<?php

namespace App\Services;

use App\Models\BankAccount;

class VietQRGenerator
{
    private const BASE_URL = 'https://img.vietqr.io/image';

    public function imageUrl(BankAccount $bank, int $amount, string $transferContent, string $template = 'compact'): string
    {
        $path = sprintf('%s-%s-%s.png', $bank->bank_code, $bank->account_number, $template);
        $query = http_build_query([
            'amount' => $amount,
            'addInfo' => $transferContent,
            'accountName' => $bank->account_name,
        ]);

        return self::BASE_URL . '/' . $path . '?' . $query;
    }
}
