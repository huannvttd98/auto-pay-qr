<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Callback extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUCCESS = 'success';
    public const STATUS_FAILED = 'failed';

    public const EVENT_ORDER_COMPLETED = 'order.completed';
    public const EVENT_ORDER_EXPIRED = 'order.expired';
    public const EVENT_ORDER_CANCELLED = 'order.cancelled';

    protected $fillable = [
        'order_id',
        'event_type',
        'payload',
        'status',
        'attempts',
        'next_retry_at',
        'last_error',
    ];

    protected $casts = [
        'payload' => 'array',
        'attempts' => 'integer',
        'next_retry_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(PaymentOrder::class, 'order_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(CallbackLog::class);
    }
}
