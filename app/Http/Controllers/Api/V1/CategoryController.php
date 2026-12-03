<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CategoryController extends Controller
{
    /**
     * List all active top-level categories and their subcategories.
     */
    public function index(): JsonResponse
    {
        $categories = Category::where('is_active', true)
            ->whereNull('parent_id')
            ->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('display_order')])
            ->orderBy('display_order')
            ->get();

        $data = $categories->map(fn (Category $c) => $this->shapeCategory($c))->values();

        return ApiResponse::success($data);
    }

    /**
     * Get single category details by slug with its active products.
     */
    public function show(string $slug): JsonResponse
    {
        $category = Category::where('slug', $slug)
            ->where('is_active', true)
            ->with([
                'children' => fn ($q) => $q->where('is_active', true)->orderBy('display_order'),
                'products' => fn ($q) => $q->where('status', 'active'),
            ])
            ->firstOrFail();

        return ApiResponse::success($this->shapeCategory($category, true));
    }

    /**
     * Shape Category model for public API response.
     */
    private function shapeCategory(Category $category, bool $withProducts = false): array
    {
        $data = [
            'id' => $category->public_id,
            'name' => $category->name,
            'slug' => $category->slug,
            'image' => $category->image,
            'bannerImage' => $category->banner_image,
            'description' => $category->description,
            'displayOrder' => $category->display_order,
            'isActive' => (bool)$category->is_active,
            'featuredInNav' => (bool)$category->featured_in_nav,
            'subcategories' => $category->children->map(fn (Category $sub) => [
                'id' => $sub->public_id,
                'name' => $sub->name,
                'slug' => $sub->slug,
            ])->values(),
        ];

        if ($withProducts && $category->relationLoaded('products')) {
            $data['products'] = $category->products->map(fn ($product) => [
                'id' => $product->public_id,
                'name' => $product->name,
                'slug' => $product->slug,
            ])->values();
        }

        return $data;
    }
}
