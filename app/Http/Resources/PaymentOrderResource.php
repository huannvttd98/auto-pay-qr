<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $appUrl = rtrim(config('app.url'), '/');

        return [
            'order_id' => $this->id,
            'order_code' => $this->order_code,
            'amount' => (int) $this->amount,
            'transfer_content' => $this->transfer_content,
            'status' => $this->status,
            'bank' => $this->whenLoaded('bankAccount', fn () => [
                'code' => $this->bankAccount->bank_code,
                'account_number' => $this->bankAccount->account_number,
                'account_name' => $this->bankAccount->account_name,
            ]),
            'qr_url' => $this->qr_url,
            'payment_link' => $appUrl . '/p/' . $this->id,
            'callback_url' => $this->callback_url,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'matched_at' => $this->matched_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
