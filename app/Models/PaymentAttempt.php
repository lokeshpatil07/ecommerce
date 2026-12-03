<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    use HasPublicId;

    protected string $publicIdPrefix = 'payatt';

    protected $fillable = [
        'order_id',
        'provider',
        'gateway_order_id',
        'gateway_payment_id',
        'idempotency_key',
        'amount_paise',
        'currency',
        'status',
        'error_code',
        'error_message',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount_paise' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
