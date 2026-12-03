<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Order\OrderCancellationService;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $query = Order::with('items');

        if ($request->filled('status')) {
            $query->where('order_status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('order_number', 'like', '%' . $request->search . '%')
                    ->orWhere('shipping_address->fullName', 'like', '%' . $request->search . '%')
                    ->orWhere('shipping_address->email', 'like', '%' . $request->search . '%')
                    ->orWhere('shipping_address->phone', 'like', '%' . $request->search . '%');
            });
        }

        $limit = min(max((int)$request->input('limit', 20), 1), 100);
        $paginated = $query->latest()->paginate($limit);

        $items = $paginated->getCollection()->map(fn($o) => $this->transformOrder($o))->values();

        return ApiResponse::success($items, 200, [
            'page' => $paginated->currentPage(),
            'limit' => $paginated->perPage(),
            'total' => $paginated->total(),
            'totalPages' => $paginated->lastPage(),
        ]);
    }

    public function show(string $id)
    {
        $order = Order::where('public_id', $id)
            ->orWhere('order_number', $id)
            ->orWhere('id', $id)
            ->with('items')
            ->firstOrFail();

        return ApiResponse::success($this->transformOrder($order));
    }

    public function cancel(Request $request, string $id, OrderCancellationService $cancellationService)
    {
        $order = Order::where('public_id', $id)
            ->orWhere('order_number', $id)
            ->orWhere('id', $id)
            ->with('items')
            ->firstOrFail();

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
            'cancelShipment' => 'nullable|boolean',
        ]);

        try {
            $cancelledOrder = $cancellationService->cancel(
                $order,
                'admin',
                $validated['reason'] ?? 'Cancelled by administrator',
                $request->user(),
                $validated['cancelShipment'] ?? true
            );

            return ApiResponse::success(
                $this->transformOrder($cancelledOrder),
                200,
                ['message' => "Order {$order->order_number} has been successfully cancelled."]
            );
        } catch (\DomainException $e) {
            return ApiResponse::error(
                'ORDER_CANCELLATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    public function updateStatus(Request $request, string $id, OrderCancellationService $cancellationService)
    {
        $order = Order::where('public_id', $id)
            ->orWhere('order_number', $id)
            ->orWhere('id', $id)
            ->with('items')
            ->firstOrFail();

        $validated = $request->validate([
            'orderStatus' => ['sometimes', Rule::in(['placed', 'confirmed', 'processing', 'shipped', 'delivered', 'cancelled'])],
            'trackingNumber' => 'nullable|string|max:100',
            'paymentStatus' => ['sometimes', Rule::in(['pending', 'paid', 'failed'])],
            'reason' => 'nullable|string|max:500',
        ]);

        // If status is transitioning to cancelled, execute complete cancellation workflow
        if (isset($validated['orderStatus']) && $validated['orderStatus'] === 'cancelled' && $order->order_status !== 'cancelled') {
            try {
                $order = $cancellationService->cancel(
                    $order,
                    'admin',
                    $validated['reason'] ?? 'Status updated to cancelled by administrator',
                    $request->user(),
                    true
                );
            } catch (\DomainException $e) {
                return ApiResponse::error('ORDER_CANCELLATION_FAILED', $e->getMessage(), 422);
            }
        }

        $data = [];
        if (isset($validated['orderStatus']) && $validated['orderStatus'] !== 'cancelled') {
            $data['order_status'] = $validated['orderStatus'];
        }
        if (array_key_exists('trackingNumber', $validated)) {
            $data['tracking_number'] = $validated['trackingNumber'];
        }
        if (isset($validated['paymentStatus'])) {
            $data['payment_status'] = $validated['paymentStatus'];
        }

        if (!empty($data)) {
            $order->update($data);
            AuditLogger::log('admin.order_status_updated', 'success', $request->user(), 'order', $order->public_id, [
                'order_number' => $order->order_number,
                'changes' => $data,
            ], $request);
        }

        return ApiResponse::success($this->transformOrder($order->fresh(['items'])));
    }

    private function transformOrder(Order $order): array
    {
        $items = $order->items->map(fn($i) => [
            'productId' => $i->product?->public_id ?? (string)$i->product_id,
            'variantId' => $i->variant?->public_id,
            'productName' => $i->product_name,
            'productImage' => MediaHelper::publicUrl($i->product_image),
            'price' => (float)$i->price,
            'quantity' => (int)$i->quantity,
            'total' => (float)$i->total,
        ])->values();

        $shippingDetails = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);
        $shipmentId = $shippingDetails['shipmentId'] ?? $shippingDetails['shipment_id'] ?? null;
        $shiprocketOrderId = $shippingDetails['shiprocketOrderId'] ?? $shippingDetails['shiprocket_order_id'] ?? null;

        $res = [
            'id' => $order->public_id,
            'orderNumber' => $order->order_number,
            'createdAt' => $order->created_at->toISOString(),
            'items' => $items,
            'subtotal' => (float)$order->subtotal,
            'discountTotal' => (float)$order->discount_total,
            'shippingFee' => (float)$order->shipping_fee,
            'grandTotal' => (float)$order->grand_total,
            'couponApplied' => $order->coupon_applied,
            'shippingAddress' => $order->shipping_address,
            'paymentMethod' => $order->payment_method,
            'paymentStatus' => $order->payment_status,
            'orderStatus' => $order->order_status,
            'trackingNumber' => $order->tracking_number,
            'shipmentId' => $shipmentId !== null ? (int)$shipmentId : null,
            'shiprocketOrderId' => $shiprocketOrderId !== null ? (int)$shiprocketOrderId : null,
            'shippingStatus' => $shippingDetails['shipping_status'] ?? $shippingDetails['status'] ?? null,
        ];

        if ($order->payment_details) {
            $res['payment'] = $order->payment_details;
        }

        if (!empty($shippingDetails)) {
            $res['shippingDetails'] = $shippingDetails;
        }

        if (isset($shippingDetails['cancellation'])) {
            $res['cancellationDetails'] = $shippingDetails['cancellation'];
        }

        return $res;
    }
}

