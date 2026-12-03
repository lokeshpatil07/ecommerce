<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Category extends Model
{
    use HasPublicId, SoftDeletes;
    protected string $publicIdPrefix = 'cat';
    protected $fillable = ['name', 'slug', 'parent_id', 'description', 'image', 'banner_image', 'display_order', 'is_active', 'featured_in_nav'];
    protected function casts(): array { return ['is_active'=>'boolean','featured_in_nav'=>'boolean']; }
    public function parent() { return $this->belongsTo(self::class, 'parent_id'); }
    public function children() { return $this->hasMany(self::class, 'parent_id'); }
    public function products() { return $this->belongsToMany(Product::class); }

    public function getImageAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }

    public function getBannerImageAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }
}
