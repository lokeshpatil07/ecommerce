<?php

namespace App\Models;

use App\Support\HasPublicId;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasPublicId;

    public const STAFF_ROLES = [
        'super_admin',
        'admin',
        'catalog_manager',
        'order_manager',
        'support',
        'read_only',
    ];

    public const ROLE_PERMISSIONS = [
        'super_admin' => ['*'],
        'admin' => ['*'],
        'catalog_manager' => ['manage-catalog', 'manage-media', 'manage-coupons', 'view-analytics'],
        'order_manager' => ['manage-orders', 'manage-shipping', 'manage-refunds', 'view-analytics'],
        'support' => ['manage-orders', 'manage-reviews', 'view-analytics'],
        'read_only' => ['view-analytics'],
    ];

    protected string $publicIdPrefix = 'usr';

    protected $fillable = [
        'public_id',
        'name',
        'email',
        'phone',
        'password',
        'is_active',
        'last_login_at',
        'last_login_ip',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function refreshTokens()
    {
        return $this->hasMany(RefreshToken::class);
    }

    public function addresses()
    {
        return $this->hasMany(Address::class);
    }

    public function isStaff(): bool
    {
        return ($this->is_active ?? true) && in_array($this->role, self::STAFF_ROLES, true);
    }

    public function isAdmin(): bool
    {
        return $this->isStaff();
    }

    public function hasPermission(string $permission): bool
    {
        if (!$this->isStaff()) {
            return false;
        }

        $permissions = self::ROLE_PERMISSIONS[$this->role] ?? [];
        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }
}
