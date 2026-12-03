<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use App\Rules\ValidImageOrUrl;
use App\Services\Catalog\ProductService;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    /**
     * Create a new controller instance.
     */
    public function __construct(private readonly ProductService $productService)
    {
    }

    /**
     * Display a listing of products with filters, search, and pagination.
     */
    public function index(Request $request): JsonResponse
    {
        $query = Product::query()
            ->with([
                'brand',
                'categories',
                'tags',
                'images',
                'variants.inventories',
            ])
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->input('status'));
            })
            ->when($request->filled('search'), function ($query) use ($request) {
                $term = '%' . $request->input('search') . '%';
                $query->where(function ($sub) use ($term) {
                    $sub->where('name', 'like', $term)
                        ->orWhere('sku', 'like', $term)
                        ->orWhere('short_description', 'like', $term);
                });
            })
            ->when($request->filled('categorySlug'), function ($query) use ($request) {
                $query->whereHas('categories', function ($catQuery) use ($request) {
                    $catQuery->where('slug', $request->input('categorySlug'));
                });
            })
            ->when($request->filled('categoryId'), function ($query) use ($request) {
                $query->whereHas('categories', function ($catQuery) use ($request) {
                    $catQuery->where('public_id', $request->input('categoryId'));
                });
            })
            ->when($request->filled('tag'), function ($query) use ($request) {
                $query->whereHas('tags', function ($tagQuery) use ($request) {
                    $tagQuery->where('slug', $request->input('tag'));
                });
            })
            ->when($request->filled('minPrice'), function ($query) use ($request) {
                $query->where('selling_price', '>=', (float)$request->input('minPrice'));
            })
            ->when($request->filled('maxPrice'), function ($query) use ($request) {
                $query->where('selling_price', '<=', (float)$request->input('maxPrice'));
            });

        switch ($request->input('sortBy', 'newest')) {
            case 'oldest':
                $query->oldest('id');
                break;
            case 'price-asc':
                $query->orderBy('selling_price', 'asc');
                break;
            case 'price-desc':
                $query->orderBy('selling_price', 'desc');
                break;
            case 'name-asc':
                $query->orderBy('name', 'asc');
                break;
            case 'name-desc':
                $query->orderBy('name', 'desc');
                break;
            default:
                $query->latest('id');
                break;
        }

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
     * Display the specified product.
     */
    public function show(Request $request, string $publicId): \Symfony\Component\HttpFoundation\Response
    {
        if ($publicId === 'import-template') {
            return $this->downloadTemplate($request);
        }

        $product = Product::where(function ($query) use ($publicId) {
            $query->where('public_id', $publicId)
                ->orWhere('slug', $publicId)
                ->orWhere('sku', $publicId);
            if (is_numeric($publicId)) {
                $query->orWhere('id', (int)$publicId);
            }
        })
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
     * Store a newly created product in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'slug' => ['required', 'string', 'max:190', 'unique:products,slug'],
            'sku' => ['required', 'string', 'max:100', 'unique:products,sku'],
            'brand' => ['nullable', 'string', 'max:150'],
            'categoryIds' => ['required', 'array', 'min:1'],
            'categoryIds.*' => ['required', 'string', 'exists:categories,public_id'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:80'],
            'images' => ['nullable', 'array'],
            'images.*' => ['required', new ValidImageOrUrl()],
            'hoverImage' => ['nullable', new ValidImageOrUrl()],
            'shortDescription' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['string', 'max:500'],
            'mrp' => ['required', 'numeric', 'min:0'],
            'sellingPrice' => ['required', 'numeric', 'min:0'],
            'salePrice' => ['nullable', 'numeric', 'min:0', 'lte:sellingPrice'],
            'variants' => ['nullable', 'array'],
            'variants.*.sku' => ['required_with:variants', 'string', 'max:100'],
            'variants.*.name' => ['nullable', 'string', 'max:100'],
            'variants.*.colorName' => ['nullable', 'string', 'max:80'],
            'variants.*.colorHex' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'variants.*.price' => ['required_with:variants', 'numeric', 'min:0'],
            'variants.*.mrp' => ['nullable', 'numeric', 'min:0'],
            'variants.*.stock' => ['nullable', 'integer', 'min:0'],
            'variants.*.images' => ['nullable', 'array'],
            'variants.*.images.*' => [new ValidImageOrUrl()],
            'inventory' => ['nullable', 'array'],
            'inventory.availableQuantity' => ['nullable', 'integer', 'min:0'],
            'inventory.trackInventory' => ['nullable', 'boolean'],
            'inventory.lowStockThreshold' => ['nullable', 'integer', 'min:0'],
            'specifications' => ['nullable', 'array'],
            'shipping' => ['nullable', 'array'],
            'seo' => ['nullable', 'array'],
            'status' => ['required', Rule::in(['active', 'draft', 'archived'])],
        ]);

        $product = $this->productService->save($validated);

        return ApiResponse::success((new ProductResource($product))->resolve(), 201);
    }

    /**
     * Update the specified product in storage (supports full and partial updates).
     */
    public function update(Request $request, string $publicId): JsonResponse
    {
        $product = Product::where(function ($query) use ($publicId) {
            $query->where('public_id', $publicId)
                ->orWhere('slug', $publicId)
                ->orWhere('sku', $publicId);
            if (is_numeric($publicId)) {
                $query->orWhere('id', (int)$publicId);
            }
        })->firstOrFail();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:190'],
            'slug' => ['sometimes', 'required', 'string', 'max:190', Rule::unique('products', 'slug')->ignore($product->id)],
            'sku' => ['sometimes', 'required', 'string', 'max:100', Rule::unique('products', 'sku')->ignore($product->id)],
            'brand' => ['nullable', 'string', 'max:150'],
            'categoryIds' => ['sometimes', 'required', 'array', 'min:1'],
            'categoryIds.*' => ['required', 'string', 'exists:categories,public_id'],
            'tags' => ['nullable', 'array'],
            'tags.*' => ['string', 'max:80'],
            'images' => ['nullable', 'array'],
            'images.*' => ['required', new ValidImageOrUrl()],
            'hoverImage' => ['nullable', new ValidImageOrUrl()],
            'shortDescription' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string'],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['string', 'max:500'],
            'mrp' => ['sometimes', 'required', 'numeric', 'min:0'],
            'sellingPrice' => ['sometimes', 'required', 'numeric', 'min:0'],
            'salePrice' => ['nullable', 'numeric', 'min:0'],
            'variants' => ['nullable', 'array'],
            'variants.*.sku' => ['required_with:variants', 'string', 'max:100'],
            'variants.*.name' => ['nullable', 'string', 'max:100'],
            'variants.*.colorName' => ['nullable', 'string', 'max:80'],
            'variants.*.colorHex' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'variants.*.price' => ['required_with:variants', 'numeric', 'min:0'],
            'variants.*.mrp' => ['nullable', 'numeric', 'min:0'],
            'variants.*.stock' => ['nullable', 'integer', 'min:0'],
            'variants.*.images' => ['nullable', 'array'],
            'variants.*.images.*' => [new ValidImageOrUrl()],
            'inventory' => ['nullable', 'array'],
            'inventory.availableQuantity' => ['nullable', 'integer', 'min:0'],
            'inventory.trackInventory' => ['nullable', 'boolean'],
            'inventory.lowStockThreshold' => ['nullable', 'integer', 'min:0'],
            'specifications' => ['nullable', 'array'],
            'shipping' => ['nullable', 'array'],
            'seo' => ['nullable', 'array'],
            'status' => ['sometimes', 'required', Rule::in(['active', 'draft', 'archived'])],
        ]);

        $updated = $this->productService->save($validated, $product);

        if (isset($validated['sellingPrice']) || isset($validated['salePrice']) || isset($validated['mrp'])) {
            AuditLogger::log('admin.product_price_updated', 'success', $request->user(), 'product', $updated->public_id, [
                'selling_price' => $updated->selling_price,
                'sale_price' => $updated->sale_price,
                'mrp' => $updated->mrp,
            ], $request);
        }

        return ApiResponse::success((new ProductResource($updated))->resolve());
    }

    /**
     * Remove the specified product from storage (soft delete).
     */
    public function destroy(string $publicId): JsonResponse
    {
        $product = Product::where(function ($query) use ($publicId) {
            $query->where('public_id', $publicId)
                ->orWhere('slug', $publicId)
                ->orWhere('sku', $publicId);
            if (is_numeric($publicId)) {
                $query->orWhere('id', (int)$publicId);
            }
        })->firstOrFail();
        $product->delete();

        return ApiResponse::success([
            'deleted' => true,
            'id' => $product->public_id,
        ]);
    }

    /**
     * Quick status toggle (active, draft, archived).
     */
    public function updateStatus(Request $request, string $publicId): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['active', 'draft', 'archived'])],
        ]);

        $product = Product::where(function ($query) use ($publicId) {
            $query->where('public_id', $publicId)
                ->orWhere('slug', $publicId)
                ->orWhere('sku', $publicId);
            if (is_numeric($publicId)) {
                $query->orWhere('id', (int)$publicId);
            }
        })->firstOrFail();
        $product->update(['status' => $validated['status']]);

        $fresh = $product->fresh(['brand', 'categories', 'tags', 'images', 'variants.inventories']);

        return ApiResponse::success((new ProductResource($fresh))->resolve());
    }

    /**
     * Quick stock level adjustment for default variant.
     */
    public function updateStock(Request $request, string $publicId): JsonResponse
    {
        $validated = $request->validate([
            'stock' => ['required', 'integer', 'min:0'],
            'warehouseCode' => ['nullable', 'string', 'max:50'],
        ]);

        $product = Product::where('public_id', $publicId)->firstOrFail();
        $variant = $product->variants()->first();

        if (!$variant) {
            $variant = $product->variants()->create([
                'sku' => $product->sku,
                'name' => 'Default',
                'price' => $product->sale_price ?? $product->selling_price,
                'mrp' => $product->mrp,
            ]);
        }

        $warehouseCode = $validated['warehouseCode'] ?? 'MAIN';
        $warehouse = Warehouse::firstOrCreate(
            ['code' => $warehouseCode],
            ['name' => 'Main Warehouse', 'is_default' => true, 'is_active' => true]
        );

        $inventory = Inventory::firstOrCreate(
            ['product_variant_id' => $variant->id, 'warehouse_id' => $warehouse->id],
            ['available_quantity' => 0, 'reserved_quantity' => 0]
        );

        $before = $inventory->available_quantity;
        $targetQty = (int)$validated['stock'];

        if ($before !== $targetQty) {
            $inventory->update(['available_quantity' => $targetQty]);
            $inventory->movements()->create([
                'movement_type' => 'adjustment',
                'quantity' => $targetQty - $before,
                'balance_before' => $before,
                'balance_after' => $targetQty,
                'remarks' => 'Quick stock adjustment from Admin CRM',
                'created_by' => $request->user()?->id,
            ]);

            AuditLogger::log('admin.stock_adjusted', 'success', $request->user(), 'product', $product->public_id, [
                'old_quantity' => $before,
                'new_quantity' => $targetQty,
            ], $request);
        }

        $fresh = $product->fresh(['brand', 'categories', 'tags', 'images', 'variants.inventories']);

        return ApiResponse::success((new ProductResource($fresh))->resolve());
    }

    /**
     * Duplicate a product as a draft.
     */
    public function duplicate(string $publicId): JsonResponse
    {
        $original = Product::where('public_id', $publicId)
            ->with(['categories', 'tags', 'images', 'variants'])
            ->firstOrFail();

        $suffix = '-' . Str::lower(Str::random(4));
        $newSku = $original->sku . '-COPY' . Str::upper(Str::random(3));
        $newSlug = $original->slug . $suffix;

        $newProduct = $original->replicate([
            'public_id',
            'created_at',
            'updated_at',
            'deleted_at',
        ]);

        $newProduct->name = $original->name . ' (Copy)';
        $newProduct->sku = $newSku;
        $newProduct->slug = $newSlug;
        $newProduct->status = 'draft';
        $newProduct->save();

        // Copy relations
        $newProduct->categories()->sync($original->categories->pluck('id'));
        $newProduct->tags()->sync($original->tags->pluck('id'));

        foreach ($original->images as $img) {
            $newProduct->images()->create([
                'url' => $img->url,
                'display_order' => $img->display_order,
                'is_hover' => $img->is_hover,
            ]);
        }

        foreach ($original->variants as $var) {
            $newVar = $var->replicate(['public_id', 'created_at', 'updated_at']);
            $newVar->product_id = $newProduct->id;
            $newVar->sku = $var->sku . '-COPY' . Str::upper(Str::random(3));
            $newVar->save();

            $warehouse = Warehouse::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main Warehouse', 'is_default' => true]);
            Inventory::create([
                'product_variant_id' => $newVar->id,
                'warehouse_id' => $warehouse->id,
                'available_quantity' => 0,
                'reserved_quantity' => 0,
            ]);
        }

        $fresh = $newProduct->fresh(['brand', 'categories', 'tags', 'images', 'variants.inventories']);

        return ApiResponse::success((new ProductResource($fresh))->resolve(), 201);
    }

    /**
     * Bulk create products from JSON array payload.
     * Route: POST /api/v1/admin/products/bulk
     */
    public function bulkStore(Request $request): JsonResponse
    {
        $items = $request->input('products');
        if (!is_array($items) && is_array($request->all()) && array_is_list($request->all())) {
            $items = $request->all();
        }

        if (empty($items) || !is_array($items)) {
            return ApiResponse::error(
                'VALIDATION_ERROR',
                'Payload must contain a non-empty "products" array.',
                422
            );
        }

        $stopOnError = (bool)$request->input('stopOnError', false);
        $result = $this->productService->bulkSave($items, $stopOnError);

        return ApiResponse::success($result, 201);
    }

    /**
     * Bulk import products from uploaded CSV file.
     * Route: POST /api/v1/admin/products/import-csv
     */
    public function importCsv(Request $request): JsonResponse
    {
        $request->validate([
            'file' => 'required|file|mimes:csv,txt|max:10240',
        ]);

        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        if (!$handle) {
            return ApiResponse::error('FILE_READ_ERROR', 'Could not open uploaded CSV file.', 400);
        }

        $header = fgetcsv($handle);
        if (!$header) {
            fclose($handle);
            return ApiResponse::error('EMPTY_FILE', 'The CSV file is empty.', 400);
        }

        // Normalize header keys
        $normalizedHeader = array_map(function ($h) {
            $h = strtolower(trim($h));
            return match ($h) {
                'selling price', 'selling_price', 'price' => 'sellingPrice',
                'sale price', 'sale_price' => 'salePrice',
                'short description', 'short_description' => 'shortDescription',
                'category', 'categories', 'category_id', 'category_ids' => 'categories',
                'image', 'images', 'image_url', 'image_urls' => 'images',
                default => $h,
            };
        }, $header);

        $items = [];
        while (($row = fgetcsv($handle)) !== false) {
            if (count($row) === 1 && empty($row[0])) {
                continue;
            }
            $item = [];
            foreach ($normalizedHeader as $idx => $key) {
                if (isset($row[$idx])) {
                    $item[$key] = trim($row[$idx]);
                }
            }
            if (!empty($item['name']) || !empty($item['sku'])) {
                $items[] = $item;
            }
        }
        fclose($handle);

        if (empty($items)) {
            return ApiResponse::error('NO_ROWS', 'No product rows found in CSV file.', 400);
        }

        $result = $this->productService->bulkSave($items);

        return ApiResponse::success($result, 201);
    }

    /**
     * Download sample demo CSV or view JSON template for bulk product import.
     * Route: GET /api/v1/admin/products/import-template
     */
    public function downloadTemplate(Request $request): \Symfony\Component\HttpFoundation\Response
    {
        $columns = [
            'Name',
            'SKU',
            'Category',
            'Selling Price',
            'MRP',
            'Stock',
            'Tags',
            'Short Description',
            'Description',
            'Image URL',
        ];

        $sampleRows = [
            [
                'Royal Kundan Choker',
                'SON-NK-001',
                'necklaces',
                '2499',
                '3499',
                '15',
                'festive,wedding,gold-plated',
                'Handcrafted 18K gold plated kundan necklace.',
                'Exquisite royal heritage kundan choker with anti-tarnish micro-coating and adjustable dori.',
                'https://cdn.sonaraa.com/media/products/kundan-choker.jpg',
            ],
            [
                'Floral Solitaire Studs',
                'SON-ER-002',
                'earrings',
                '799',
                '1299',
                '25',
                'daily-wear,office,silver',
                'Dainty AAA cubic zirconia floral ear studs.',
                'Hypoallergenic brass with rhodium plating for long-lasting daily luster.',
                'https://cdn.sonaraa.com/media/products/floral-studs.jpg',
            ],
            [
                'Anti-Tarnish Snake Chain Bracelet',
                'SON-BR-003',
                'bracelets',
                '1199',
                '1899',
                '10',
                'anti-tarnish,minimalist',
                'Classic 18K solid gold PVD plated sleek bracelet.',
                'Waterproof, sweat-proof, and perfume-safe snake link design.',
                'https://cdn.sonaraa.com/media/products/snake-bracelet.jpg',
            ],
        ];

        if ($request->query('format') === 'json' || ($request->expectsJson() && !$request->has('download'))) {
            return ApiResponse::success([
                'columns' => $columns,
                'requiredFields' => ['Name', 'SKU', 'Category', 'Selling Price'],
                'optionalFields' => ['MRP', 'Stock', 'Tags', 'Short Description', 'Description', 'Image URL'],
                'sampleRows' => array_map(function ($row) use ($columns) {
                    return array_combine($columns, $row);
                }, $sampleRows),
                'downloadCsvUrl' => url('/api/v1/admin/products/import-template?download=1'),
            ]);
        }

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="sonaraa_products_template.csv"',
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        return response()->stream(function () use ($columns, $sampleRows) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM for Microsoft Excel compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($handle, $columns);
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, 200, $headers);
    }
}
