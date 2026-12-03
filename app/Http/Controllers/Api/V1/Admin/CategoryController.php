<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Models\Category;
use App\Rules\ValidImageOrUrl;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    /**
     * Display a listing of the categories with pagination and context menu metadata.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Category::query()
            ->when($request->boolean('rootOnly') || $request->boolean('onlyParents') || $request->input('view') === 'root', function ($q) {
                $q->whereNull('parent_id');
            })
            ->when($request->filled('parentId'), function ($q) use ($request) {
                $parentRef = $request->input('parentId');
                $parent = Category::withTrashed()
                    ->where('public_id', $parentRef)
                    ->orWhere('id', $parentRef)
                    ->orWhere('slug', $parentRef)
                    ->first();
                $q->where('parent_id', $parent?->id ?? 0);
            })
            ->with([
                'parent',
                'children' => fn ($q) => $q->withCount('products')->orderBy('display_order'),
            ])
            ->withCount(['products', 'children'])
            ->when($request->has('isActive'), function ($q) use ($request) {
                $q->where('is_active', filter_var($request->input('isActive'), FILTER_VALIDATE_BOOLEAN));
            })
            ->when($request->has('featuredInNav'), function ($q) use ($request) {
                $q->where('featured_in_nav', filter_var($request->input('featuredInNav'), FILTER_VALIDATE_BOOLEAN));
            })
            ->when($request->filled('search'), function ($q) use ($request) {
                $term = $request->input('search');
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', "%{$term}%")
                        ->orWhere('slug', 'like', "%{$term}%");
                });
            });

        // Sorting: default to 'latest' so newly created categories appear at the very top (first)
        $sortBy = $request->input('sortBy', 'latest');
        $sortOrder = strtolower($request->input('sortOrder', in_array($sortBy, ['latest', 'newest', 'created_at']) ? 'desc' : 'asc'));

        match ($sortBy) {
            'latest', 'newest' => $query->orderBy('id', 'desc'),
            'oldest' => $query->orderBy('id', 'asc'),
            'display_order', 'displayOrder' => $query->orderBy('display_order', $sortOrder === 'desc' ? 'desc' : 'asc')->orderBy('id', 'desc'),
            'name' => $query->orderBy('name', $sortOrder),
            'products_count', 'productCount' => $query->orderBy('products_count', $sortOrder),
            'created_at' => $query->orderBy('created_at', $sortOrder)->orderBy('id', 'desc'),
            default => $query->orderBy('id', 'desc'),
        };

        // Support unpaginated if explicitly requested via paginate=false, all=true, limit=-1, or limit=0
        if ($request->input('paginate') === 'false' || $request->boolean('all') || $request->input('limit') === '-1' || (int)$request->input('limit') === 0) {
            $categories = $query->get();
            return ApiResponse::success(
                CategoryResource::collection($categories)->resolve(),
                200,
                [
                    'page' => 1,
                    'limit' => $categories->count(),
                    'total' => $categories->count(),
                    'totalPages' => 1,
                    'hasContextMenu' => true,
                ]
            );
        }

        // Default: Paginated list
        $limit = min(max((int)$request->input('limit', $request->input('perPage', 15)), 1), 100);
        $paginator = $query->paginate($limit);

        return ApiResponse::success(
            CategoryResource::collection($paginator->getCollection())->resolve(),
            200,
            [
                'page' => $paginator->currentPage(),
                'limit' => $paginator->perPage(),
                'total' => $paginator->total(),
                'totalPages' => $paginator->lastPage(),
                'hasContextMenu' => true,
            ]
        );
    }

    /**
     * Display the specified category.
     */
    public function show(string $publicId): JsonResponse
    {
        $category = Category::where(function ($query) use ($publicId) {
            $query->where('public_id', $publicId)
                ->orWhere('slug', $publicId);
            if (is_numeric($publicId)) {
                $query->orWhere('id', (int)$publicId);
            }
        })
            ->with(['parent', 'children', 'products'])
            ->withCount('products')
            ->firstOrFail();

        return ApiResponse::success((new CategoryResource($category))->resolve());
    }

    /**
     * Store a newly created category in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:170'],
            'image' => ['nullable', new ValidImageOrUrl()],
            'bannerImage' => ['nullable', new ValidImageOrUrl()],
            'description' => ['nullable', 'string', 'max:2000'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
            'featuredInNav' => ['nullable', 'boolean'],
            'parentId' => ['nullable'],
            'subcategories' => ['nullable', 'array'],
            'subcategories.*.name' => ['required_with:subcategories', 'string', 'max:150'],
            'subcategories.*.slug' => ['nullable', 'string', 'max:170'],
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('media/categories', 'public');
            $validated['image'] = MediaHelper::publicUrl($path);
        } elseif (isset($validated['image'])) {
            $validated['image'] = MediaHelper::publicUrl($validated['image']);
        }

        if ($request->hasFile('bannerImage')) {
            $path = $request->file('bannerImage')->store('media/categories', 'public');
            $validated['bannerImage'] = MediaHelper::publicUrl($path);
        } elseif (isset($validated['bannerImage'])) {
            $validated['bannerImage'] = MediaHelper::publicUrl($validated['bannerImage']);
        }

        try {
            $category = DB::transaction(function () use ($validated) {
                $baseSlug = !empty($validated['slug']) ? Str::slug($validated['slug']) : Str::slug($validated['name']);
                if (empty($baseSlug)) {
                    $baseSlug = 'category';
                }

                $slug = $baseSlug;
                $counter = 1;
                while (Category::withTrashed()->where('slug', $slug)->exists()) {
                    $trashed = Category::onlyTrashed()->where('slug', $slug)->first();
                    if ($trashed) {
                        try {
                            $trashed->forceDelete();
                            break;
                        } catch (\Throwable) {
                            $trashed->update(['slug' => $slug . '-deleted-' . $trashed->id . '-' . time()]);
                            break;
                        }
                    }
                    $slug = "{$baseSlug}-{$counter}";
                    $counter++;
                }

                $parentId = null;
                if (!empty($validated['parentId'])) {
                    $parentRef = $validated['parentId'];
                    $parent = Category::withTrashed()
                        ->where('public_id', $parentRef)
                        ->orWhere('slug', $parentRef)
                        ->when(is_numeric($parentRef), fn ($q) => $q->orWhere('id', (int)$parentRef))
                        ->first();
                    $parentId = $parent?->id;
                }

                $category = Category::create([
                    'name' => $validated['name'],
                    'slug' => $slug,
                    'parent_id' => $parentId,
                    'image' => $validated['image'] ?? null,
                    'banner_image' => $validated['bannerImage'] ?? null,
                    'description' => $validated['description'] ?? null,
                    'display_order' => (int)($validated['displayOrder'] ?? 0),
                    'is_active' => (bool)($validated['isActive'] ?? true),
                    'featured_in_nav' => (bool)($validated['featuredInNav'] ?? false),
                ]);

                if (!empty($validated['subcategories'])) {
                    foreach ($validated['subcategories'] as $item) {
                        $childBaseSlug = !empty($item['slug']) ? Str::slug($item['slug']) : Str::slug($item['name']);
                        if (empty($childBaseSlug)) {
                            $childBaseSlug = 'sub-' . Str::random(5);
                        }
                        $childSlug = $childBaseSlug;
                        $counter = 1;
                        while (Category::withTrashed()->where('slug', $childSlug)->exists()) {
                            $trashed = Category::onlyTrashed()->where('slug', $childSlug)->first();
                            if ($trashed) {
                                try {
                                    $trashed->forceDelete();
                                    break;
                                } catch (\Throwable) {
                                    $trashed->update(['slug' => $childSlug . '-deleted-' . $trashed->id . '-' . time()]);
                                    break;
                                }
                            }
                            $childSlug = "{$childBaseSlug}-{$counter}";
                            $counter++;
                        }

                        Category::create([
                            'parent_id' => $category->id,
                            'name' => $item['name'],
                            'slug' => $childSlug,
                            'is_active' => true,
                        ]);
                    }
                }

                return $category->fresh(['parent', 'children']);
            });

            return ApiResponse::success((new CategoryResource($category))->resolve(), 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Category creation failed', [
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            return ApiResponse::error(
                'CATEGORY_CREATION_FAILED',
                config('app.debug') ? $e->getMessage() : 'Unable to create category.',
                500
            );
        }
    }

    /**
     * Update the specified category in storage.
     */
    public function update(Request $request, string $publicId): JsonResponse
    {
        $category = Category::where(function ($query) use ($publicId) {
            $query->where('public_id', $publicId)
                ->orWhere('slug', $publicId);
            if (is_numeric($publicId)) {
                $query->orWhere('id', (int)$publicId);
            }
        })->firstOrFail();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:170'],
            'image' => ['nullable', new ValidImageOrUrl()],
            'bannerImage' => ['nullable', new ValidImageOrUrl()],
            'description' => ['nullable', 'string', 'max:2000'],
            'displayOrder' => ['nullable', 'integer', 'min:0'],
            'isActive' => ['nullable', 'boolean'],
            'featuredInNav' => ['nullable', 'boolean'],
            'parentId' => ['nullable'],
            'subcategories' => ['nullable', 'array'],
            'subcategories.*.name' => ['required_with:subcategories', 'string', 'max:150'],
            'subcategories.*.slug' => ['nullable', 'string', 'max:170'],
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('media/categories', 'public');
            $validated['image'] = MediaHelper::publicUrl($path);
        } elseif (isset($validated['image'])) {
            $validated['image'] = MediaHelper::publicUrl($validated['image']);
        }

        if ($request->hasFile('bannerImage')) {
            $path = $request->file('bannerImage')->store('media/categories', 'public');
            $validated['bannerImage'] = MediaHelper::publicUrl($path);
        } elseif (isset($validated['bannerImage'])) {
            $validated['bannerImage'] = MediaHelper::publicUrl($validated['bannerImage']);
        }

        $updated = DB::transaction(function () use ($category, $validated) {
            $data = [];

            if (array_key_exists('name', $validated)) {
                $data['name'] = $validated['name'];
            }
            if (array_key_exists('slug', $validated)) {
                $targetSlug = !empty($validated['slug']) ? Str::slug($validated['slug']) : Str::slug($validated['name'] ?? $category->name);
                if (empty($targetSlug)) {
                    $targetSlug = $category->slug;
                }
                $slug = $targetSlug;
                $counter = 1;
                while (Category::withTrashed()->where('slug', $slug)->where('id', '!=', $category->id)->exists()) {
                    $trashed = Category::onlyTrashed()->where('slug', $slug)->first();
                    if ($trashed) {
                        try {
                            $trashed->forceDelete();
                            break;
                        } catch (\Throwable) {
                            $trashed->update(['slug' => $slug . '-deleted-' . $trashed->id . '-' . time()]);
                            break;
                        }
                    }
                    $slug = "{$targetSlug}-{$counter}";
                    $counter++;
                }
                $data['slug'] = $slug;
            }
            if (array_key_exists('image', $validated)) {
                $data['image'] = $validated['image'];
            }
            if (array_key_exists('bannerImage', $validated)) {
                $data['banner_image'] = $validated['bannerImage'];
            }
            if (array_key_exists('description', $validated)) {
                $data['description'] = $validated['description'];
            }
            if (array_key_exists('displayOrder', $validated)) {
                $data['display_order'] = (int)$validated['displayOrder'];
            }
            if (array_key_exists('isActive', $validated)) {
                $data['is_active'] = (bool)$validated['isActive'];
            }
            if (array_key_exists('featuredInNav', $validated)) {
                $data['featured_in_nav'] = (bool)$validated['featuredInNav'];
            }
            if (array_key_exists('parentId', $validated)) {
                if (!empty($validated['parentId'])) {
                    $parentRef = $validated['parentId'];
                    $parent = Category::where('public_id', $parentRef)
                        ->orWhere('slug', $parentRef)
                        ->when(is_numeric($parentRef), fn ($q) => $q->orWhere('id', (int)$parentRef))
                        ->first();
                    $data['parent_id'] = $parent?->id;
                } else {
                    $data['parent_id'] = null;
                }
            }

            $category->update($data);

            if (array_key_exists('subcategories', $validated)) {
                $existingChildren = $category->children()->get()->keyBy('slug');
                foreach ($validated['subcategories'] as $item) {
                    $childBaseSlug = !empty($item['slug']) ? Str::slug($item['slug']) : Str::slug($item['name']);
                    $child = $existingChildren->get($childBaseSlug);

                    if ($child) {
                        $child->update(['name' => $item['name']]);
                    } else {
                        $childSlug = $childBaseSlug;
                        $counter = 1;
                        while (Category::withTrashed()->where('slug', $childSlug)->exists()) {
                            $trashed = Category::onlyTrashed()->where('slug', $childSlug)->first();
                            if ($trashed) {
                                try {
                                    $trashed->forceDelete();
                                    break;
                                } catch (\Throwable) {
                                    $trashed->update(['slug' => $childSlug . '-deleted-' . $trashed->id . '-' . time()]);
                                    break;
                                }
                            }
                            $childSlug = "{$childBaseSlug}-{$counter}";
                            $counter++;
                        }

                        Category::create([
                            'parent_id' => $category->id,
                            'name' => $item['name'],
                            'slug' => $childSlug,
                            'is_active' => true,
                        ]);
                    }
                }
            }

            return $category->fresh(['parent', 'children']);
        });

        return ApiResponse::success((new CategoryResource($updated))->resolve());
    }

    /**
     * Remove the specified category from storage.
     */
    public function destroy(string $publicId): JsonResponse
    {
        $category = Category::where(function ($query) use ($publicId) {
            $query->where('public_id', $publicId)
                ->orWhere('slug', $publicId);
            if (is_numeric($publicId)) {
                $query->orWhere('id', (int)$publicId);
            }
        })->firstOrFail();

        if ($category->products()->exists() || $category->children()->exists()) {
            return ApiResponse::error(
                'CATEGORY_IN_USE',
                'Category has active products or subcategories. Please reassign them before deletion.',
                409
            );
        }

        $id = $category->public_id;
        $category->forceDelete();

        return ApiResponse::success([
            'deleted' => true,
            'id' => $id,
        ]);
    }

    /**
     * Reorder the categories display order.
     */
    public function reorder(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'items' => ['required', 'array'],
            'items.*.id' => ['required', 'string'],
            'items.*.displayOrder' => ['required', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['items'] as $item) {
                Category::where('public_id', $item['id'])
                    ->orWhere('id', $item['id'])
                    ->update(['display_order' => $item['displayOrder']]);
            }
        });

        $categories = Category::query()
            ->whereNull('parent_id')
            ->with(['parent', 'children' => fn ($query) => $query->orderBy('display_order')])
            ->orderBy('display_order')
            ->get();

        return ApiResponse::success(CategoryResource::collection($categories)->resolve());
    }
}
