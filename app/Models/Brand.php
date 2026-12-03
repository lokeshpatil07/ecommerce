<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'brand';
    protected $fillable = ['name', 'slug', 'logo', 'is_active'];
    protected function casts(): array { return ['is_active'=>'boolean']; }
    public function products() { return $this->belongsMany(Product::class); }

    public function getLogoAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }
}
