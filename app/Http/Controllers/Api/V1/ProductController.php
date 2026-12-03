<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    /**
     * Browse, search and filter active products on the public storefront.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::query()
            ->where('status', 'active')
            ->with([
                'brand',
                'categories',
                'tags',
                'images',
                'variants.inventories',
            ]);

        // Filter by category
        if ($request->filled('categorySlug')) {
            $categorySlug = $request->input('categorySlug');
            $query->whereHas('categories', fn ($q) => $q->where('slug', $categorySlug));
        }

        // Filter by merchandising tag (e.g. anti-tarnish, bestseller)
        if ($request->filled('tag')) {
            $tag = $request->input('tag');
            $query->whereHas('tags', fn ($q) => $q->where('slug', $tag));
        }

        // Filter by promotional campaign (e.g. under-199)
        if ($request->filled('campaignSlug')) {
            $campaignSlug = $request->input('campaignSlug');
            $query->whereHas('campaigns', fn ($q) => $q->where('slug', $campaignSlug));
        }

        // Keyword search
        if ($request->filled('search')) {
            $term = '%' . $request->input('search') . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('sku', 'like', $term)
                    ->orWhere('description', 'like', $term);
            });
        }

        // Price range filters
        if ($request->filled('minPrice')) {
            $minPrice = (float)$request->input('minPrice');
            $query->whereRaw('COALESCE(sale_price, selling_price) >= ?', [$minPrice]);
        }
        if ($request->filled('maxPrice')) {
            $maxPrice = (float)$request->input('maxPrice');
            $query->whereRaw('COALESCE(sale_price, selling_price) <= ?', [$maxPrice]);
        }

        // Sorting
        $sortBy = $request->input('sortBy', 'recommended');
        match ($sortBy) {
            'price-asc' => $query->orderByRaw('COALESCE(sale_price, selling_price) asc'),
            'price-desc' => $query->orderByRaw('COALESCE(sale_price, selling_price) desc'),
            'rating' => $query->orderByDesc('rating')->orderByDesc('review_count'),
            'oldest' => $query->oldest('id'),
            default => $query->latest('id'),
        };

        $limit = min(max((int)$request->input('limit', 20), 1), 100);
        $paginator = $query->paginate($limit);

        return ApiResponse::success(
            ProductResource::collection($paginator->getCollection())->resolve(),
            200,
            [
                'page' => $paginator->currentPage(),
                'limit' => $paginator->perPage(),
                'total' => $paginator->total(),
                'totalPages' => $paginator->lastPage(),
            ]
        );
    }

    /**
     * Get single product detail by slug for the product page.
     */
    public function show(string $slug): JsonResponse
    {
        $product = Product::where('slug', $slug)
            ->where('status', 'active')
            ->with([
                'brand',
                'categories',
                'tags',
                'images',
                'variants.inventories',
            ])
            ->firstOrFail();

        return ApiResponse::success((new ProductResource($product))->resolve());
    }

    /**
     * Get related active products based on shared categories.
     */
    public function related(string $publicId, Request $request): JsonResponse
    {
        $product = Product::where('public_id', $publicId)
            ->where('status', 'active')
            ->firstOrFail();

        $categoryIds = $product->categories()->pluck('categories.id');
        $limit = min(max((int)$request->input('limit', 4), 1), 20);

        $relatedProducts = Product::where('status', 'active')
            ->whereKeyNot($product->id)
            ->whereHas('categories', fn ($q) => $q->whereIn('categories.id', $categoryIds))
            ->with([
                'brand',
                'categories',
                'tags',
                'images',
                'variants.inventories',
            ])
            ->limit($limit)
            ->get();

        return ApiResponse::success(ProductResource::collection($relatedProducts)->resolve());
    }
}
