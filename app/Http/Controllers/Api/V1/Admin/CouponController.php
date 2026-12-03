<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function index()
    {
        $coupons = Coupon::latest()->get();
        return ApiResponse::success($coupons->map(fn($c) => $this->transform($c))->values());
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:50|unique:coupons,code',
            'description' => 'nullable|string',
            'discountType' => ['required', Rule::in(['percentage', 'flat', 'fixed'])],
            'discountValue' => 'required|numeric|min:0',
            'minOrderValue' => 'nullable|numeric|min:0',
            'maxDiscount' => 'nullable|numeric|min:0',
            'usageLimit' => 'nullable|integer|min:1',
            'validFrom' => 'nullable|date',
            'validUntil' => 'nullable|date|after_or_equal:validFrom',
            'isActive' => 'nullable|boolean',
        ]);

        $discountType = strtolower(trim($validated['discountType']));

        $coupon = Coupon::create([
            'code' => strtoupper(trim($validated['code'])),
            'description' => $validated['description'] ?? null,
            'discount_type' => $discountType,
            'discount_value' => $validated['discountValue'],
            'min_order_value' => $validated['minOrderValue'] ?? 0,
            'max_discount' => $validated['maxDiscount'] ?? null,
            'usage_limit' => $validated['usageLimit'] ?? null,
            'valid_from' => $validated['validFrom'] ?? null,
            'valid_until' => $validated['validUntil'] ?? null,
            'is_active' => $validated['isActive'] ?? true,
        ]);

        AuditLogger::log('admin.coupon_created', 'success', $request->user(), 'coupon', $coupon->public_id, [
            'code' => $coupon->code,
            'discount_type' => $coupon->discount_type,
        ], $request);

        return ApiResponse::success($this->transform($coupon), 201);
    }

    public function show(string $code)
    {
        $coupon = $this->resolveCoupon($code);
        return ApiResponse::success($this->transform($coupon));
    }

    public function update(Request $request, string $code)
    {
        $coupon = $this->resolveCoupon($code);

        $validated = $request->validate([
            'code' => ['sometimes', 'required', 'string', 'max:50', Rule::unique('coupons', 'code')->ignore($coupon->id)],
            'description' => 'nullable|string',
            'discountType' => ['sometimes', Rule::in(['percentage', 'flat', 'fixed'])],
            'discountValue' => 'sometimes|numeric|min:0',
            'minOrderValue' => 'nullable|numeric|min:0',
            'maxDiscount' => 'nullable|numeric|min:0',
            'usageLimit' => 'nullable|integer|min:1',
            'validFrom' => 'nullable|date',
            'validUntil' => 'nullable|date',
            'isActive' => 'nullable|boolean',
        ]);

        $data = [];
        if (isset($validated['code'])) $data['code'] = strtoupper(trim($validated['code']));
        if (array_key_exists('description', $validated)) $data['description'] = $validated['description'];
        if (isset($validated['discountType'])) $data['discount_type'] = strtolower(trim($validated['discountType']));
        if (isset($validated['discountValue'])) $data['discount_value'] = $validated['discountValue'];
        if (array_key_exists('minOrderValue', $validated)) $data['min_order_value'] = $validated['minOrderValue'];
        if (array_key_exists('maxDiscount', $validated)) $data['max_discount'] = $validated['maxDiscount'];
        if (array_key_exists('usageLimit', $validated)) $data['usage_limit'] = $validated['usageLimit'];
        if (array_key_exists('validFrom', $validated)) $data['valid_from'] = $validated['validFrom'];
        if (array_key_exists('validUntil', $validated)) $data['valid_until'] = $validated['validUntil'];
        if (isset($validated['isActive'])) $data['is_active'] = $validated['isActive'];

        $coupon->update($data);

        AuditLogger::log('admin.coupon_updated', 'success', $request->user(), 'coupon', $coupon->public_id, [
            'code' => $coupon->code,
            'fields' => array_keys($data),
        ], $request);

        return ApiResponse::success($this->transform($coupon));
    }

    public function destroy(Request $request, string $code)
    {
        $coupon = $this->resolveCoupon($code);
        $publicId = $coupon->public_id;
        $couponCode = $coupon->code;
        $coupon->delete();

        AuditLogger::log('admin.coupon_deleted', 'success', $request->user(), 'coupon', $publicId, [
            'code' => $couponCode,
        ], $request);

        return ApiResponse::success(['deleted' => true]);
    }

    private function resolveCoupon(string $code): Coupon
    {
        return Coupon::where('code', strtoupper(trim($code)))
            ->orWhere('public_id', $code)
            ->firstOrFail();
    }

    private function transform(Coupon $c): array
    {
        return [
            'id' => $c->public_id,
            'code' => $c->code,
            'description' => $c->description,
            'discountType' => $c->discount_type,
            'discountValue' => (float)$c->discount_value,
            'minOrderValue' => (float)$c->min_order_value,
            'maxDiscount' => $c->max_discount !== null ? (float)$c->max_discount : null,
            'usageLimit' => $c->usage_limit,
            'usedCount' => $c->used_count,
            'validFrom' => $c->valid_from?->toISOString(),
            'validUntil' => $c->valid_until?->toISOString(),
            'isActive' => $c->is_active,
        ];
    }
}

