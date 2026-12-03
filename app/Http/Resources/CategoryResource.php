<?php

namespace App\Http\Resources;

use App\Support\MediaHelper;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CategoryResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $productCount = (int)($this->products_count ?? ($this->relationLoaded('products') ? $this->products->count() : 0));
        $hasSubcategories = (bool)(($this->children_count ?? 0) > 0 || ($this->relationLoaded('children') && $this->children->isNotEmpty()));

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'parentId' => $this->parent?->public_id,
            'parentName' => $this->parent?->name,
            'image' => MediaHelper::publicUrl($this->image),
            'bannerImage' => MediaHelper::publicUrl($this->banner_image),
            'description' => $this->description,
            'displayOrder' => (int)$this->display_order,
            'isActive' => (bool)$this->is_active,
            'featuredInNav' => (bool)$this->featured_in_nav,
            'productCount' => $productCount,
            'hasSubcategories' => $hasSubcategories,
            'hasContextMenu' => true,
            'contextMenu' => [
                'canEdit' => true,
                'canDelete' => $productCount === 0 && !$hasSubcategories,
                'canAddSubcategory' => empty($this->parent_id),
                'canToggleStatus' => true,
                'canToggleFeatured' => true,
                'actions' => [
                    [
                        'key' => 'view_products',
                        'label' => 'View Products',
                        'icon' => 'eye',
                        'type' => 'link',
                        'url' => "/admin/products?categoryId={$this->public_id}",
                        'productCount' => $productCount,
                    ],
                    [
                        'key' => 'edit',
                        'label' => 'Edit Category',
                        'icon' => 'edit',
                        'type' => 'modal',
                    ],
                    [
                        'key' => 'add_subcategory',
                        'label' => 'Add Subcategory',
                        'icon' => 'plus',
                        'type' => 'modal',
                        'disabled' => !empty($this->parent_id),
                    ],
                    [
                        'key' => 'toggle_status',
                        'label' => $this->is_active ? 'Mark Inactive' : 'Mark Active',
                        'icon' => $this->is_active ? 'pause' : 'play',
                        'type' => 'action',
                        'targetStatus' => !$this->is_active,
                    ],
                    [
                        'key' => 'toggle_featured',
                        'label' => $this->featured_in_nav ? 'Remove from Nav' : 'Feature in Nav',
                        'icon' => 'star',
                        'type' => 'action',
                        'targetFeatured' => !$this->featured_in_nav,
                    ],
                    [
                        'key' => 'delete',
                        'label' => 'Delete Category',
                        'icon' => 'trash',
                        'type' => 'danger',
                        'disabled' => $productCount > 0,
                        'disabledReason' => $productCount > 0 ? 'Cannot delete category containing products.' : null,
                    ],
                ],
            ],
            'subcategories' => $this->whenLoaded('children', function () {
                return $this->children->map(fn ($sub) => [
                    'id' => $sub->public_id,
                    'name' => $sub->name,
                    'slug' => $sub->slug,
                    'parentId' => $this->public_id,
                    'parentName' => $this->name,
                    'isActive' => (bool)$sub->is_active,
                    'displayOrder' => (int)$sub->display_order,
                    'productCount' => (int)($sub->products_count ?? 0),
                    'hasContextMenu' => true,
                    'contextMenu' => [
                        'canEdit' => true,
                        'canDelete' => ($sub->products_count ?? 0) === 0,
                        'canToggleStatus' => true,
                    ],
                ])->values();
            }),
            'products' => $this->whenLoaded('products', function () {
                return $this->products->map(fn ($product) => [
                    'id' => $product->public_id,
                    'name' => $product->name,
                    'slug' => $product->slug,
                    'sellingPrice' => (float)$product->selling_price,
                ])->values();
            }),
        ];
    }
}

