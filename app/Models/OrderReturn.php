<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class OrderReturn extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'ret';

    protected $fillable = [
        'public_id',
        'return_number',
        'order_id',
        'user_id',
        'status',
        'items',
        'reason',
        'customer_notes',
        'images',
        'bank_details',
        'shiprocket_return_order_id',
        'shiprocket_return_shipment_id',
        'reverse_awb_code',
        'reverse_courier_name',
        'pickup_scheduled_date',
        'refund_amount',
        'refund_method',
        'refund_id',
        'refunded_at',
        'qc_status',
        'qc_notes',
        'admin_notes',
        'rejection_reason',
    ];

    protected $casts = [
        'items' => 'array',
        'images' => 'array',
        'bank_details' => 'encrypted:array',
        'refund_amount' => 'decimal:2',
        'pickup_scheduled_date' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function generateReturnNumber(string $orderNumber): string
    {
        $base = str_starts_with($orderNumber, 'SON-') ? substr($orderNumber, 4) : $orderNumber;
        return 'RET-' . $base . '-' . strtoupper(Str::random(3));
    }
}
