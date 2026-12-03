<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'cmp';

    protected $fillable = [
        'title',
        'slug',
        'description',
        'banner_desktop',
        'banner_mobile',
        'status',
        'start_date',
        'end_date',
        'discount_percentage',
        'display_order',
    ];

    protected function casts(): array
    {
        return [
            'discount_percentage' => 'decimal:2',
            'display_order' => 'integer',
            'start_date' => 'datetime',
            'end_date' => 'datetime',
        ];
    }

    public function products()
    {
        return $this->belongsToMany(Product::class)->withPivot('display_order')->withTimestamps()->orderByPivot('display_order');
    }

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }
}

