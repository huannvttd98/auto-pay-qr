<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CallbackLog extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'callback_id',
        'attempt',
        'http_code',
        'response_body',
        'duration_ms',
        'created_at',
    ];

    protected $casts = [
        'attempt' => 'integer',
        'http_code' => 'integer',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
    ];

    public function callback(): BelongsTo
    {
        return $this->belongsTo(Callback::class);
    }
}
