<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;
use App\Support\OrderAccessHelper;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return OrderAccessHelper::canAccessOrder($user, $order);
    }

    public function cancel(User $user, Order $order): bool
    {
        return OrderAccessHelper::canAccessOrder($user, $order);
    }

    public function requestReturn(User $user, Order $order): bool
    {
        return OrderAccessHelper::canAccessOrder($user, $order);
    }
}
