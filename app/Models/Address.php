<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Address extends Model
{
    use HasFactory, HasPublicId;

    protected string $publicIdPrefix = 'addr';

    protected $fillable = [
        'public_id',
        'user_id',
        'type',
        'full_name',
        'phone',
        'alternate_phone',
        'email',
        'address_line1',
        'address_line2',
        'landmark',
        'city',
        'state',
        'pincode',
        'country',
        'is_default',
    ];

    protected $casts = [
        'is_default' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
