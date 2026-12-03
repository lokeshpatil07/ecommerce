<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\StoreSetting;
use App\Services\Shipping\ShiprocketService;
use App\Support\ApiResponse;
use App\Support\OrderAccessHelper;
use App\Support\PincodeHelper;
use Illuminate\Http\Request;

class ShippingController extends Controller
{
    /**
     * Check shipping serviceability, rates, and estimated delivery date.
     */
    public function estimate(Request $request, ShiprocketService $shiprocket)
    {
        $validated = $request->validate([
            'pincode' => 'required|string|regex:/^[1-9][0-9]{5}$/',
            'subtotal' => 'nullable|numeric|min:0',
            'isCod' => 'nullable|boolean',
        ]);

        $settings = StoreSetting::getPublicSettings();
        $freeShippingThreshold = (float)($settings['freeShippingThreshold'] ?? 499);
        $subtotal = (float)($validated['subtotal'] ?? 0);
        $isCod = (bool)($validated['isCod'] ?? false);
        $shippingFee = ($subtotal >= $freeShippingThreshold) ? 0 : 49;

        $pincode = $validated['pincode'];
        
        // Use live Shiprocket API if configured, with resilient local PincodeHelper fallback
        $srLocation = $shiprocket->isConfigured() ? $shiprocket->getPostcodeDetails($pincode) : null;
        $location = $srLocation ?: PincodeHelper::lookup($pincode);
        $city = $location['city'];
        $state = $location['state'];

        $minDays = 2;
        $maxDays = 5;
        $serviceable = true;
        $couriers = [];

        // If Shiprocket is configured, query live courier serviceability & ETD
        if ($shiprocket->isConfigured()) {
            try {
                $srResult = $shiprocket->checkServiceability($pincode, 0.2, $isCod);
                if (isset($srResult['serviceable'])) {
                    $serviceable = $srResult['serviceable'];
                    $minDays = $srResult['estimatedDays']['min'] ?? 2;
                    $maxDays = $srResult['estimatedDays']['max'] ?? 5;
                    $couriers = $srResult['couriers'] ?? [];
                }
            } catch (\Throwable $e) {
                // If provider API is unavailable, maintain resilient fallback for customer UX
            }
        }

        return ApiResponse::success([
            'pincode' => $pincode,
            'city' => $city,
            'state' => $state,
            'serviceable' => $serviceable,
            'shippingFee' => $shippingFee,
            'estimatedDays' => [
                'min' => $minDays,
                'max' => $maxDays,
            ],
            'freeShippingThreshold' => $freeShippingThreshold,
            'couriers' => $couriers,
        ]);
    }

    /**
     * Track customer order shipment with customer privacy protection.
     */
    public function trackOrder(Request $request, string $orderIdentifier, ShiprocketService $shiprocket)
    {
        $order = OrderAccessHelper::findPublicOrder($orderIdentifier);

        // Customer protection: A customer must only access their own order tracking info
        $user = OrderAccessHelper::resolveUser($request);
        if ($user) {
            if (!OrderAccessHelper::canAccessOrder($user, $order)) {
                return ApiResponse::error('FORBIDDEN', 'You are not authorized to view tracking for this order.', 403);
            }
        } else {
            // For guest requests, require customer verification (email or 10-digit phone)
            $verifyEmail = $request->input('email');
            $verifyPhone = $request->input('phone');

            if (!$verifyEmail && !$verifyPhone) {
                return ApiResponse::error(
                    'AUTHENTICATION_REQUIRED',
                    'Please log in or provide your order email/phone to access tracking information.',
                    403
                );
            }

            if (!OrderAccessHelper::verifyGuestOrder($order, $verifyEmail, $verifyPhone)) {
                return ApiResponse::error('INVALID_VERIFICATION', 'The provided verification details do not match this order.', 403);
            }
        }

        $trackingNumber = $order->tracking_number;
        $shippingDetails = $order->shipping_details ?? [];

        $trackingInfo = [
            'orderNumber' => $order->order_number,
            'orderStatus' => $order->order_status,
            'shippingStatus' => $shippingDetails['shipping_status'] ?? $shippingDetails['status'] ?? 'pending',
            'trackingNumber' => $trackingNumber,
            'courierName' => $shippingDetails['courierName'] ?? null,
            'expectedDeliveryDate' => null,
            'scans' => [],
        ];

        // Fetch live scan activities from Shiprocket and sync order status if AWB is present
        if ($trackingNumber && $shiprocket->isConfigured()) {
            try {
                $live = $shiprocket->syncOrderTracking($order);
                $trackingInfo['liveStatus'] = $live['currentStatus'] ?? null;
                $trackingInfo['orderStatus'] = $live['orderStatus'] ?? $order->order_status;
                $trackingInfo['shippingStatus'] = $live['shippingStatus'] ?? $trackingInfo['shippingStatus'];
                $trackingInfo['courierName'] = $live['courierName'] ?? $trackingInfo['courierName'];
                $trackingInfo['expectedDeliveryDate'] = $live['expectedDeliveryDate'] ?? null;
                $trackingInfo['scans'] = $live['scans'] ?? [];
            } catch (\Throwable $e) {
                // Return persisted shipping status if live query fails
            }
        }

        return ApiResponse::success($trackingInfo);
    }
}
