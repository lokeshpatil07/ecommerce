<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HeroSlide extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'hsl';

    protected $fillable = [
        'badge_text',
        'title',
        'subtitle',
        'desktop_image',
        'mobile_image',
        'cta_text',
        'cta_link',
        'display_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('display_order');
    }

    public function getDesktopImageAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }

    public function getMobileImageAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }
}
