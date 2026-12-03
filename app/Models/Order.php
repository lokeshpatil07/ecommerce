<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'ord';

    protected $fillable = [
        'order_number',
        'user_id',
        'subtotal',
        'discount_total',
        'shipping_fee',
        'gift_box_fee',
        'grand_total',
        'coupon_applied',
        'shipping_address',
        'payment_method',
        'payment_status',
        'order_status',
        'tracking_number',
        'shipping_details',
        'payment_details',
        'idempotency_key',
        'idempotency_hash',
        'stock_reserved_at',
        'stock_released_at',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'gift_box_fee' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'shipping_address' => 'array',
            'shipping_details' => 'array',
            'payment_details' => 'array',
            'stock_reserved_at' => 'datetime',
            'stock_released_at' => 'datetime',
        ];
    }

    public function paymentAttempts()
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function returns()
    {
        return $this->hasMany(OrderReturn::class);
    }

    public static function generateOrderNumber(): string
    {
        do {
            $num = 'SON-' . random_int(100000, 999999);
        } while (static::where('order_number', $num)->exists());

        return $num;
    }
}

