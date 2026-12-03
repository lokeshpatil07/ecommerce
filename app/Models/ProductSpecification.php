<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class ProductSpecification extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'spec';
    protected $fillable = ['product_id', 'specification_key', 'specification_value', 'display_order'];
    public function product() { return $this->belongsTo(Product::class); }
}
