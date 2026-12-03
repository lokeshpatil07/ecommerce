<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StoreSetting extends Model
{
    protected $fillable = [
        'key',
        'value',
        'group',
        'is_public',
    ];

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
        ];
    }

    public static function getPublicSettings(): array
    {
        $defaults = [
            'brandName' => 'Sonaraa.',
            'tagline' => 'India’s Favourite 18K Anti-Tarnish Everyday Luxury Jewellery',
            'supportEmail' => 'care@sonaraa.com',
            'supportPhone' => '+91 98765 43210',
            'freeShippingThreshold' => 499,
            'currencySymbol' => '₹',
            'instagramHandle' => '@sonaraa.jewels',
            'codAvailable' => true,
            'giftBoxPrice' => 99,
        ];

        $settings = static::where('is_public', true)->pluck('value', 'key')->toArray();

        foreach ($settings as $k => $v) {
            $decoded = json_decode($v, true);
            $defaults[$k] = (json_last_error() === JSON_ERROR_NONE) ? $decoded : $v;
        }

        return $defaults;
    }

    public static function setSetting(string $key, mixed $value, string $group = 'general', bool $isPublic = true): self
    {
        $val = is_scalar($value) ? (string)$value : json_encode($value);
        return static::updateOrCreate(
            ['key' => $key],
            ['value' => $val, 'group' => $group, 'is_public' => $isPublic]
        );
    }
}

