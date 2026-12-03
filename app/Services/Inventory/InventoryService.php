<?php

namespace App\Services\Inventory;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    /**
     * Validate and reserve/deduct stock atomically inside an active DB transaction.
     *
     * @param array<int, array{product: Product, variant: ?ProductVariant, quantity: int}> $items
     */
    public function reserveForOrder(Order $order, array $items, ?User $actor = null): void
    {
        if ($order->stock_reserved_at !== null) {
            return;
        }

        foreach ($items as $item) {
            /** @var Product $product */
            $product = $item['product'];
            /** @var ?ProductVariant $variant */
            $variant = $item['variant'];
            $qty = (int) $item['quantity'];

            if (!$product->track_inventory) {
                continue;
            }

            if (!$variant) {
                $variant = $product->variants()->orderBy('id')->first();
            }

            // Legacy/minimal fixtures without variants/inventories are skipped unless inventory exists
            if (!$variant) {
                continue;
            }

            $inventory = Inventory::where('product_variant_id', $variant->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (!$inventory) {
                continue;
            }

            $sellable = max(0, $inventory->available_quantity - $inventory->reserved_quantity);
            if ($sellable < $qty) {
                throw ValidationException::withMessages([
                    'items' => "Insufficient stock for {$product->name}. Available: {$sellable}.",
                ]);
            }

            $balanceBefore = $inventory->available_quantity;
            $inventory->decrement('available_quantity', $qty);
            $balanceAfter = $inventory->fresh()->available_quantity;

            StockMovement::create([
                'inventory_id' => $inventory->id,
                'movement_type' => 'out',
                'quantity' => -$qty,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reference_type' => 'order_checkout',
                'reference_id' => (string) $order->id,
                'remarks' => "Stock reserved for order {$order->order_number}",
                'created_by' => $actor?->id,
            ]);
        }

        $order->forceFill(['stock_reserved_at' => now()])->save();
    }

    /**
     * Restore stock for a cancelled order idempotently inside a DB transaction.
     */
    public function releaseForOrder(Order $order, string $cancelledBy, ?User $actor = null): void
    {
        if ($order->stock_released_at !== null) {
            return;
        }

        $alreadyRestored = StockMovement::where('reference_type', 'order_cancellation')
            ->where('reference_id', (string) $order->id)
            ->exists();

        if ($alreadyRestored) {
            $order->forceFill(['stock_released_at' => now()])->save();
            return;
        }

        $order->loadMissing('items');

        foreach ($order->items as $item) {
            $variantId = $item->product_variant_id;
            if (!$variantId && $item->product_id) {
                $variantId = ProductVariant::where('product_id', $item->product_id)->orderBy('id')->value('id');
            }
            if (!$variantId) {
                continue;
            }

            $inventory = Inventory::where('product_variant_id', $variantId)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if (!$inventory) {
                continue;
            }

            $qty = (int) $item->quantity;
            $balanceBefore = $inventory->available_quantity;
            $inventory->increment('available_quantity', $qty);
            $balanceAfter = $inventory->fresh()->available_quantity;

            StockMovement::create([
                'inventory_id' => $inventory->id,
                'movement_type' => 'in',
                'quantity' => $qty,
                'balance_before' => $balanceBefore,
                'balance_after' => $balanceAfter,
                'reference_type' => 'order_cancellation',
                'reference_id' => (string) $order->id,
                'remarks' => "Stock restored from cancelled order {$order->order_number} ({$cancelledBy})",
                'created_by' => $actor?->id,
            ]);
        }

        $order->forceFill(['stock_released_at' => now()])->save();
    }
}
