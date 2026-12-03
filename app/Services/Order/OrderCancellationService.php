<?php

namespace App\Services\Order;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use App\Services\Payment\RazorpayService;
use App\Services\Security\AuditLogger;
use App\Services\Shipping\ShiprocketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderCancellationService
{
    protected RazorpayService $razorpay;
    protected InventoryService $inventoryService;

    public function __construct(
        protected ShiprocketService $shiprocket,
        ?RazorpayService $razorpay = null,
        ?InventoryService $inventoryService = null
    ) {
        $this->razorpay = $razorpay ?: app(RazorpayService::class);
        $this->inventoryService = $inventoryService ?: app(InventoryService::class);
    }

    /**
     * Cancel an order with full inventory restoration, Shiprocket shipment voiding, and refund tagging.
     *
     * @param Order $order
     * @param string $cancelledBy 'customer' or 'admin'
     * @param string|null $reason
     * @param User|null $actor
     * @param bool $cancelShipment
     * @return Order
     * @throws \DomainException
     */
    public function cancel(
        Order $order,
        string $cancelledBy = 'customer',
        ?string $reason = null,
        ?User $actor = null,
        bool $cancelShipment = true
    ): Order {
        // 1. Guard checks
        if ($order->order_status === 'cancelled') {
            throw new \DomainException("Order {$order->order_number} is already cancelled.");
        }

        if ($order->order_status === 'delivered') {
            throw new \DomainException("Delivered order {$order->order_number} cannot be cancelled. Please initiate a return request.");
        }

        if ($cancelledBy === 'customer') {
            if (in_array($order->order_status, ['shipped', 'delivered'])) {
                throw new \DomainException("Order {$order->order_number} has already been shipped and cannot be cancelled online. Please contact customer support.");
            }
        }

        return DB::transaction(function () use ($order, $cancelledBy, $reason, $actor, $cancelShipment) {
            $prevOrderStatus = $order->order_status;
            $prevPaymentStatus = $order->payment_status;

            // 2. Cancel Shiprocket shipment if created
            $shipmentCancelled = false;
            $shippingDetails = is_array($order->shipping_details)
                ? $order->shipping_details
                : (json_decode((string)$order->shipping_details, true) ?: []);

            $shiprocketOrderId = $shippingDetails['shiprocketOrderId'] ?? null;

            if ($cancelShipment && $shiprocketOrderId) {
                try {
                    $this->shiprocket->cancelShipment($order);
                    $shipmentCancelled = true;
                } catch (\Throwable $e) {
                    Log::warning("Order {$order->order_number} cancellation: Failed to cancel Shiprocket shipment #{$shiprocketOrderId}: " . $e->getMessage());
                    // Mark local shipping details as cancellation attempted/cancelled
                    $shippingDetails['shiprocketCancellationError'] = $e->getMessage();
                }
            }

            // Refresh shipping details after possible Shiprocket cancellation update
            $shippingDetails = is_array($order->fresh()->shipping_details)
                ? $order->fresh()->shipping_details
                : $shippingDetails;

            $shippingDetails['status'] = 'cancelled';
            $shippingDetails['shipping_status'] = 'cancelled';

            // 3. Restore inventory & stock movements idempotently
            $this->inventoryService->releaseForOrder($order, $cancelledBy, $actor);

            // 4. Restore coupon usage if applicable
            if (!empty($order->coupon_applied)) {
                $coupon = Coupon::where('code', strtoupper(trim($order->coupon_applied)))->first();
                if ($coupon && $coupon->used_count > 0) {
                    $coupon->decrement('used_count');
                }
            }

            // 5. Payment & refund details
            $paymentDetails = is_array($order->payment_details)
                ? $order->payment_details
                : (json_decode((string)$order->payment_details, true) ?: []);

            $refundStatus = 'not_applicable';
            $refundId = null;

            if ($order->payment_status === 'paid') {
                $refundStatus = 'pending';
                $refundAmount = (float)$order->grand_total;
                $paymentId = $paymentDetails['razorpayPaymentId'] ?? null;

                // Automatic gateway refund via Razorpay for prepaid transactions
                if ($paymentId && in_array($order->payment_method, ['razorpay', 'upi'])) {
                    try {
                        $amountPaise = (int)round($refundAmount * 100);
                        $refundResult = $this->razorpay->refundPayment($paymentId, $amountPaise, [
                            'orderNumber' => $order->order_number,
                            'reason' => $reason ?: "Order cancelled by {$cancelledBy}",
                        ]);

                        if (!empty($refundResult['success'])) {
                            $refundStatus = 'processed';
                            $refundId = $refundResult['refundId'] ?? null;
                            $paymentDetails['refundId'] = $refundId;
                            $paymentDetails['refundProcessedAt'] = now()->toISOString();
                        }
                    } catch (\Throwable $refundEx) {
                        Log::warning("Auto-refund failed for order {$order->order_number}: " . $refundEx->getMessage());
                        $paymentDetails['refundError'] = $refundEx->getMessage();
                    }
                }

                $paymentDetails['refundStatus'] = $refundStatus;
                $paymentDetails['refundAmount'] = $refundAmount;
                $paymentDetails['refundReason'] = $reason ?: "Order cancelled by {$cancelledBy}";
                $paymentDetails['refundInitiatedAt'] = now()->toISOString();
            } else {
                $paymentDetails['refundStatus'] = 'not_applicable';
            }

            // 6. Cancellation metadata
            $cancellationDetails = [
                'cancelledAt' => now()->toISOString(),
                'cancelledBy' => $cancelledBy,
                'cancelledById' => $actor?->id,
                'reason' => $reason ?: ($cancelledBy === 'customer' ? 'Cancelled by customer' : 'Cancelled by administrator'),
                'previousOrderStatus' => $prevOrderStatus,
                'previousPaymentStatus' => $prevPaymentStatus,
                'refundStatus' => $refundStatus,
                'refundId' => $refundId,
                'shipmentCancelled' => $shipmentCancelled,
            ];

            $shippingDetails['cancellation'] = $cancellationDetails;
            $paymentDetails['cancellation'] = $cancellationDetails;

            $order->update([
                'order_status' => 'cancelled',
                'shipping_details' => $shippingDetails,
                'payment_details' => $paymentDetails,
            ]);

            AuditLogger::log('order.cancelled', 'success', $actor, 'order', $order->public_id, [
                'order_number' => $order->order_number,
                'cancelled_by' => $cancelledBy,
                'refund_status' => $refundStatus,
            ]);

            return $order->fresh(['items']);
        });
    }
}
