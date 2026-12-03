<?php

namespace App\Policies;

use App\Models\OrderReturn;
use App\Models\User;
use App\Support\OrderAccessHelper;

class OrderReturnPolicy
{
    public function view(User $user, OrderReturn $orderReturn): bool
    {
        if ($user->is_active && $user->isStaff()) {
            return true;
        }

        if ((int) $orderReturn->user_id === (int) $user->id) {
            return true;
        }

        return $orderReturn->order ? OrderAccessHelper::canAccessOrder($user, $orderReturn->order) : false;
    }
}
