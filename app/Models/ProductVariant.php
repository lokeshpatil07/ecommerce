<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Model;

class ProductVariant extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'var';
    protected $fillable = ['product_id', 'name', 'sku', 'color_name', 'color_hex', 'price', 'mrp', 'attributes', 'images', 'status'];
    protected function casts(): array { return ['price'=>'decimal:2','mrp'=>'decimal:2','attributes'=>'array','images'=>'array']; }
    public function product() { return $this->belongsTo(Product::class); }
    public function inventories() { return $this->hasMany(Inventory::class); }
    public function getStockStatusAttribute(): string { $qty=$this->inventories->sum(fn($i)=>max(0,$i->available_quantity-$i->reserved_quantity)); return $qty<=0?'out_of_stock':($qty<=(int)($this->product?->low_stock_threshold ?? 5)?'low_stock':'in_stock'); }

    public function getImagesAttribute($value): array
    {
        $array = is_string($value) ? json_decode($value, true) : (is_array($value) ? $value : []);
        return MediaHelper::publicUrls($array ?: []);
    }
}
