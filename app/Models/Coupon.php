<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'cpn';

    protected $fillable = [
        'code',
        'description',
        'discount_type',
        'discount_value',
        'min_order_value',
        'max_discount',
        'usage_limit',
        'used_count',
        'valid_from',
        'valid_until',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'min_order_value' => 'decimal:2',
            'max_discount' => 'decimal:2',
            'usage_limit' => 'integer',
            'used_count' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function isValid(?float $subtotal = null): array
    {
        if (!$this->is_active) {
            return ['valid' => false, 'message' => 'Coupon is inactive.'];
        }

        $now = now();
        if ($this->valid_from && $now->lt($this->valid_from)) {
            return ['valid' => false, 'message' => 'Coupon is not yet active.'];
        }

        if ($this->valid_until && $now->gt($this->valid_until)) {
            return ['valid' => false, 'message' => 'Coupon has expired.'];
        }

        if ($this->usage_limit !== null && $this->used_count >= $this->usage_limit) {
            return ['valid' => false, 'message' => 'Coupon usage limit has been reached.'];
        }

        if ($subtotal !== null && (float)$this->min_order_value > 0 && $subtotal < (float)$this->min_order_value) {
            return [
                'valid' => false,
                'message' => 'Minimum order value of ' . (float)$this->min_order_value . ' is required for this coupon.',
            ];
        }

        return ['valid' => true, 'message' => null];
    }

    public function calculateDiscount(float $subtotal): float
    {
        if ($this->discount_type === 'percentage') {
            $discount = round(($subtotal * (float)$this->discount_value) / 100, 2);
            if ($this->max_discount !== null && $discount > (float)$this->max_discount) {
                $discount = (float)$this->max_discount;
            }
            return min($discount, $subtotal);
        }

        // Flat
        return min((float)$this->discount_value, $subtotal);
    }
}

