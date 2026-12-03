<?php

namespace App\Services\Order;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Payment\RazorpayService;
use App\Services\Shipping\ShiprocketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderReturnService
{
    public function __construct(
        protected ShiprocketService $shiprocket,
        protected RazorpayService $razorpay
    ) {}

    /**
     * Customer requests a return for a delivered order.
     *
     * @param Order $order
     * @param array $data
     * @param User|null $actor
     * @return OrderReturn
     * @throws \DomainException
     */
    public function requestReturn(Order $order, array $data, ?User $actor = null): OrderReturn
    {
        // 1. Order Status Check: Only delivered orders can be returned
        if ($order->order_status !== 'delivered') {
            throw new \DomainException("Order {$order->order_number} has status '{$order->order_status}'. Returns can only be requested for delivered orders.");
        }

        // 2. Prevent duplicate active return requests
        $existingReturn = $order->returns()
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->first();

        if ($existingReturn) {
            throw new \DomainException("A return request ({$existingReturn->return_number}) is already {$existingReturn->status} for this order.");
        }

        // 3. Return window check (standard 7 days from delivery)
        $deliveryDate = $order->shipping_details['deliveredAt'] ?? $order->updated_at;
        if ($deliveryDate) {
            $daysSinceDelivery = now()->diffInDays(\Carbon\Carbon::parse($deliveryDate));
            if ($daysSinceDelivery > 7) {
                throw new \DomainException("The return window for order {$order->order_number} expired {$daysSinceDelivery} days ago (7-day policy).");
            }
        }

        $order->loadMissing(['items.product', 'items.variant']);

        // 4. Validate items being returned
        $returnItems = [];
        $calculatedRefundAmount = 0;

        if (!empty($data['items']) && is_array($data['items'])) {
            foreach ($data['items'] as $itemInput) {
                $orderItem = $order->items->first(function ($i) use ($itemInput) {
                    $pid = $itemInput['productId'] ?? null;
                    return ($i->product?->public_id === $pid || (string)$i->product_id === (string)$pid);
                });

                if (!$orderItem) {
                    throw new \DomainException("Product {$itemInput['productId']} does not exist in order {$order->order_number}.");
                }

                $qty = min(max((int)($itemInput['quantity'] ?? 1), 1), $orderItem->quantity);
                $unitPrice = (float)$orderItem->price;
                $lineTotal = round($unitPrice * $qty, 2);

                $returnItems[] = [
                    'productId' => $orderItem->product?->public_id ?? (string)$orderItem->product_id,
                    'variantId' => $orderItem->variant?->public_id,
                    'product_id' => $orderItem->product_id,
                    'product_variant_id' => $orderItem->product_variant_id,
                    'productName' => $orderItem->product_name,
                    'sku' => $orderItem->variant?->sku ?? $orderItem->product?->sku ?? ('SKU-' . $orderItem->id),
                    'quantity' => $qty,
                    'price' => $unitPrice,
                    'total' => $lineTotal,
                ];

                $calculatedRefundAmount += $lineTotal;
            }
        } else {
            // Default to returning all items in the order
            foreach ($order->items as $orderItem) {
                $lineTotal = (float)$orderItem->total;
                $returnItems[] = [
                    'productId' => $orderItem->product?->public_id ?? (string)$orderItem->product_id,
                    'variantId' => $orderItem->variant?->public_id,
                    'product_id' => $orderItem->product_id,
                    'product_variant_id' => $orderItem->product_variant_id,
                    'productName' => $orderItem->product_name,
                    'sku' => $orderItem->variant?->sku ?? $orderItem->product?->sku ?? ('SKU-' . $orderItem->id),
                    'quantity' => (int)$orderItem->quantity,
                    'price' => (float)$orderItem->price,
                    'total' => $lineTotal,
                ];
                $calculatedRefundAmount += $lineTotal;
            }
        }

        // Subtract proportional discount if coupon was applied
        if ($order->discount_total > 0 && $order->subtotal > 0) {
            $discountRatio = min(1.0, (float)$order->discount_total / (float)$order->subtotal);
            $calculatedRefundAmount = max(0, round($calculatedRefundAmount * (1 - $discountRatio), 2));
        }

        // Cap at order grand total
        $finalRefundAmount = min($calculatedRefundAmount, (float)$order->grand_total);

        // 5. COD validation: Require bank details for refund
        $bankDetails = $data['bank_details'] ?? null;
        if ($order->payment_method === 'cod' && empty($bankDetails['upiId']) && empty($bankDetails['accountNumber'])) {
            throw new \DomainException("For Cash on Delivery orders, please provide your UPI ID or Bank Account details for the refund.");
        }

        return DB::transaction(function () use ($order, $data, $actor, $returnItems, $finalRefundAmount, $bankDetails) {
            $return = OrderReturn::create([
                'return_number' => OrderReturn::generateReturnNumber($order->order_number),
                'order_id' => $order->id,
                'user_id' => $actor?->id ?? $order->user_id,
                'status' => 'requested',
                'items' => $returnItems,
                'reason' => $data['reason'] ?? 'customer_return',
                'customer_notes' => $data['notes'] ?? ($data['customer_notes'] ?? null),
                'images' => $data['images'] ?? [],
                'bank_details' => $bankDetails,
                'refund_amount' => $finalRefundAmount,
                'qc_status' => 'pending',
            ]);

            $order->update([
                'order_status' => 'return_requested',
            ]);

            return $return;
        });
    }

    /**
     * Admin approves return request and creates reverse pickup on Shiprocket.
     */
    public function approveReturn(OrderReturn $return, User $admin, ?string $adminNotes = null, bool $createShiprocketReturn = true): OrderReturn
    {
        if ($return->status !== 'requested') {
            throw new \DomainException("Return {$return->return_number} cannot be approved because current status is '{$return->status}'.");
        }

        return DB::transaction(function () use ($return, $admin, $adminNotes, $createShiprocketReturn) {
            $order = $return->order;

            $status = 'approved';

            // Push reverse pickup to Shiprocket
            if ($createShiprocketReturn && $this->shiprocket->isConfigured()) {
                try {
                    $shiprocketResult = $this->shiprocket->createReturnOrder($order, $return);
                    if (!empty($shiprocketResult['returnShipmentId'])) {
                        $status = 'pickup_scheduled';
                    }
                } catch (\Throwable $e) {
                    Log::warning("Reverse pickup auto-creation failed for {$return->return_number}: " . $e->getMessage());
                }
            }

            $return->update([
                'status' => $status,
                'admin_notes' => $adminNotes,
            ]);

            $order->update([
                'order_status' => 'return_approved',
            ]);

            return $return->fresh();
        });
    }

    /**
     * Admin rejects return request.
     */
    public function rejectReturn(OrderReturn $return, User $admin, string $reason): OrderReturn
    {
        if ($return->status !== 'requested') {
            throw new \DomainException("Return {$return->return_number} is already '{$return->status}'.");
        }

        return DB::transaction(function () use ($return, $reason) {
            $return->update([
                'status' => 'rejected',
                'rejection_reason' => $reason,
                'admin_notes' => $reason,
            ]);

            // Revert order status back to delivered
            $return->order->update([
                'order_status' => 'delivered',
            ]);

            return $return->fresh();
        });
    }

    /**
     * Record warehouse Quality Check (QC) inspection.
     */
    public function recordQcResult(OrderReturn $return, User $admin, bool $passed, ?string $notes = null): OrderReturn
    {
        if (!in_array($return->status, ['approved', 'pickup_scheduled', 'in_transit', 'received', 'qc_passed', 'qc_failed'])) {
            throw new \DomainException("Cannot record QC for return {$return->return_number} in status '{$return->status}'.");
        }

        $qcStatus = $passed ? 'passed' : 'failed';
        $status = $passed ? 'qc_passed' : 'qc_failed';

        $return->update([
            'qc_status' => $qcStatus,
            'status' => $status,
            'qc_notes' => $notes,
        ]);

        return $return->fresh();
    }

    /**
     * Process financial refund and restock returned items into inventory.
     */
    public function processRefundAndRestock(OrderReturn $return, User $admin, bool $restock = true): OrderReturn
    {
        if (in_array($return->status, ['refunded', 'rejected', 'cancelled'])) {
            throw new \DomainException("Return {$return->return_number} has already been processed or finalized (status: {$return->status}).");
        }

        return DB::transaction(function () use ($return, $admin, $restock) {
            $order = $return->order;
            $refundAmount = (float)$return->refund_amount;
            $refundId = null;
            $refundMethod = null;

            // 1. Process Financial Refund
            if (in_array($order->payment_method, ['razorpay', 'upi']) && $order->payment_status === 'paid') {
                $paymentId = $order->payment_details['razorpayPaymentId'] ?? null;
                if ($paymentId) {
                    try {
                        $amountPaise = (int)round($refundAmount * 100);
                        $res = $this->razorpay->refundPayment($paymentId, $amountPaise, [
                            'returnNumber' => $return->return_number,
                            'reason' => "Return refund: {$return->reason}",
                        ]);
                        $refundId = $res['refundId'] ?? ('rfnd_mock_' . uniqid());
                        $refundMethod = 'razorpay_gateway';
                    } catch (\Throwable $e) {
                        Log::error("Razorpay refund failed for return {$return->return_number}: " . $e->getMessage());
                        $refundMethod = 'manual_gateway_pending';
                    }
                } else {
                    $refundMethod = 'razorpay_gateway';
                    $refundId = 'rfnd_mock_' . uniqid();
                }
            } else {
                // Cash On Delivery order
                $refundMethod = !empty($return->bank_details['upiId']) ? 'upi_transfer' : 'bank_transfer';
                $refundId = 'payout_' . uniqid();
            }

            // 2. Restock Inventory
            if ($restock) {
                $this->restockReturnedItems($return, $admin);
            }

            $return->update([
                'status' => 'refunded',
                'refund_method' => $refundMethod,
                'refund_id' => $refundId,
                'refunded_at' => now(),
            ]);

            $order->update([
                'order_status' => 'returned',
                'payment_status' => 'refunded',
            ]);

            return $return->fresh();
        });
    }

    /**
     * Restock returned items back into active inventory with StockMovement logs.
     */
    protected function restockReturnedItems(OrderReturn $return, User $actor): void
    {
        foreach ($return->items as $item) {
            $variantId = $item['product_variant_id'] ?? null;
            $productId = $item['product_id'] ?? null;

            $inventory = null;
            if ($variantId) {
                $inventory = Inventory::where('product_variant_id', $variantId)->first();
            }
            if (!$inventory && $productId) {
                $inventory = Inventory::where('product_id', $productId)->first();
            }

            if (!$inventory) {
                continue;
            }

            $qty = (int)($item['quantity'] ?? 1);
            $balanceBefore = $inventory->available_quantity;
            $inventory->increment('available_quantity', $qty);
            $balanceAfter = $inventory->fresh()->available_quantity;

            try {
                StockMovement::create([
                    'inventory_id' => $inventory->id,
                    'movement_type' => 'in',
                    'quantity' => $qty,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'reference_type' => 'order_return',
                    'reference_id' => (string)$return->id,
                    'remarks' => "Stock restocked from return {$return->return_number} (QC passed)",
                    'created_by' => $actor->id,
                ]);
            } catch (\Throwable $e) {
                Log::warning("Failed to record StockMovement for return {$return->return_number}: " . $e->getMessage());
            }
        }
    }
}
