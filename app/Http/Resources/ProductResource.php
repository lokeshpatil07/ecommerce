<?php

namespace App\Http\Resources;

use App\Support\MediaHelper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $sellingPrice = (float)$this->selling_price;
        $mrp = (float)$this->mrp;
        $effectivePrice = $this->sale_price !== null ? (float)$this->sale_price : $sellingPrice;

        $discountPercentage = 0;
        if ($mrp > 0 && $effectivePrice < $mrp) {
            $discountPercentage = (int)round((1 - ($effectivePrice / $mrp)) * 100);
        }

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'sku' => $this->sku,
            'brand' => $this->brand?->name,
            'categoryIds' => $this->whenLoaded('categories', function () {
                return $this->categories->pluck('public_id')->values();
            }),
            'tags' => $this->whenLoaded('tags', function () {
                return $this->tags->pluck('slug')->values();
            }),
            'images' => $this->whenLoaded('images', function () {
                return $this->images->where('is_hover', false)->pluck('url')->map(fn ($u) => MediaHelper::publicUrl($u))->values();
            }),
            'hoverImage' => MediaHelper::publicUrl($this->hover_image),
            'shortDescription' => $this->short_description,
            'description' => $this->description,
            'highlights' => $this->highlights ?? [],
            'mrp' => $mrp,
            'sellingPrice' => $sellingPrice,
            'salePrice' => $this->sale_price !== null ? (float)$this->sale_price : null,
            'rating' => (float)$this->rating,
            'reviewCount' => (int)$this->review_count,
            'discountPercentage' => $discountPercentage,
            'variants' => $this->whenLoaded('variants', function () {
                return $this->variants->map(function ($variant) {
                    $availableStock = $variant->inventories->sum(function ($inv) {
                        return max(0, $inv->available_quantity - $inv->reserved_quantity);
                    });

                    return [
                        'id' => $variant->public_id,
                        'sku' => $variant->sku,
                        'name' => $variant->name,
                        'colorName' => $variant->color_name,
                        'colorHex' => $variant->color_hex,
                        'price' => (float)$variant->price,
                        'mrp' => $variant->mrp !== null ? (float)$variant->mrp : null,
                        'stock' => $availableStock,
                        'images' => MediaHelper::publicUrls($variant->images ?: []),
                        'status' => $variant->stock_status,
                    ];
                });
            }),
            'specifications' => $this->specifications ?? [],
            'shipping' => $this->shipping ?? [],
            'seo' => $this->seo ?? [],
            'inventory' => [
                'availableQuantity' => $this->whenLoaded('variants', function () {
                    return $this->variants->sum(function ($variant) {
                        return $variant->inventories->sum(function ($inv) {
                            return max(0, $inv->available_quantity - $inv->reserved_quantity);
                        });
                    });
                }, 0),
                'trackInventory' => (bool)$this->track_inventory,
                'lowStockThreshold' => (int)$this->low_stock_threshold,
                'stockStatus' => $this->stock_status,
            ],
            'status' => $this->status,
            'createdAt' => $this->created_at?->toISOString(),
            'updatedAt' => $this->updated_at?->toISOString(),
        ];
    }
}
