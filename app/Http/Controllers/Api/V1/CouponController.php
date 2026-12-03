<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Support\ApiResponse;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    public function validateCoupon(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string',
            'subtotal' => 'nullable|numeric|min:0',
        ]);

        $code = strtoupper(trim($validated['code']));
        $subtotal = isset($validated['subtotal']) ? (float)$validated['subtotal'] : null;

        $coupon = Coupon::where('code', $code)->first();

        if (!$coupon) {
            return ApiResponse::error('COUPON_NOT_FOUND', 'Coupon code is invalid.', 404);
        }

        $check = $coupon->isValid($subtotal);
        if (!$check['valid']) {
            return ApiResponse::error('COUPON_INVALID', $check['message'], 422);
        }

        $discountAmount = $subtotal !== null ? $coupon->calculateDiscount($subtotal) : 0;
        $finalSubtotal = $subtotal !== null ? max(0, round($subtotal - $discountAmount, 2)) : 0;

        return ApiResponse::success([
            'code' => $coupon->code,
            'description' => $coupon->description,
            'discountType' => $coupon->discount_type,
            'discountValue' => (float)$coupon->discount_value,
            'discountAmount' => $discountAmount,
            'minOrderValue' => (float)$coupon->min_order_value,
            'maxDiscount' => $coupon->max_discount !== null ? (float)$coupon->max_discount : null,
            'finalSubtotal' => $finalSubtotal,
            'isActive' => $coupon->is_active,
        ]);
    }
}

