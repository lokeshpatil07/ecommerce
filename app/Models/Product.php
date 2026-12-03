<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasPublicId, SoftDeletes;
    protected string $publicIdPrefix = 'prod';
    protected $fillable = ['category_id', 'brand_id', 'name', 'slug', 'sku', 'short_description', 'description', 'mrp', 'selling_price', 'sale_price', 'rating', 'review_count', 'status', 'hover_image', 'highlights', 'specifications', 'shipping', 'seo', 'track_inventory', 'low_stock_threshold'];
    protected function casts(): array { return ['mrp'=>'decimal:2','selling_price'=>'decimal:2','sale_price'=>'decimal:2','rating'=>'decimal:2','highlights'=>'array','specifications'=>'array','shipping'=>'array','seo'=>'array','track_inventory'=>'boolean']; }
    public function categories() { return $this->belongsToMany(Category::class); }
    public function campaigns() { return $this->belongsToMany(Campaign::class)->withPivot('display_order')->withTimestamps(); }
    public function brand() { return $this->belongsTo(Brand::class); }
    public function tags() { return $this->belongsToMany(Tag::class); }
    public function variants() { return $this->hasMany(ProductVariant::class); }
    public function images() { return $this->hasMany(ProductImage::class)->orderBy('display_order'); }
    public function specifications() { return $this->hasMany(ProductSpecification::class)->orderBy('display_order'); }
    public function getStockStatusAttribute(): string { $qty=$this->relationLoaded('variants') ? $this->variants->sum(fn($v)=>$v->inventories->sum(fn($i)=>max(0,$i->available_quantity-$i->reserved_quantity))) : 0; return $qty<=0?'out_of_stock':($qty<=$this->low_stock_threshold?'low_stock':'in_stock'); }
    public function inventories() { return $this->hasManyThrough(Inventory::class, ProductVariant::class); }

    public function getHoverImageAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }
}
