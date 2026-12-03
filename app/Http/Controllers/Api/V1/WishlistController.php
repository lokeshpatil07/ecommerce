<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\WishlistItem;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class WishlistController extends Controller
{
    public function getWishlist(Request $request)
    {
        $user = $request->user();
        $productIds = WishlistItem::where('user_id', $user->id)
            ->with('product')
            ->get()
            ->map(fn($w) => $w->product?->public_id)
            ->filter()
            ->values();

        return ApiResponse::success(['productIds' => $productIds]);
    }

    public function updateWishlist(Request $request)
    {
        $validated = $request->validate([
            'productIds' => 'required|array',
            'productIds.*' => 'required|string',
        ]);

        $user = $request->user();

        $products = Product::whereIn('public_id', $validated['productIds'])->get();

        DB::transaction(function () use ($user, $products) {
            WishlistItem::where('user_id', $user->id)->delete();

            foreach ($products as $p) {
                WishlistItem::create([
                    'user_id' => $user->id,
                    'product_id' => $p->id,
                ]);
            }
        });

        $productIds = $products->pluck('public_id')->values();

        return ApiResponse::success(['productIds' => $productIds]);
    }
}

