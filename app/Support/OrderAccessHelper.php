<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Request;

class OrderAccessHelper
{
    /**
     * Resolve an order for public/customer routes without exposing sequential integer IDs.
     */
    public static function findPublicOrder(string $identifier, array $with = []): Order
    {
        $query = Order::query();
        if (!empty($with)) {
            $query->with($with);
        }

        return $query->where(function ($q) use ($identifier) {
            $q->where('public_id', $identifier)
                ->orWhere('order_number', $identifier);
        })->firstOrFail();
    }

    /**
     * Resolve an order for admin routes (supports public_id, order_number, or numeric id).
     */
    public static function findAdminOrder(string $identifier, array $with = []): Order
    {
        $query = Order::query();
        if (!empty($with)) {
            $query->with($with);
        }

        return $query->where(function ($q) use ($identifier) {
            $q->where('public_id', $identifier)
                ->orWhere('order_number', $identifier);
            if (ctype_digit($identifier)) {
                $q->orWhere('id', (int) $identifier);
            }
        })->firstOrFail();
    }

    /**
     * Check whether an authenticated user is allowed to access the given order.
     */
    public static function canAccessOrder(?User $user, Order $order): bool
    {
        if (!$user || $user->is_active === false) {
            return false;
        }

        if ($user->isStaff()) {
            return true;
        }

        if ($order->user_id !== null && (int) $order->user_id === (int) $user->id) {
            return true;
        }

        // Only match guest/email-linked orders if the user's email is verified
        $orderEmail = strtolower(trim((string) ($order->shipping_address['email'] ?? '')));
        if ($order->user_id === null && $user->hasVerifiedEmail() && !empty($user->email) && $orderEmail !== '') {
            return strtolower(trim($user->email)) === $orderEmail;
        }

        return false;
    }

    /**
     * Verify guest ownership of an order via exact email or full 10-digit phone match.
     */
    public static function verifyGuestOrder(Order $order, ?string $email, ?string $phone): bool
    {
        $guestEmail = strtolower(trim((string) $email));
        $orderEmail = strtolower(trim((string) ($order->shipping_address['email'] ?? '')));

        if ($guestEmail !== '' && $orderEmail !== '' && hash_equals($orderEmail, $guestEmail)) {
            return true;
        }

        $guestPhone = preg_replace('/\D/', '', (string) $phone);
        $orderPhone = preg_replace('/\D/', '', (string) ($order->shipping_address['phone'] ?? ''));

        if (strlen($guestPhone) >= 10 && strlen($orderPhone) >= 10) {
            return hash_equals(substr($orderPhone, -10), substr($guestPhone, -10));
        }

        return false;
    }

    /**
     * Normalize email for consistent lookup and duplicate prevention.
     */
    public static function normalizeEmail(?string $email): string
    {
        return strtolower(trim((string) $email));
    }

    /**
     * Extract authenticated user from request using Sanctum or default guard.
     */
    public static function resolveUser(Request $request): ?User
    {
        return $request->user('sanctum') ?? $request->user();
    }
}
