<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Coupon;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    public function getCart(Request $request)
    {
        $user = $request->user();
        $cartItems = CartItem::where('user_id', $user->id)->with(['product', 'variant'])->get();

        $couponCode = $cartItems->first()?->coupon_code;

        return ApiResponse::success($this->calculateCart($cartItems, $couponCode));
    }

    public function updateCart(Request $request)
    {
        $validated = $request->validate([
            'items' => 'required|array',
            'items.*.productId' => 'required|string',
            'items.*.variantId' => 'nullable|string',
            'items.*.quantity' => 'required|integer|min:0',
            'couponCode' => 'nullable|string',
        ]);

        $user = $request->user();

        DB::transaction(function () use ($user, $validated) {
            CartItem::where('user_id', $user->id)->delete();

            foreach ($validated['items'] as $item) {
                if ((int)$item['quantity'] <= 0) continue;

                $product = Product::where('public_id', $item['productId'])
                    ->orWhere('id', $item['productId'])
                    ->first();

                if (!$product) continue;

                $variant = null;
                if (!empty($item['variantId'])) {
                    $variant = ProductVariant::where('public_id', $item['variantId'])
                        ->orWhere('id', $item['variantId'])
                        ->where('product_id', $product->id)
                        ->first();
                }

                CartItem::create([
                    'user_id' => $user->id,
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'quantity' => (int)$item['quantity'],
                    'coupon_code' => $validated['couponCode'] ?? null,
                ]);
            }
        });

        $cartItems = CartItem::where('user_id', $user->id)->with(['product', 'variant'])->get();
        return ApiResponse::success($this->calculateCart($cartItems, $validated['couponCode'] ?? null));
    }

    private function calculateCart($cartItems, ?string $couponCode): array
    {
        $subtotal = 0;
        $items = [];

        foreach ($cartItems as $item) {
            $product = $item->product;
            if (!$product || $product->status !== 'active') continue;

            $variant = $item->variant;
            $price = (float)($variant ? $variant->price : ($product->sale_price ?? $product->selling_price));
            $lineTotal = round($price * $item->quantity, 2);
            $subtotal += $lineTotal;

            $image = $product->images()->first()?->url ?? $product->hover_image;
            if ($variant && !empty($variant->images) && is_array($variant->images)) {
                $image = $variant->images[0] ?? $image;
            }

            $items[] = [
                'productId' => $product->public_id,
                'variantId' => $variant?->public_id,
                'name' => $product->name,
                'variantName' => $variant?->name,
                'image' => MediaHelper::publicUrl($image),
                'price' => $price,
                'quantity' => $item->quantity,
                'lineTotal' => $lineTotal,
            ];
        }

        $discountTotal = 0;
        $couponApplied = null;
        if (!empty($couponCode)) {
            $coupon = Coupon::where('code', strtoupper(trim($couponCode)))->first();
            if ($coupon) {
                $check = $coupon->isValid($subtotal);
                if ($check['valid']) {
                    $discountTotal = $coupon->calculateDiscount($subtotal);
                    $couponApplied = $coupon->code;
                }
            }
        }

        $settings = StoreSetting::getPublicSettings();
        $freeThreshold = (float)($settings['freeShippingThreshold'] ?? 499);
        $eligible = max(0, $subtotal - $discountTotal);
        $shippingFee = ($eligible >= $freeThreshold || $subtotal === 0.0) ? 0 : 49;
        $grandTotal = round(max(0, $subtotal - $discountTotal + $shippingFee), 2);

        return [
            'items' => $items,
            'subtotal' => $subtotal,
            'discountTotal' => $discountTotal,
            'shippingFee' => $shippingFee,
            'grandTotal' => $grandTotal,
            'couponApplied' => $couponApplied,
            'freeShippingThreshold' => $freeThreshold,
        ];
    }
}

