<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Review;
use App\Support\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function index(Request $request)
    {
        $query = Review::with('product');

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $limit = min(max((int)$request->input('limit', 20), 1), 100);
        $paginated = $query->latest()->paginate($limit);

        $items = $paginated->getCollection()->map(fn($r) => [
            'id' => $r->public_id,
            'productId' => $r->product?->public_id,
            'productName' => $r->product?->name,
            'customerName' => $r->customer_name,
            'rating' => $r->rating,
            'title' => $r->title,
            'comment' => $r->comment,
            'date' => $r->date ? $r->date->format('Y-m-d') : $r->created_at->format('Y-m-d'),
            'verifiedPurchase' => (bool)$r->verified_purchase,
            'images' => $r->images ?: [],
            'helpfulCount' => $r->helpful_count,
            'isApproved' => (bool)$r->is_approved,
            'status' => $r->status,
        ])->values();

        return ApiResponse::success($items, 200, [
            'page' => $paginated->currentPage(),
            'limit' => $paginated->perPage(),
            'total' => $paginated->total(),
            'totalPages' => $paginated->lastPage(),
        ]);
    }

    public function approve(string $id)
    {
        $review = Review::where('public_id', $id)->orWhere('id', $id)->firstOrFail();
        $review->update(['is_approved' => true, 'status' => 'approved']);

        // Update product average rating & review count
        $this->syncProductRating($review->product_id);

        return ApiResponse::success([
            'id' => $review->public_id,
            'isApproved' => true,
        ]);
    }

    public function reject(string $id)
    {
        $review = Review::where('public_id', $id)->orWhere('id', $id)->firstOrFail();
        $review->update(['is_approved' => false, 'status' => 'rejected']);

        $this->syncProductRating($review->product_id);

        return ApiResponse::success([
            'id' => $review->public_id,
            'isApproved' => false,
        ]);
    }

    public function destroy(string $id)
    {
        $review = Review::where('public_id', $id)->orWhere('id', $id)->firstOrFail();
        $productId = $review->product_id;
        $review->delete();

        $this->syncProductRating($productId);

        return ApiResponse::success(['deleted' => true]);
    }

    private function syncProductRating(int $productId): void
    {
        $stats = Review::where('product_id', $productId)
            ->where('is_approved', true)
            ->selectRaw('COUNT(*) as total, AVG(rating) as avg_rating')
            ->first();

        \App\Models\Product::where('id', $productId)->update([
            'review_count' => $stats->total ?? 0,
            'rating' => round($stats->avg_rating ?? 5.0, 2),
        ]);
    }
}

