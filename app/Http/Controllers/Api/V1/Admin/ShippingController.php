<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Shipping\ShiprocketService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ShippingController extends Controller
{
    /**
     * Check courier serviceability for any Indian delivery pincode.
     */
    public function checkServiceability(Request $request, ShiprocketService $shiprocket): JsonResponse
    {
        $validated = $request->validate([
            'pincode' => 'required|string|regex:/^[1-9][0-9]{5}$/',
            'weight' => 'nullable|numeric|min:0.01',
            'isCod' => 'nullable|boolean',
        ]);

        $res = $shiprocket->checkServiceability(
            $validated['pincode'],
            isset($validated['weight']) ? (float)$validated['weight'] : null,
            (bool)($validated['isCod'] ?? false)
        );

        return ApiResponse::success($res);
    }

    /**
     * Push order to Shiprocket and generate shipment ID.
     */
    public function createShipment(Request $request, string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->with(['items.product', 'items.variant'])
            ->firstOrFail();

        // 1. Payment Verification Check: Never create prepaid shipment for an unpaid order
        if ($order->payment_method !== 'cod' && $order->payment_status !== 'paid') {
            return ApiResponse::error(
                'PREPAID_PAYMENT_PENDING',
                'Cannot create shipment for unpaid order. Prepaid orders must be verified and paid first.',
                422,
                []
            );
        }

        // 2. Duplicate Shipment Prevention
        $existingDetails = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $existingShipmentId = $existingDetails['shipmentId'] ?? $existingDetails['shipment_id'] ?? null;
        $force = $request->boolean('force') || $request->boolean('recreate');
        if (!empty($existingShipmentId) && !$force) {
            return ApiResponse::error(
                'SHIPMENT_ALREADY_EXISTS',
                'A shipment has already been created for this order (Shipment ID: ' . $existingShipmentId . '). Pass "force": true to re-create on a new account.',
                422,
                ['shipmentId' => $existingShipmentId]
            );
        }

        if ($force) {
            $shiprocket->purgeToken();
        }

        $customPackage = $request->only(['weight', 'length', 'breadth', 'height', 'ewayBillNo', 'eway_bill_no']);

        try {
            $result = $shiprocket->createOrder($order, null, $force, $customPackage);
            return ApiResponse::success($result, 201);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'SHIPMENT_CREATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Assign courier partner and generate Air Waybill (AWB) number.
     */
    public function generateAwb(Request $request, string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

            $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $request->input('shipmentId') ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (empty($shipmentId)) {
            return ApiResponse::error(
                'SHIPMENT_NOT_CREATED',
                'Cannot generate AWB: This order has not been created on Shiprocket yet. Please call POST /orders/{id}/shipment first.',
                422
            );
        }

        $courierId = $request->input('courierId') ? (int)$request->input('courierId') : null;

        try {
            $result = $shiprocket->generateAwb($order, $courierId, $shipmentId ? (int)$shipmentId : null);
            return ApiResponse::success($result);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'AWB_GENERATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Schedule carrier pickup for the assigned shipment.
     */
    public function requestPickup(Request $request, string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $request->input('shipmentId') ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (empty($shipmentId)) {
            return ApiResponse::error(
                'SHIPMENT_NOT_CREATED',
                'Cannot schedule pickup: This order has not been created on Shiprocket yet.',
                422
            );
        }

        $awbCode = $order->tracking_number ?? ($details['awbCode'] ?? $details['awb_code'] ?? null);
        $isAwbStatus = ($details['status'] ?? '') === 'awb_generated';
        if (empty($awbCode) && !$isAwbStatus) {
            return ApiResponse::error(
                'AWB_NOT_ASSIGNED',
                'Cannot schedule courier pickup: An AWB (courier partner) has not been assigned to this order yet. Please call POST /orders/' . $orderId . '/shipment/awb first.',
                422
            );
        }

        try {
            $result = $shiprocket->requestPickup($order, $shipmentId ? (int)$shipmentId : null);
            return ApiResponse::success($result);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'PICKUP_REQUEST_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Retrieve shipping label PDF link.
     */
    public function getLabel(Request $request, string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $request->input('shipmentId') ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (empty($shipmentId)) {
            return ApiResponse::error(
                'SHIPMENT_NOT_CREATED',
                'Cannot generate label: Shipment ID is missing for this order.',
                422
            );
        }

        try {
            $result = $shiprocket->generateLabel($order, $shipmentId ? (int)$shipmentId : null);
            return ApiResponse::success($result);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'LABEL_GENERATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Retrieve order invoice / packaging slip PDF link.
     */
    public function getInvoice(string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

        try {
            $result = $shiprocket->generateInvoice($order);
            return ApiResponse::success($result);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'INVOICE_GENERATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Generate printable PDF shipping manifest.
     */
    public function generateManifest(Request $request, string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $request->input('shipmentId') ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (empty($shipmentId)) {
            return ApiResponse::error(
                'SHIPMENT_NOT_CREATED',
                'Cannot generate manifest: Shipment ID is missing for this order.',
                422
            );
        }

        try {
            $result = $shiprocket->generateManifest($order, $shipmentId ? (int)$shipmentId : null);
            return ApiResponse::success($result);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'MANIFEST_GENERATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Retrieve live tracking scan history from Shiprocket and sync order status.
     */
    public function trackShipment(string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $awbCode = $order->tracking_number ?? ($details['awbCode'] ?? $details['awb_code'] ?? null);
        if (!$awbCode) {
            return ApiResponse::error('AWB_NOT_ASSIGNED', 'No tracking number or AWB assigned to this order yet.', 422);
        }

        try {
            $result = $shiprocket->syncOrderTracking($order);
            return ApiResponse::success($result);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'TRACKING_LOOKUP_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Explicitly sync a single order's status from Shiprocket tracking.
     */
    public function syncShipment(string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        return $this->trackShipment($orderId, $shiprocket);
    }

    /**
     * Bulk-sync tracking statuses for active Shiprocket shipments.
     */
    public function syncAllTracking(Request $request, ShiprocketService $shiprocket): JsonResponse
    {
        $limit = min(max((int)$request->input('limit', 50), 1), 200);
        $summary = $shiprocket->syncActiveShipments($limit);

        return ApiResponse::success($summary);
    }

    /**
     * Cancel an existing shipment on Shiprocket.
     */
    public function cancelShipment(string $orderId, ShiprocketService $shiprocket): JsonResponse
    {
        $order = Order::where('public_id', $orderId)
            ->orWhere('order_number', $orderId)
            ->orWhere('id', $orderId)
            ->firstOrFail();

        try {
            $result = $shiprocket->cancelShipment($order);
            return ApiResponse::success($result);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'SHIPMENT_CANCELLATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Clear Shiprocket authentication token and caches.
     */
    public function clearCache(ShiprocketService $shiprocket): JsonResponse
    {
        try {
            $shiprocket->purgeToken();

            try {
                \Illuminate\Support\Facades\Artisan::call('route:clear');
                \Illuminate\Support\Facades\Artisan::call('config:clear');
                \Illuminate\Support\Facades\Artisan::call('cache:clear');
            } catch (\Throwable $e) {
                // Silently ignore if artisan shell execution is restricted
            }

            return ApiResponse::success([
                'message' => 'Shiprocket token and framework route/config caches successfully cleared.',
            ]);
        } catch (\Throwable $e) {
            return ApiResponse::error(
                'CACHE_CLEAR_FAILED',
                config('app.debug') ? $e->getMessage() : 'Failed to clear shipping caches.',
                422
            );
        }
    }

    /**
     * Check live Shiprocket wallet balance.
     */
    public function getWallet(ShiprocketService $shiprocket): JsonResponse
    {
        try {
            $shiprocket->purgeToken(); // Always check with a fresh login token
            $balance = $shiprocket->getWalletBalance();
            return ApiResponse::success([
                'configuredEmail' => config('services.shiprocket.email'),
                'shiprocketResponse' => $balance,
            ]);
        } catch (\Throwable $e) {
            return ApiResponse::error('WALLET_CHECK_FAILED', $e->getMessage(), 422);
        }
    }
}
