<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HomepageSection extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'sec';

    protected $fillable = [
        'key',
        'title',
        'subtitle',
        'product_count',
        'display_order',
        'is_enabled',
        'filter_type',
        'filter_value',
    ];

    protected function casts(): array
    {
        return [
            'product_count' => 'integer',
            'display_order' => 'integer',
            'is_enabled' => 'boolean',
        ];
    }

    public function scopeEnabled($query)
    {
        return $query->where('is_enabled', true)->orderBy('display_order');
    }
}

