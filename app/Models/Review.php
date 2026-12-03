<?php

namespace App\Models;

use App\Support\HasPublicId;
use App\Support\MediaHelper;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'rev';

    protected $fillable = [
        'product_id',
        'user_id',
        'customer_name',
        'rating',
        'title',
        'comment',
        'date',
        'verified_purchase',
        'images',
        'helpful_count',
        'is_approved',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'verified_purchase' => 'boolean',
            'images' => 'array',
            'helpful_count' => 'integer',
            'is_approved' => 'boolean',
            'date' => 'date',
        ];
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getImagesAttribute($value): array
    {
        $array = is_string($value) ? json_decode($value, true) : (is_array($value) ? $value : []);
        return MediaHelper::publicUrls($array ?: []);
    }
}
