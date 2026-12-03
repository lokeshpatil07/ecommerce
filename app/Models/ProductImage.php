<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Model;

class ProductImage extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'img';
    protected $fillable = ['product_id', 'product_variant_id', 'url', 'alt_text', 'display_order', 'is_hover'];
    protected function casts(): array { return ['display_order'=>'integer','is_hover'=>'boolean']; }
    public function product() { return $this->belongsTo(Product::class); }
    public function variant() { return $this->belongsTo(ProductVariant::class, 'product_variant_id'); }

    public function getUrlAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }
}
