<?php

namespace App\Services;

use App\Models\PaymentOrder;
use RuntimeException;

class TransferContentGenerator
{
    private const RANDOM_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    private const MAX_ATTEMPTS = 5;

    public function generate(int $bankAccountId, string $orderCode): string
    {
        $prefix = config('autopay.transfer_content.prefix', 'APY');
        $randLen = (int) config('autopay.transfer_content.random_length', 4);
        $maxLen = (int) config('autopay.transfer_content.max_length', 25);

        $cleanedCode = $this->cleanOrderCode($orderCode);
        $reservedLength = strlen($prefix) + 1 + 1 + $randLen;
        $codeBudget = $maxLen - $reservedLength;
        if ($codeBudget < 1) {
            throw new RuntimeException('max_length is too small for configured prefix/random settings');
        }
        $cleanedCode = substr($cleanedCode, 0, $codeBudget);

        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $random = $this->randomString($randLen);
            $content = $prefix . ' ' . $cleanedCode . ' ' . $random;

            $exists = PaymentOrder::where('bank_account_id', $bankAccountId)
                ->where('transfer_content', $content)
                ->where('status', PaymentOrder::STATUS_PENDING)
                ->exists();

            if (! $exists) {
                return $content;
            }
        }

        throw new RuntimeException('Unable to generate a unique transfer content after retries');
    }

    private function cleanOrderCode(string $input): string
    {
        $upper = strtoupper($input);
        $stripped = preg_replace('/[^A-Z0-9]/', '', $upper) ?? '';
        return $stripped !== '' ? $stripped : 'ORDER';
    }

    private function randomString(int $length): string
    {
        $alphabet = self::RANDOM_ALPHABET;
        $max = strlen($alphabet) - 1;
        $out = '';
        for ($i = 0; $i < $length; $i++) {
            $out .= $alphabet[random_int(0, $max)];
        }
        return $out;
    }
}
