<?php

namespace App\Support;

use Illuminate\Support\Str;

trait HasPublicId
{
    public static function bootHasPublicId(): void
    {
        static::creating(function ($model) {
            if (empty($model->public_id)) {
                $prefix = $model->publicIdPrefix ?? Str::lower(Str::snake(class_basename($model)));
                $model->public_id = $prefix . '-' . (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }
}
