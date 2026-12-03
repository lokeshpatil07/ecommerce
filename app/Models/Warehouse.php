<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'wh';
    protected $fillable = ['name', 'code', 'address', 'is_default', 'is_active'];
    protected function casts(): array { return ['is_default'=>'boolean','is_active'=>'boolean']; }
    public function inventories() { return $this->hasMany(Inventory::class); }
}
