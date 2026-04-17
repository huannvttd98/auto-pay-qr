<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'bank_account_id',
        'sepay_ref_id',
        'amount',
        'transfer_content',
        'received_at',
        'matched_order_id',
        'raw_payload',
    ];

    protected $casts = [
        'amount' => 'integer',
        'received_at' => 'datetime',
        'raw_payload' => 'array',
    ];

    public function bankAccount(): BelongsTo
    {
        return $this->belongsTo(BankAccount::class);
    }

    public function matchedOrder(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'matched_order_id');
    }

    public function isMatched(): bool
    {
        return $this->matched_order_id !== null;
    }
}
