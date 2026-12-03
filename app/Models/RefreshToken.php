<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefreshToken extends Model
{
    protected $fillable = ['user_id','token_hash','expires_at','revoked_at','replaced_by_id','user_agent','ip_address'];
    protected function casts(): array { return ['expires_at'=>'datetime','revoked_at'=>'datetime']; }
    public function user() { return $this->belongsTo(User::class); }
    public function replacement() { return $this->belongsTo(self::class, 'replaced_by_id'); }
    public function isUsable(): bool { return !$this->revoked_at && $this->expires_at->isFuture(); }
}
