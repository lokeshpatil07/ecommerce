<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Testimonial extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'tst';

    protected $fillable = [
        'author_name',
        'location',
        'rating',
        'content',
        'author_image',
        'display_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'display_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('display_order');
    }

    public function getAuthorImageAttribute(?string $value): ?string
    {
        return MediaHelper::publicUrl($value);
    }
}
