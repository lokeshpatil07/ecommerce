<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class Tag extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'tag';
    protected $fillable = ['name', 'slug'];
    public function products() { return $this->belongsToMany(Product::class); }
}
