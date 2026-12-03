<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use HasPublicId;
    protected string $publicIdPrefix = 'stk';
    protected $fillable = ['inventory_id', 'movement_type', 'quantity', 'balance_before', 'balance_after', 'reference_type', 'reference_id', 'remarks', 'created_by'];
    public function inventory() { return $this->belongsTo(Inventory::class); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }
}
