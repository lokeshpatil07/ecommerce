<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class Inventory extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'inv';
    protected $fillable = ['product_variant_id', 'warehouse_id', 'available_quantity', 'reserved_quantity', 'low_stock_threshold'];
    protected function casts(): array { return ['available_quantity'=>'integer','reserved_quantity'=>'integer','low_stock_threshold'=>'integer']; }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function movements() { return $this->hasMany(StockMovement::class); }
    public function getStockStatusAttribute(): string { $available=max(0,$this->available_quantity-$this->reserved_quantity); return $available<=0?'out_of_stock':($available<=$this->low_stock_threshold?'low_stock':'in_stock'); }
}
