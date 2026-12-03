<?php

namespace App\Providers;

use App\Models\Address;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\User;
use App\Policies\AddressPolicy;
use App\Policies\OrderPolicy;
use App\Policies\OrderReturnPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        Gate::policy(Order::class, OrderPolicy::class);
        Gate::policy(Address::class, AddressPolicy::class);
        Gate::policy(OrderReturn::class, OrderReturnPolicy::class);

        Gate::define('admin', fn (User $user) => $user->isStaff());

        $permissions = [
            'manage-catalog',
            'manage-orders',
            'manage-refunds',
            'manage-coupons',
            'manage-settings',
            'manage-shipping',
            'manage-reviews',
            'view-analytics',
            'manage-media',
        ];

        foreach ($permissions as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        // Restrict API docs to local/testing environments or authenticated staff in production
        Gate::define('viewApiDocs', function (?User $user = null) {
            if (app()->environment('local', 'testing')) {
                return true;
            }
            return $user !== null && $user->isStaff();
        });
    }
}
