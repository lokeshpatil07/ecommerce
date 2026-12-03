<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Support\ApiResponse;
use App\Support\OrderAccessHelper;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    public function index(string $productId, Request $request)
    {
        $product = Product::where('public_id', $productId)
            ->orWhere('slug', $productId)
            ->firstOrFail();

        $query = Review::where('product_id', $product->id)
            ->where('is_approved', true);

        $limit = min(max((int)$request->input('limit', 10), 1), 50);
        $paginated = $query->latest()->paginate($limit);

        $items = $paginated->getCollection()->map(fn($r) => [
            'id' => $r->public_id,
            'productId' => $product->public_id,
            'productName' => $product->name,
            'customerName' => $r->customer_name,
            'rating' => $r->rating,
            'title' => $r->title,
            'comment' => $r->comment,
            'date' => $r->date ? $r->date->format('Y-m-d') : $r->created_at->format('Y-m-d'),
            'verifiedPurchase' => (bool)$r->verified_purchase,
            'images' => $r->images ?: [],
            'helpfulCount' => $r->helpful_count,
            'isApproved' => (bool)$r->is_approved,
        ])->values();

        return ApiResponse::success($items, 200, [
            'page' => $paginated->currentPage(),
            'limit' => $paginated->perPage(),
            'total' => $paginated->total(),
            'totalPages' => $paginated->lastPage(),
        ]);
    }

    public function store(string $productId, Request $request)
    {
        $product = Product::where('public_id', $productId)
            ->orWhere('slug', $productId)
            ->firstOrFail();

        $validated = $request->validate([
            'rating' => 'required|integer|min:1|max:5',
            'title' => 'nullable|string|max:190',
            'comment' => 'required|string|max:2000',
            'customerName' => 'required|string|max:150',
            'images' => 'nullable|array|max:5',
            'images.*' => ['url:http,https', 'max:2048'],
        ]);

        $user = OrderAccessHelper::resolveUser($request);
        $hasPurchased = false;
        if ($user) {
            $hasPurchased = Order::where('user_id', $user->id)
                ->where(function ($q) {
                    $q->where('payment_status', 'paid')
                        ->orWhere('order_status', 'delivered');
                })
                ->whereHas('items', fn ($q) => $q->where('product_id', $product->id))
                ->exists();
        }

        $review = Review::create([
            'product_id' => $product->id,
            'user_id' => $user?->id,
            'customer_name' => $validated['customerName'],
            'rating' => $validated['rating'],
            'title' => $validated['title'] ?? null,
            'comment' => $validated['comment'],
            'date' => now()->toDateString(),
            'verified_purchase' => $hasPurchased,
            'images' => $validated['images'] ?? [],
            'helpful_count' => 0,
            'is_approved' => false,
            'status' => 'pending',
        ]);

        return ApiResponse::success([
            'id' => $review->public_id,
            'isApproved' => false,
            'message' => 'Review submitted for moderation',
        ], 201);
    }
}

