<?php

namespace App\Services\Catalog;

use App\Http\Resources\ProductResource;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tag;
use App\Models\Warehouse;
use App\Support\MediaHelper;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function save(array $d, ?Product $product = null): Product
    {
        return DB::transaction(function () use ($d, $product) {
            $brand = null;
            if (array_key_exists('brand', $d)) {
                if (!empty($d['brand'])) {
                    $slug = Str::slug($d['brand']);
                    $brand = Brand::firstOrCreate(['slug' => $slug], ['name' => $d['brand'], 'is_active' => true]);
                }
            } elseif ($product) {
                $brand = $product->brand;
            }

            // Handle hover image upload if file passed
            $hoverImageUrl = null;
            if (array_key_exists('hoverImage', $d)) {
                if ($d['hoverImage'] instanceof UploadedFile) {
                    $path = $d['hoverImage']->store('media/products', 'public');
                    $hoverImageUrl = MediaHelper::publicUrl($path);
                } else {
                    $hoverImageUrl = MediaHelper::publicUrl($d['hoverImage']);
                }
            }

            $data = [];
            if (array_key_exists('brand', $d)) $data['brand_id'] = $brand?->id;
            if (array_key_exists('name', $d)) $data['name'] = $d['name'];
            if (array_key_exists('slug', $d)) $data['slug'] = $d['slug'];
            if (array_key_exists('sku', $d)) $data['sku'] = $d['sku'];
            if (array_key_exists('shortDescription', $d)) $data['short_description'] = $d['shortDescription'];
            if (array_key_exists('description', $d)) $data['description'] = $d['description'];
            if (array_key_exists('mrp', $d)) $data['mrp'] = $d['mrp'];
            if (array_key_exists('sellingPrice', $d)) $data['selling_price'] = $d['sellingPrice'];
            if (array_key_exists('salePrice', $d)) $data['sale_price'] = $d['salePrice'];
            if (array_key_exists('status', $d)) $data['status'] = $d['status'];
            if (array_key_exists('hoverImage', $d)) $data['hover_image'] = $hoverImageUrl;
            if (array_key_exists('highlights', $d)) $data['highlights'] = $d['highlights'];
            if (array_key_exists('specifications', $d)) $data['specifications'] = $d['specifications'];
            if (array_key_exists('shipping', $d)) $data['shipping'] = $d['shipping'];
            if (array_key_exists('seo', $d)) $data['seo'] = $d['seo'];
            if (isset($d['inventory']['trackInventory'])) $data['track_inventory'] = $d['inventory']['trackInventory'];
            if (isset($d['inventory']['lowStockThreshold'])) $data['low_stock_threshold'] = $d['inventory']['lowStockThreshold'];

            $isUpdate = $product !== null;
            $oldSellingPrice = $product?->selling_price !== null ? (float) $product->selling_price : null;
            $oldSalePrice = $product?->sale_price !== null ? (float) $product->sale_price : null;
            $oldEffectivePrice = $product ? (float) ($product->sale_price ?? $product->selling_price) : null;
            $oldMrp = $product?->mrp !== null ? (float) $product->mrp : null;

            if ($product) {
                $product->update($data);
            } else {
                $product = Product::create($data);
            }

            // Sync matching/uniform variant prices when product-level price is updated without explicit variants payload
            if (
                $isUpdate
                && !array_key_exists('variants', $d)
                && (array_key_exists('sellingPrice', $d) || array_key_exists('salePrice', $d) || array_key_exists('mrp', $d))
            ) {
                $variants = $product->variants()->get();
                if ($variants->isNotEmpty()) {
                    $newEffectivePrice = (float) ($product->sale_price ?? $product->selling_price);
                    $newMrp = $product->mrp !== null ? (float) $product->mrp : null;
                    $allUniformPrice = $variants->pluck('price')->map(fn ($p) => (float) $p)->unique()->count() === 1;
                    $priceChangedInPayload = array_key_exists('sellingPrice', $d) || array_key_exists('salePrice', $d);

                    foreach ($variants as $variant) {
                        $variantUpdates = [];
                        $currentVarPrice = (float) $variant->price;

                        if ($priceChangedInPayload && (
                            $variant->name === 'Default'
                            || $currentVarPrice === $oldEffectivePrice
                            || $currentVarPrice === $oldSellingPrice
                            || ($oldSalePrice !== null && $currentVarPrice === $oldSalePrice)
                            || $allUniformPrice
                        )) {
                            $variantUpdates['price'] = $newEffectivePrice;
                        }

                        if (array_key_exists('mrp', $d) && (
                            $variant->name === 'Default'
                            || $variant->mrp === null
                            || (float) $variant->mrp === $oldMrp
                        )) {
                            $variantUpdates['mrp'] = $newMrp;
                        }

                        if (!empty($variantUpdates)) {
                            $variant->update($variantUpdates);
                        }
                    }
                }
            }

            // Categories sync
            if (array_key_exists('categoryIds', $d)) {
                $categories = Category::whereIn('public_id', $d['categoryIds'])->pluck('id');
                if ($categories->count() !== count($d['categoryIds'])) {
                    throw ValidationException::withMessages(['categoryIds' => 'One or more categories are invalid.']);
                }
                $product->categories()->sync($categories);
            }

            // Tags sync
            if (array_key_exists('tags', $d)) {
                $tagIds = [];
                foreach ($d['tags'] ?? [] as $name) {
                    $slug = Str::slug($name);
                    $tag = Tag::firstOrCreate(['slug' => $slug], ['name' => $name]);
                    $tagIds[] = $tag->id;
                }
                $product->tags()->sync($tagIds);
            }

            // Images sync (supports image URLs, local storage paths, and uploaded PNG/JPG files)
            if (array_key_exists('images', $d)) {
                $product->images()->where('is_hover', false)->delete();
                foreach ($d['images'] ?? [] as $index => $item) {
                    if ($item instanceof UploadedFile) {
                        $path = $item->store('media/products', 'public');
                        $url = MediaHelper::publicUrl($path);
                    } else {
                        $url = MediaHelper::publicUrl((string)$item);
                    }
                    if ($url) {
                        $product->images()->create(['url' => $url, 'display_order' => $index, 'is_hover' => false]);
                    }
                }
            }

            if ($hoverImageUrl) {
                $product->images()->where('is_hover', true)->delete();
                $product->images()->create(['url' => $hoverImageUrl, 'display_order' => 999, 'is_hover' => true]);
            }

            // Variants & Inventory sync
            if (array_key_exists('variants', $d)) {
                $existing = $product->variants()->get()->keyBy('sku');
                $keep = [];
                foreach ($d['variants'] as $v) {
                    $variant = $existing->get($v['sku']);

                    // Process variant images
                    $variantImages = [];
                    foreach ($v['images'] ?? [] as $vImg) {
                        if ($vImg instanceof UploadedFile) {
                            $vPath = $vImg->store('media/products', 'public');
                            $variantImages[] = MediaHelper::publicUrl($vPath);
                        } else {
                            $variantImages[] = MediaHelper::publicUrl((string)$vImg);
                        }
                    }
                    $variantImages = array_values(array_filter($variantImages));

                    $attrs = [
                        'name' => $v['name'] ?? null,
                        'color_name' => $v['colorName'] ?? null,
                        'color_hex' => $v['colorHex'] ?? null,
                        'price' => $v['price'],
                        'mrp' => $v['mrp'] ?? null,
                        'images' => $variantImages,
                        'status' => 'in_stock',
                    ];

                    if ($variant) {
                        $variant->update($attrs);
                    } else {
                        $variant = $product->variants()->create(['sku' => $v['sku']] + $attrs);
                    }
                    $keep[] = $variant->id;

                    $warehouse = Warehouse::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main Warehouse', 'is_default' => true, 'is_active' => true]);
                    $inventory = Inventory::firstOrCreate(
                        ['product_variant_id' => $variant->id, 'warehouse_id' => $warehouse->id],
                        ['available_quantity' => 0, 'reserved_quantity' => 0, 'low_stock_threshold' => $d['inventory']['lowStockThreshold'] ?? 5]
                    );

                    $targetQty = (int)($v['stock'] ?? ((count($d['variants']) === 1) ? ($d['inventory']['availableQuantity'] ?? 0) : $inventory->available_quantity));
                    if ($inventory->available_quantity !== $targetQty) {
                        $before = $inventory->available_quantity;
                        $inventory->update(['available_quantity' => $targetQty]);
                        $inventory->movements()->create([
                            'movement_type' => 'adjustment',
                            'quantity' => $targetQty - $before,
                            'balance_before' => $before,
                            'balance_after' => $targetQty,
                            'remarks' => 'Product admin payload stock sync'
                        ]);
                    }
                }
                $product->variants()->whereNotIn('id', $keep)->delete();
            } elseif (!$product->variants()->exists()) {
                $variant = $product->variants()->create([
                    'sku' => $product->sku,
                    'name' => 'Default',
                    'price' => $product->sale_price ?? $product->selling_price,
                    'mrp' => $product->mrp
                ]);
                $warehouse = Warehouse::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main Warehouse', 'is_default' => true, 'is_active' => true]);
                $qty = (int)($d['inventory']['availableQuantity'] ?? 0);
                $inventory = Inventory::create([
                    'product_variant_id' => $variant->id,
                    'warehouse_id' => $warehouse->id,
                    'available_quantity' => $qty,
                    'reserved_quantity' => 0,
                    'low_stock_threshold' => $d['inventory']['lowStockThreshold'] ?? 5
                ]);
                if ($qty) {
                    $inventory->movements()->create([
                        'movement_type' => 'opening',
                        'quantity' => $qty,
                        'balance_before' => 0,
                        'balance_after' => $qty,
                        'remarks' => 'Opening stock'
                    ]);
                }
            } elseif (isset($d['inventory']['availableQuantity'])) {
                $variant = $product->variants()->first();
                if ($variant) {
                    $warehouse = Warehouse::firstOrCreate(['code' => 'MAIN'], ['name' => 'Main Warehouse', 'is_default' => true, 'is_active' => true]);
                    $inventory = Inventory::firstOrCreate(
                        ['product_variant_id' => $variant->id, 'warehouse_id' => $warehouse->id],
                        ['available_quantity' => 0, 'reserved_quantity' => 0]
                    );
                    $targetQty = (int)$d['inventory']['availableQuantity'];
                    if ($inventory->available_quantity !== $targetQty) {
                        $before = $inventory->available_quantity;
                        $inventory->update(['available_quantity' => $targetQty]);
                        $inventory->movements()->create([
                            'movement_type' => 'adjustment',
                            'quantity' => $targetQty - $before,
                            'balance_before' => $before,
                            'balance_after' => $targetQty,
                            'remarks' => 'Direct stock adjustment'
                        ]);
                    }
                }
            }

            return $product->fresh(['brand', 'categories', 'tags', 'images', 'variants.inventories']);
        });
    }

    /**
     * Bulk save products from array.
     *
     * @param array $items
     * @param bool $stopOnError
     * @return array
     */
    public function bulkSave(array $items, bool $stopOnError = false): array
    {
        $created = [];
        $errors = [];

        foreach ($items as $index => $item) {
            try {
                if (!is_array($item)) {
                    throw new \InvalidArgumentException('Product item must be an object/associative array.');
                }

                // Auto-generate unique slug if not provided
                if (empty($item['slug']) && !empty($item['name'])) {
                    $baseSlug = Str::slug($item['name']);
                    $slug = $baseSlug;
                    $counter = 1;
                    while (Product::where('slug', $slug)->exists()) {
                        $slug = "{$baseSlug}-" . ($counter++);
                    }
                    $item['slug'] = $slug;
                }

                // Default status
                if (empty($item['status'])) {
                    $item['status'] = 'active';
                }

                // Support camelCase & snake_case
                if (!isset($item['sellingPrice']) && isset($item['selling_price'])) {
                    $item['sellingPrice'] = $item['selling_price'];
                }
                if (!isset($item['shortDescription']) && isset($item['short_description'])) {
                    $item['shortDescription'] = $item['short_description'];
                }
                if (!isset($item['salePrice']) && isset($item['sale_price'])) {
                    $item['salePrice'] = $item['sale_price'];
                }

                // Basic validation
                if (empty($item['name'])) {
                    throw new \InvalidArgumentException('Product name is required.');
                }
                if (empty($item['sku'])) {
                    throw new \InvalidArgumentException('Product SKU is required.');
                }
                if (Product::where('sku', $item['sku'])->exists()) {
                    throw new \InvalidArgumentException("Product with SKU '{$item['sku']}' already exists.");
                }
                if (!isset($item['sellingPrice'])) {
                    throw new \InvalidArgumentException('Selling price is required.');
                }

                $item['sellingPrice'] = (float)$item['sellingPrice'];
                $item['mrp'] = isset($item['mrp']) ? (float)$item['mrp'] : $item['sellingPrice'];

                // Handle categories: support categoryIds, or categories, or categorySlugs, or categoryNames
                if (empty($item['categoryIds'])) {
                    $catRefs = $item['categories'] ?? ($item['categorySlugs'] ?? ($item['categoryNames'] ?? []));
                    if (is_string($catRefs)) {
                        $catRefs = array_map('trim', explode(',', $catRefs));
                    }
                    $foundIds = [];
                    foreach ((array)$catRefs as $ref) {
                        $cat = Category::where('public_id', $ref)
                            ->orWhere('slug', $ref)
                            ->orWhere('name', $ref)
                            ->first();
                        if ($cat) {
                            $foundIds[] = $cat->public_id;
                        }
                    }

                    if (!empty($foundIds)) {
                        $item['categoryIds'] = $foundIds;
                    } else {
                        $firstCat = Category::first();
                        if ($firstCat) {
                            $item['categoryIds'] = [$firstCat->public_id];
                        } else {
                            throw new \InvalidArgumentException('No valid category found for product.');
                        }
                    }
                }

                // Handle stock / inventory shorthand
                if (isset($item['stock']) && !isset($item['inventory'])) {
                    $item['inventory'] = ['availableQuantity' => (int)$item['stock']];
                }

                // Handle comma-separated tags or images in CSV/import
                if (isset($item['tags']) && is_string($item['tags'])) {
                    $item['tags'] = array_map('trim', explode(',', $item['tags']));
                }
                if (isset($item['images']) && is_string($item['images'])) {
                    $item['images'] = array_map('trim', explode(',', $item['images']));
                }

                $product = $this->save($item);
                $created[] = (new ProductResource($product))->resolve();
            } catch (\Throwable $e) {
                $err = [
                    'index' => $index,
                    'name' => $item['name'] ?? null,
                    'sku' => $item['sku'] ?? null,
                    'error' => $e->getMessage(),
                ];
                $errors[] = $err;

                if ($stopOnError) {
                    throw ValidationException::withMessages([
                        "products.{$index}" => $e->getMessage(),
                    ]);
                }
            }
        }

        return [
            'total' => count($items),
            'createdCount' => count($created),
            'failedCount' => count($errors),
            'created' => $created,
            'errors' => $errors,
        ];
    }
}
