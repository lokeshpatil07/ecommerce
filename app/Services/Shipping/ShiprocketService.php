<?php

namespace App\Services\Shipping;

use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\WebhookEvent;
use App\Services\Security\AuditLogger;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ShiprocketService implements ShippingProviderInterface
{
    protected ?string $email;
    protected ?string $password;
    protected string $baseUrl;
    protected string $pickupLocation;
    protected string $pickupPincode;
    protected float $defaultWeight;
    protected array $defaultDimensions;
    protected ?string $webhookToken;

    public function __construct()
    {
        $this->email = config('services.shiprocket.email');
        $this->password = config('services.shiprocket.password');
        $this->baseUrl = rtrim(config('services.shiprocket.base_url', 'https://apiv2.shiprocket.in/v1/external'), '/');
        $this->pickupLocation = (string)config('services.shiprocket.pickup_location', 'work');
        $this->pickupPincode = (string)config('services.shiprocket.pickup_pincode', '411014');
        $this->defaultWeight = (float)config('services.shiprocket.default_weight', 0.2);
        $this->defaultDimensions = config('services.shiprocket.default_dimensions', [
            'length' => 10,
            'breadth' => 10,
            'height' => 5,
        ]);
        $this->webhookToken = config('services.shiprocket.webhook_token');
    }

    /**
     * Safely update order with shipping details, auto-healing missing database columns if needed.
     */
    public function updateOrderShipping(Order $order, array $attributes): void
    {
        try {
            $order->update($attributes);
        } catch (\Illuminate\Database\QueryException $e) {
            // Error 1054: Unknown column 'shipping_details'
            if (str_contains($e->getMessage(), '1054') && str_contains($e->getMessage(), 'shipping_details')) {
                try {
                    DB::statement("ALTER TABLE `orders` ADD COLUMN `shipping_details` JSON NULL AFTER `tracking_number`");
                    $order->update($attributes);
                    return;
                } catch (\Throwable $altEx) {
                    Log::error('Auto-creation of shipping_details column failed: ' . $altEx->getMessage());
                }
            }
            throw $e;
        }
    }

    /**
     * Check if Shiprocket credentials are fully configured.
     */
    public function isConfigured(): bool
    {
        return !empty($this->email) && !empty($this->password);
    }

    /**
     * Cache key uniquely tied to the configured Shiprocket email.
     */
    public function getTokenCacheKey(): string
    {
        return 'shiprocket_jwt_token_' . md5(strtolower(trim($this->email ?? 'default')));
    }

    /**
     * Purge all Shiprocket token and session caches.
     */
    public function purgeToken(): void
    {
        Cache::forget('shiprocket_jwt_token');
        Cache::forget('shiprocket_jwt_email');
        if ($this->email) {
            Cache::forget($this->getTokenCacheKey());
        }
        try {
            DB::table('cache')->where('key', 'like', '%shiprocket%')->delete();
        } catch (\Throwable $e) {
            // non-fatal
        }
    }

    /**
     * Fetch current prepaid wallet balance and account details from Shiprocket.
     */
    public function getWalletBalance(): array
    {
        $balance = null;
        $response = $this->requestWithAuth('GET', '/account/details/wallet-balance');
        if ($response->successful()) {
            $balance = $response->json();
        } else {
            $alt = $this->requestWithAuth('GET', '/wallet/balance');
            if ($alt->successful()) {
                $balance = $alt->json();
            }
        }

        // Try to fetch profile/company details to verify which account is logged in
        $profile = null;
        try {
            $profileRes = $this->requestWithAuth('GET', '/settings/company/profile');
            if ($profileRes->successful()) {
                $profile = $profileRes->json();
            }
        } catch (\Throwable $e) {
            // non-fatal
        }

        return [
            'email' => $this->email,
            'balance' => $balance,
            'profile' => $profile['data'] ?? $profile,
        ];
    }

    /**
     * Obtain or cache JWT Authentication Token from Shiprocket.
     */
    public function getToken(): string
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Shiprocket credentials (SHIPROCKET_EMAIL, SHIPROCKET_PASSWORD) are not configured.');
        }

        $cachedEmail = Cache::get('shiprocket_jwt_email');
        if ($cachedEmail !== null && strtolower(trim($cachedEmail)) !== strtolower(trim($this->email))) {
            // Configured email changed! Invalidate old token immediately
            $this->purgeToken();
        }

        $cacheKey = $this->getTokenCacheKey();

        $fetchToken = function () {
            $response = Http::timeout(15)->post($this->baseUrl . '/auth/login', [
                'email' => $this->email,
                'password' => $this->password,
            ]);

            if (!$response->successful()) {
                $errorMsg = $response->json('message') ?? 'Invalid Shiprocket credentials or login error.';
                Log::error('Shiprocket Login Failed', ['status' => $response->status(), 'response' => $response->json()]);
                throw new \RuntimeException('Shiprocket authentication failed: ' . $errorMsg);
            }

            $token = $response->json('token');
            if (empty($token)) {
                throw new \RuntimeException('Shiprocket login response did not contain a valid JWT token.');
            }

            Cache::put('shiprocket_jwt_email', $this->email, now()->addDays(9));
            Cache::put('shiprocket_jwt_token', $token, now()->addDays(9));

            return $token;
        };

        try {
            $token = Cache::remember($cacheKey, now()->addDays(9), $fetchToken);
            Cache::put('shiprocket_jwt_token', $token, now()->addDays(9));
            return $token;
        } catch (\Throwable $cacheEx) {
            Log::warning('Shiprocket cache lookup failed, fetching token directly: ' . $cacheEx->getMessage());
            return $fetchToken();
        }
    }

    /**
     * Authenticated HTTP request wrapper with auto-retry on expired token.
     */
    protected function requestWithAuth(string $method, string $endpoint, array $data = [], bool $retry = true): Response
    {
        $token = $this->getToken();

        $request = Http::baseUrl($this->baseUrl)
            ->withToken($token)
            ->acceptJson()
            ->timeout(15);

        $response = match (strtoupper($method)) {
            'GET' => $request->get($endpoint, $data),
            'POST' => $request->post($endpoint, $data),
            'PUT' => $request->put($endpoint, $data),
            'DELETE' => $request->delete($endpoint, $data),
            default => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
        };

        // If 401 Unauthorized occurs, invalidate cached token and retry once
        if ($response->status() === 401 && $retry) {
            $this->purgeToken();
            return $this->requestWithAuth($method, $endpoint, $data, false);
        }

        return $response;
    }

    /**
     * Retrieve city and state from Shiprocket for a given Indian postal code.
     * Route: GET /open/postcode/details?postcode={postcode}
     */
    public function getPostcodeDetails(string $pincode): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $clean = preg_replace('/\D/', '', $pincode);
        $cacheKey = 'sr_postcode_' . $clean;

        return Cache::remember($cacheKey, now()->addDays(30), function () use ($clean) {
            try {
                $response = $this->requestWithAuth('GET', '/open/postcode/details', [
                    'postcode' => $clean,
                ]);

                if ($response->successful()) {
                    $json = $response->json();
                    $details = $json['postcode_details'] ?? $json['data'] ?? $json;
                    $city = $details['city'] ?? $details['district'] ?? null;
                    $state = $details['state'] ?? $details['state_name'] ?? null;

                    if (!empty($city) && !empty($state)) {
                        return [
                            'city' => trim((string)$city),
                            'state' => trim((string)$state),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::debug("Shiprocket postcode lookup failed for {$clean}: " . $e->getMessage());
            }

            return null;
        });
    }

    /**
     * Check courier serviceability, rates, and ETD for a customer delivery pincode.
     */
    public function checkServiceability(string $deliveryPincode, ?float $weight = null, bool $isCod = false): array
    {
        $weight = $weight ?: $this->defaultWeight;

        $response = $this->requestWithAuth('GET', '/courier/serviceability/', [
            'pickup_postcode' => $this->pickupPincode,
            'delivery_postcode' => $deliveryPincode,
            'weight' => $weight,
            'cod' => $isCod ? 1 : 0,
            'length' => $this->defaultDimensions['length'],
            'breadth' => $this->defaultDimensions['breadth'],
            'height' => $this->defaultDimensions['height'],
        ]);

        if (!$response->successful()) {
            return [
                'serviceable' => false,
                'pincode' => $deliveryPincode,
                'message' => $response->json('message') ?? 'Courier serviceability check failed from provider.',
                'couriers' => [],
            ];
        }

        $body = $response->json();
        $courierList = $body['data']['available_courier_companies'] ?? [];

        if (empty($courierList)) {
            return [
                'serviceable' => false,
                'pincode' => $deliveryPincode,
                'message' => 'No courier partners currently service pincode ' . $deliveryPincode,
                'couriers' => [],
            ];
        }

        $formattedCouriers = collect($courierList)->map(function ($c) {
            return [
                'courierCompanyId' => (int)$c['courier_company_id'],
                'courierName' => (string)$c['courier_name'],
                'rate' => (float)($c['rate'] ?? 0),
                'etd' => $c['etd'] ?? null,
                'estimatedDeliveryDays' => (int)($c['estimated_delivery_days'] ?? 3),
                'rating' => (float)($c['rating'] ?? 4.0),
                'cod' => (bool)($c['cod'] ?? false),
            ];
        })->sortBy('rate')->values()->toArray();

        $cheapest = $formattedCouriers[0] ?? null;
        $recommended = collect($formattedCouriers)->sortByDesc('rating')->first() ?? $cheapest;

        $minDays = collect($formattedCouriers)->min('estimatedDeliveryDays') ?: 2;
        $maxDays = collect($formattedCouriers)->max('estimatedDeliveryDays') ?: 5;

        $detectedCity = $body['data']['destination_city'] ?? $body['data']['city'] ?? null;
        $detectedState = $body['data']['destination_state'] ?? $body['data']['state'] ?? null;

        return [
            'serviceable' => true,
            'pincode' => $deliveryPincode,
            'city' => $detectedCity,
            'state' => $detectedState,
            'pickupPincode' => $this->pickupPincode,
            'weightKg' => $weight,
            'isCod' => $isCod,
            'estimatedDays' => [
                'min' => $minDays,
                'max' => $maxDays,
            ],
            'recommendedCourier' => $recommended,
            'cheapestCourier' => $cheapest,
            'couriers' => $formattedCouriers,
        ];
    }

    /**
     * Calculate dynamic package metrics (weight and dimensions) based on items and gift box.
     */
    public function calculatePackageMetrics(Order $order, array $custom = []): array
    {
        $totalQuantity = (int)$order->items->sum('quantity');
        $hasGiftBox = (bool)($order->gift_box_fee > 0 || !empty($order->shipping_details['giftBox']));

        $length = (float)($custom['length'] ?? 0);
        $breadth = (float)($custom['breadth'] ?? 0);
        $height = (float)($custom['height'] ?? 0);
        $weight = (float)($custom['weight'] ?? 0);

        // Check if products have specified weights in their specifications/shipping json
        $totalProductWeight = 0;
        foreach ($order->items as $item) {
            $productShipping = $item->product?->shipping ?? [];
            $productSpecs = $item->product?->specifications ?? [];
            $itemWeight = (float)($productShipping['weight'] ?? ($productSpecs['weight'] ?? 0));
            $totalProductWeight += ($itemWeight * (int)$item->quantity);
        }

        // Dynamic Weight:
        if ($weight <= 0) {
            if ($totalProductWeight > 0) {
                $weight = round(max(0.1, $totalProductWeight + 0.05), 2);
            } else {
                // Heuristic: base packaging 100g + 40g per jewellery item (+ 100g if premium gift box)
                $calcWeight = 0.10 + ($totalQuantity * 0.04) + ($hasGiftBox ? 0.10 : 0);
                $weight = round(max($this->defaultWeight, $calcWeight), 2);
            }
        }

        // Dynamic Dimensions:
        if ($length <= 0 || $breadth <= 0 || $height <= 0) {
            if ($hasGiftBox) {
                // Premium Gift Box size
                $length = max(15.0, (float)$this->defaultDimensions['length']);
                $breadth = max(12.0, (float)$this->defaultDimensions['breadth']);
                $height = max(6.0, (float)$this->defaultDimensions['height']);
            } elseif ($totalQuantity > 3) {
                // Multi-item larger parcel
                $length = 14.0;
                $breadth = 11.0;
                $height = 6.0;
            } else {
                // Standard jewellery box
                $length = (float)$this->defaultDimensions['length'];
                $breadth = (float)$this->defaultDimensions['breadth'];
                $height = (float)$this->defaultDimensions['height'];
            }
        }

        return [
            'length' => $length,
            'breadth' => $breadth,
            'height' => $height,
            'weight' => $weight,
        ];
    }

    /**
     * Alias for createOrder to create a shipment on Shiprocket.
     */
    public function createShipment(Order $order, ?string $pickupLocation = null, bool $force = false, array $customPackage = []): array
    {
        return $this->createOrder($order, $pickupLocation, $force, $customPackage);
    }

    /**
     * Create an order and shipment on Shiprocket.
     */
    public function createOrder(Order $order, ?string $pickupLocation = null, bool $force = false, array $customPackage = []): array
    {
        // 1. Duplicate shipment protection
        if (!$force && !empty($order->shipping_details['shipmentId'])) {
            throw new \RuntimeException("A Shiprocket shipment has already been created for order {$order->order_number} (Shipment ID: {$order->shipping_details['shipmentId']}). Pass force=true to override.");
        }

        // 2. Strict Payment Verification: Never create prepaid shipment for an unpaid order
        if ($order->payment_method !== 'cod' && $order->payment_status !== 'paid') {
            throw new \RuntimeException("Cannot create shipment for unpaid order {$order->order_number}. Prepaid orders must be verified and paid first.");
        }

        $shipping = $order->shipping_address ?? [];
        $fullName = trim($shipping['fullName'] ?? 'Valued Customer');
        $nameParts = explode(' ', $fullName, 2);
        $firstName = $nameParts[0];
        $lastName = $nameParts[1] ?? '.';

        $phone = preg_replace('/\D/', '', $shipping['phone'] ?? '9999999999');
        if (strlen($phone) > 10 && str_starts_with($phone, '91')) {
            $phone = substr($phone, 2);
        }

        $orderItems = $order->items->map(function ($item) {
            return [
                'name' => $item->product_name,
                'sku' => $item->variant?->sku ?? $item->product?->sku ?? ('SKU-' . $item->id),
                'units' => (int)$item->quantity,
                'selling_price' => (float)$item->price,
                'discount' => 0,
                'tax' => 0,
                'hsn' => 7117, // Indian GST HSN Code for Imitation Jewellery
            ];
        })->values()->toArray();

        // Enforce registered pickup location (SonaraaKharadi)
        $pickup = $this->pickupLocation;

        $isCod = ($order->payment_method === 'cod');

        $metrics = $this->calculatePackageMetrics($order, $customPackage);

        $payload = [
            'order_id' => $order->order_number,
            'order_date' => $order->created_at->format('Y-m-d H:i'),
            'pickup_location' => $pickup,
            'channel_id' => '',
            'comment' => 'Sonaraa 18K Anti-Tarnish Jewellery',
            'billing_customer_name' => $firstName,
            'billing_last_name' => $lastName,
            'billing_address' => $shipping['addressLine1'] ?? 'Address',
            'billing_address_2' => $shipping['addressLine2'] ?? '',
            'billing_city' => $shipping['city'] ?? 'Pune',
            'billing_pincode' => $shipping['pincode'] ?? '411014',
            'billing_state' => $shipping['state'] ?? 'Maharashtra',
            'billing_country' => 'India',
            'billing_email' => $shipping['email'] ?? 'customer@sonaraa.com',
            'billing_phone' => $phone,
            'shipping_is_billing' => true,
            'order_items' => $orderItems,
            'payment_method' => $isCod ? 'COD' : 'Prepaid',
            'shipping_charges' => (float)$order->shipping_fee,
            'giftwrap_charges' => (float)$order->gift_box_fee,
            'total_discount' => (float)$order->discount_total,
            'sub_total' => (float)$order->subtotal,
            'length' => $metrics['length'],
            'breadth' => $metrics['breadth'],
            'height' => $metrics['height'],
            'weight' => $metrics['weight'],
        ];

        if (!empty($customPackage['ewayBillNo']) || !empty($customPackage['eway_bill_no'])) {
            $payload['ewaybill_no'] = $customPackage['ewayBillNo'] ?? $customPackage['eway_bill_no'];
        }

        $response = $this->requestWithAuth('POST', '/orders/create/adhoc', $payload);
        $res = $response->json();

        // Auto-recovery: If wrong pickup location was provided, auto-retry with first valid registered location
        if (isset($res['data']['data'][0]['pickup_location']) && (str_contains($res['message'] ?? '', 'Pickup location') || empty($res['order_id']))) {
            $fallbackPickup = $res['data']['data'][0]['pickup_location'];
            Log::warning("Shiprocket rejected pickup location '{$pickup}'. Auto-retrying with registered location '{$fallbackPickup}'");
            $payload['pickup_location'] = $fallbackPickup;
            $pickup = $fallbackPickup;
            $response = $this->requestWithAuth('POST', '/orders/create/adhoc', $payload);
            $res = $response->json();
        }

        $shiprocketOrderId = $res['order_id'] ?? null;
        $shipmentId = $res['shipment_id'] ?? null;

        if (!$response->successful() || empty($shiprocketOrderId) || empty($shipmentId)) {
            $msg = $res['message'] ?? 'Shiprocket order creation failed.';
            if (isset($res['errors'])) {
                $msg .= ' ' . json_encode($res['errors']);
            }
            Log::error('Shiprocket Create Order Failed', ['order' => $order->order_number, 'response' => $res]);
            throw new \RuntimeException($msg);
        }

        $details = $order->shipping_details ?: [];
        $details['provider'] = 'shiprocket';
        $details['shiprocketOrderId'] = $shiprocketOrderId;
        $details['shipmentId'] = $shipmentId;
        $details['status'] = 'ready_to_ship';
        $details['shipping_status'] = 'ready_to_ship';
        $details['pickupLocation'] = $pickup;
        $details['package'] = $metrics;
        $details['createdAt'] = now()->toISOString();

        // Update shipping details; order_status remains confirmed/processing
        $this->updateOrderShipping($order, [
            'shipping_details' => $details,
        ]);

        $responsePayload = [
            'success' => true,
            'shiprocketOrderId' => $shiprocketOrderId,
            'shipmentId' => $shipmentId,
            'status' => 'ready_to_ship',
        ];

        // Generate AWB internally when shipment is created; pickup scheduling remains manual on admin's will
        try {
            $awbResult = $this->generateAwb($order->fresh(), null, (int) $shipmentId);
            if (!empty($awbResult['awbCode'])) {
                $responsePayload['awbCode'] = $awbResult['awbCode'];
                $responsePayload['courierName'] = $awbResult['courierName'] ?? null;
                $responsePayload['courierCompanyId'] = $awbResult['courierCompanyId'] ?? null;
                $responsePayload['status'] = 'awb_generated';
            }
        } catch (\Throwable $awbEx) {
            Log::warning("Auto AWB generation failed for {$order->order_number}: " . $awbEx->getMessage());
        }

        return $responsePayload;
    }

    /**
     * Create a reverse pickup return order on Shiprocket.
     * Route: POST /orders/create/return
     */
    public function createReturnOrder(Order $order, OrderReturn $return): array
    {
        $customerShipping = $order->shipping_address ?? [];
        $fullName = trim($customerShipping['fullName'] ?? 'Customer');
        $nameParts = explode(' ', $fullName, 2);
        $firstName = $nameParts[0];
        $lastName = $nameParts[1] ?? '.';

        $phone = preg_replace('/\D/', '', $customerShipping['phone'] ?? '9999999999');
        if (strlen($phone) > 10 && str_starts_with($phone, '91')) {
            $phone = substr($phone, 2);
        }

        $items = collect($return->items)->map(function ($item) {
            return [
                'name' => $item['productName'] ?? 'Jewellery Item',
                'sku' => $item['sku'] ?? ('SKU-' . ($item['productId'] ?? 'RET')),
                'units' => (int)($item['quantity'] ?? 1),
                'selling_price' => (float)($item['price'] ?? 0),
                'discount' => 0,
                'tax' => 0,
                'hsn' => 7117,
            ];
        })->values()->toArray();

        $payload = [
            'order_id' => $return->return_number,
            'order_date' => now()->format('Y-m-d H:i'),
            'channel_id' => '',
            'pickup_customer_name' => $firstName,
            'pickup_last_name' => $lastName,
            'pickup_address' => $customerShipping['addressLine1'] ?? 'Customer Address',
            'pickup_address_2' => $customerShipping['addressLine2'] ?? '',
            'pickup_city' => $customerShipping['city'] ?? 'Pune',
            'pickup_state' => $customerShipping['state'] ?? 'Maharashtra',
            'pickup_pincode' => $customerShipping['pincode'] ?? '411014',
            'pickup_email' => $customerShipping['email'] ?? 'customer@sonaraa.com',
            'pickup_phone' => $phone,
            'shipping_customer_name' => 'Sonaraa Jewell',
            'shipping_address' => 'Nyati Enthral, Kharadi South Main Road',
            'shipping_address_2' => 'Nyati plaza',
            'shipping_city' => 'Pune',
            'shipping_state' => 'Maharashtra',
            'shipping_pincode' => $this->pickupPincode ?: '411014',
            'shipping_phone' => '9307657897',
            'shipping_email' => 'sonaraa.jewell@gmail.com',
            'order_items' => $items,
            'sub_total' => (float)$return->refund_amount,
            'length' => 10,
            'breadth' => 10,
            'height' => 5,
            'weight' => 0.20,
        ];

        $response = $this->requestWithAuth('POST', '/orders/create/return', $payload);
        $res = $response->json();

        $returnOrderId = $res['order_id'] ?? null;
        $returnShipmentId = $res['shipment_id'] ?? null;

        if (!$response->successful() || empty($returnOrderId) || empty($returnShipmentId)) {
            $msg = $res['message'] ?? 'Shiprocket reverse pickup creation failed.';
            Log::error('Shiprocket Create Return Order Failed', ['return' => $return->return_number, 'response' => $res]);
            throw new \RuntimeException($msg);
        }

        $return->update([
            'shiprocket_return_order_id' => (string)$returnOrderId,
            'shiprocket_return_shipment_id' => (string)$returnShipmentId,
            'status' => 'pickup_scheduled',
            'pickup_scheduled_date' => now(),
        ]);

        return [
            'success' => true,
            'returnOrderId' => $returnOrderId,
            'returnShipmentId' => $returnShipmentId,
            'status' => 'pickup_scheduled',
        ];
    }

    /**
     * Assign courier partner and generate reverse AWB for a return shipment.
     */
    public function generateReturnAwb(OrderReturn $return, ?int $courierId = null): array
    {
        $shipmentId = $return->shiprocket_return_shipment_id;
        if (!$shipmentId) {
            throw new \RuntimeException('Return order must be created on Shiprocket before generating a reverse AWB.');
        }

        $payload = [
            'shipment_id' => $shipmentId,
            'is_return' => 1,
        ];
        if ($courierId) {
            $payload['courier_id'] = $courierId;
        }

        $response = $this->requestWithAuth('POST', '/courier/assign/awb', $payload);

        if (!$response->successful()) {
            $msg = $response->json('message') ?? 'Failed to assign reverse courier & generate AWB.';
            Log::error('Shiprocket Reverse AWB Assignment Failed', ['return' => $return->return_number, 'response' => $response->json()]);
            throw new \RuntimeException($msg);
        }

        $res = $response->json();
        $data = $res['response']['data'] ?? $res;
        $awbCode = $data['awb_code'] ?? null;
        $courierName = $data['courier_name'] ?? null;

        if ($awbCode) {
            $return->update([
                'reverse_awb_code' => $awbCode,
                'reverse_courier_name' => $courierName,
                'status' => 'in_transit',
            ]);
        }

        return [
            'success' => true,
            'awbCode' => $awbCode,
            'courierName' => $courierName,
        ];
    }

    /**
     * Assign courier partner and generate AWB.
     */
    public function generateAwb(Order $order, ?int $courierId = null, ?int $shipmentIdOverride = null): array
    {
        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $shipmentIdOverride ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (!$shipmentId) {
            throw new \RuntimeException('Order must be created on Shiprocket before generating an AWB.');
        }

        $payload = [
            'shipment_id' => $shipmentId,
        ];
        if ($courierId) {
            $payload['courier_id'] = $courierId;
        }

        $response = $this->requestWithAuth('POST', '/courier/assign/awb', $payload);

        if (!$response->successful()) {
            $msg = $response->json('message') ?? 'Failed to assign courier & generate AWB.';
            Log::error('Shiprocket AWB Assignment Failed', ['order' => $order->order_number, 'response' => $response->json()]);
            throw new \RuntimeException($msg);
        }

        $res = $response->json();
        $data = $res['response']['data'] ?? $res;
        $awbCode = $data['awb_code'] ?? null;
        $courierName = $data['courier_name'] ?? null;
        $courierCompanyId = $data['courier_company_id'] ?? null;

        if (!$awbCode) {
            $errorMsg = $data['awb_assign_error'] ?? ($res['message'] ?? null);
            if (!$errorMsg && isset($data['courier_id'])) {
                $errorMsg = $res['message'] ?? 'Shiprocket did not return an AWB code.';
            }

            // Invalidate token cache if wallet/account issue occurred so next call is 100% fresh
            if (str_contains(strtolower($errorMsg ?: ''), 'recharge') || str_contains(strtolower($errorMsg ?: ''), 'wallet')) {
                $this->purgeToken();
            }

            throw new \RuntimeException($errorMsg ?: ('Shiprocket did not return an AWB code. ' . json_encode($res)));
        }

        $details['shipmentId'] = $shipmentId;
        $details['awbCode'] = $awbCode;
        $details['courierName'] = $courierName;
        $details['courierCompanyId'] = $courierCompanyId;
        $details['awbAssignedAt'] = now()->toISOString();
        $details['status'] = 'awb_generated';
        $details['shipping_status'] = 'awb_generated';

        // Set tracking number; order_status stays processing until genuine pickup dispatch
        $this->updateOrderShipping($order, [
            'tracking_number' => $awbCode,
            'shipping_details' => $details,
        ]);

        return [
            'success' => true,
            'awbCode' => $awbCode,
            'courierName' => $courierName,
            'courierCompanyId' => $courierCompanyId,
        ];
    }

    /**
     * Request carrier pickup from warehouse.
     */
    public function requestPickup(Order $order, ?int $shipmentIdOverride = null): array
    {
        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $shipmentIdOverride ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (!$shipmentId) {
            throw new \RuntimeException('Shipment ID missing. Cannot request pickup.');
        }

        $response = $this->requestWithAuth('POST', '/courier/generate/pickup', [
            'shipment_id' => [$shipmentId],
        ]);

        if (!$response->successful()) {
            $msg = $response->json('message') ?? 'Failed to request carrier pickup.';
            if (str_contains(strtolower($msg), 'unauthorized') || str_contains(strtolower($msg), 'permission')) {
                $msg = "Shiprocket rejected the pickup request: '{$msg}'. This occurs when: 1) AWB has not been assigned to this shipment yet (call POST /orders/{$order->public_id}/shipment/awb first), or 2) This shipment was created under a different Shiprocket account (re-push with {\"force\": true}).";
            }
            throw new \RuntimeException($msg);
        }

        $res = $response->json();
        $details['shipmentId'] = $shipmentId;
        $details['pickupScheduledDate'] = $res['response']['pickup_scheduled_date'] ?? now()->addDay()->toDateString();
        $details['pickupToken'] = $res['response']['pickup_token_number'] ?? null;
        $details['pickupRequestedAt'] = now()->toISOString();
        $details['status'] = 'pickup_scheduled';
        $details['shipping_status'] = 'pickup_scheduled';

        $this->updateOrderShipping($order, ['shipping_details' => $details]);

        return [
            'success' => true,
            'pickupScheduledDate' => $details['pickupScheduledDate'],
            'pickupToken' => $details['pickupToken'],
        ];
    }

    /**
     * Generate printable PDF shipping label.
     */
    public function generateLabel(Order $order, ?int $shipmentIdOverride = null): array
    {
        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $shipmentIdOverride ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (!$shipmentId) {
            throw new \RuntimeException('Shipment ID missing. Cannot generate label.');
        }

        $response = $this->requestWithAuth('POST', '/courier/generate/label', [
            'shipment_id' => [$shipmentId],
        ]);

        if (!$response->successful()) {
            $msg = $response->json('message') ?? 'Failed to generate shipping label.';
            throw new \RuntimeException($msg);
        }

        $res = $response->json();
        $labelUrl = $res['label_url'] ?? ($res['response']['label_url'] ?? null);

        // If label is in process or not ready, retry once after a short pause
        if (empty($labelUrl)) {
            usleep(800000); // 0.8s
            $retryRes = $this->requestWithAuth('POST', '/courier/generate/label', [
                'shipment_id' => [$shipmentId],
            ]);
            $retryBody = $retryRes->json();
            $labelUrl = $retryBody['label_url'] ?? ($retryBody['response']['label_url'] ?? null);
        }

        if (empty($labelUrl)) {
            $msg = $res['response'] ?? ($res['message'] ?? null);
            if (empty($order->tracking_number) && empty($details['awbCode'])) {
                $msg = 'Cannot generate shipping label: AWB has not been assigned to this order yet. Please call POST /orders/' . $order->public_id . '/shipment/awb first.';
            }
            if (is_array($msg)) {
                $msg = json_encode($msg);
            }
            throw new \RuntimeException($msg ?: 'Shipping label could not be generated by Shiprocket. Ensure AWB is generated and retry in a few moments.');
        }

        $details['shipmentId'] = $shipmentId;
        $details['labelUrl'] = $labelUrl;

        $this->updateOrderShipping($order, ['shipping_details' => $details]);

        return [
            'success' => true,
            'labelUrl' => $labelUrl,
        ];
    }

    /**
     * Generate printable PDF tax invoice / packing slip.
     */
    public function generateInvoice(Order $order): array
    {
        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shiprocketOrderId = $details['shiprocketOrderId'] ?? null;
        if (!$shiprocketOrderId) {
            throw new \RuntimeException('Order must be created on Shiprocket before generating an invoice.');
        }

        $response = $this->requestWithAuth('POST', '/orders/print/invoice', [
            'ids' => [$shiprocketOrderId],
        ]);

        if (!$response->successful()) {
            $msg = $response->json('message') ?? 'Failed to generate invoice.';
            throw new \RuntimeException($msg);
        }

        $res = $response->json();
        $invoiceUrl = $res['invoice_url'] ?? null;

        if (empty($invoiceUrl)) {
            $msg = $res['message'] ?? 'Invoice is being prepared, please retry in a few moments.';
            throw new \RuntimeException($msg);
        }

        $details['invoiceUrl'] = $invoiceUrl;
        $this->updateOrderShipping($order, ['shipping_details' => $details]);

        return [
            'success' => true,
            'invoiceUrl' => $invoiceUrl,
        ];
    }

    /**
     * Generate printable PDF shipping manifest.
     */
    public function generateManifest(Order $order, ?int $shipmentIdOverride = null): array
    {
        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $shipmentId = $shipmentIdOverride ?: ($details['shipmentId'] ?? $details['shipment_id'] ?? null);
        if (!$shipmentId) {
            throw new \RuntimeException('Shipment ID missing. Cannot generate manifest.');
        }

        $response = $this->requestWithAuth('POST', '/manifests/generate', [
            'shipment_id' => [$shipmentId],
        ]);

        if (!$response->successful()) {
            $msg = $response->json('message') ?? 'Failed to generate shipping manifest.';
            throw new \RuntimeException($msg);
        }

        $manifestUrl = $response->json('manifest_url');
        $details['shipmentId'] = $shipmentId;
        $details['manifestUrl'] = $manifestUrl;

        $this->updateOrderShipping($order, ['shipping_details' => $details]);

        return [
            'success' => true,
            'manifestUrl' => $manifestUrl,
        ];
    }

    /**
     * Track an active shipment by AWB.
     */
    public function track(string $awbCode): array
    {
        $response = $this->requestWithAuth('GET', "/courier/track/awb/{$awbCode}");

        if (!$response->successful()) {
            return [
                'awbCode' => $awbCode,
                'currentStatus' => 'UNKNOWN',
                'serviceable' => false,
                'message' => 'Tracking information unavailable.',
                'scans' => [],
            ];
        }

        $body = $response->json();
        $trackData = $body['tracking_data'] ?? [];
        $trackStatus = $trackData['track_status'] ?? 0;
        $shipmentTrack = $trackData['shipment_track'][0] ?? [];
        $activities = $trackData['shipment_track_activities'] ?? [];

        $scans = collect($activities)->map(function ($act) {
            return [
                'activity' => $act['activity'] ?? 'Status update',
                'location' => $act['location'] ?? '',
                'date' => $act['date'] ?? '',
            ];
        })->values()->toArray();

        return [
            'awbCode' => $awbCode,
            'currentStatus' => $shipmentTrack['current_status'] ?? 'IN_TRANSIT',
            'courierName' => $shipmentTrack['courier_name'] ?? 'Shiprocket Courier',
            'origin' => $shipmentTrack['origin'] ?? '',
            'destination' => $shipmentTrack['destination'] ?? '',
            'expectedDeliveryDate' => $shipmentTrack['edd'] ?? null,
            'scans' => $scans,
        ];
    }

    /**
     * Fetch live tracking from Shiprocket and sync order_status, payment_status, and shipping_details.
     */
    public function syncOrderTracking(Order $order): array
    {
        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $awbCode = $order->tracking_number ?: ($details['awbCode'] ?? $details['awb_code'] ?? null);
        if (!$awbCode || preg_match('/\s/', trim((string)$awbCode))) {
            return [
                'synced' => false,
                'reason' => 'No valid AWB tracking number assigned to this order.',
                'orderNumber' => $order->order_number,
                'orderStatus' => $order->order_status,
                'shippingStatus' => $details['shipping_status'] ?? $details['status'] ?? 'pending',
            ];
        }

        $live = $this->track((string)$awbCode);
        $rawStatus = strtoupper(trim((string)($live['currentStatus'] ?? '')));

        if ($rawStatus === '' || $rawStatus === 'UNKNOWN') {
            return [
                'synced' => false,
                'reason' => $live['message'] ?? 'Tracking status unavailable from Shiprocket.',
                'orderNumber' => $order->order_number,
                'orderStatus' => $order->order_status,
                'shippingStatus' => $details['shipping_status'] ?? $details['status'] ?? 'pending',
                'tracking' => $live,
            ];
        }

        $previousOrderStatus = $order->order_status;
        $applied = $this->applyTrackingStatusToOrder($order, $rawStatus, [
            'awbCode' => (string)$awbCode,
            'courierName' => $live['courierName'] ?? ($details['courierName'] ?? null),
            'expectedDeliveryDate' => $live['expectedDeliveryDate'] ?? ($details['expectedDeliveryDate'] ?? null),
            'scans' => !empty($live['scans']) ? $live['scans'] : ($details['scans'] ?? null),
            'lastTrackingSyncAt' => now()->toISOString(),
        ]);

        return array_merge($live, [
            'synced' => true,
            'orderNumber' => $order->order_number,
            'previousOrderStatus' => $previousOrderStatus,
            'orderStatus' => $applied['orderStatus'],
            'paymentStatus' => $applied['paymentStatus'],
            'shippingStatus' => $applied['shippingStatus'],
        ]);
    }

    /**
     * Sync tracking status across active orders that have an AWB assigned.
     */
    public function syncActiveShipments(int $limit = 50): array
    {
        $orders = Order::whereNotNull('tracking_number')
            ->where('tracking_number', '!=', '')
            ->whereNotIn('order_status', ['delivered', 'returned', 'return_requested', 'return_approved', 'cancelled'])
            ->orderBy('updated_at', 'asc')
            ->limit(max(1, min($limit, 200)))
            ->get();

        $checked = 0;
        $updated = 0;
        $errors = 0;
        $results = [];

        foreach ($orders as $order) {
            $checked++;
            try {
                $res = $this->syncOrderTracking($order);
                if (!empty($res['synced'])) {
                    if (($res['previousOrderStatus'] ?? null) !== ($res['orderStatus'] ?? null)) {
                        $updated++;
                    }
                    $results[] = [
                        'orderNumber' => $order->order_number,
                        'awbCode' => $res['awbCode'] ?? $order->tracking_number,
                        'previousOrderStatus' => $res['previousOrderStatus'] ?? null,
                        'orderStatus' => $res['orderStatus'],
                        'shippingStatus' => $res['shippingStatus'],
                    ];
                }
            } catch (\Throwable $e) {
                $errors++;
                Log::warning("Tracking sync failed for {$order->order_number}: " . $e->getMessage());
            }
        }

        return [
            'checked' => $checked,
            'updated' => $updated,
            'errors' => $errors,
            'results' => $results,
        ];
    }

    /**
     * Cancel an existing shipment on Shiprocket.
     */
    public function cancelShipment(Order $order): array
    {
        $shiprocketOrderId = $order->shipping_details['shiprocketOrderId'] ?? null;
        if (!$shiprocketOrderId) {
            throw new \RuntimeException('Shiprocket Order ID not found for this order.');
        }

        $response = $this->requestWithAuth('POST', '/orders/cancel', [
            'ids' => [$shiprocketOrderId],
        ]);

        if (!$response->successful()) {
            throw new \RuntimeException($response->json('message') ?? 'Failed to cancel shipment on Shiprocket.');
        }

        $details = $order->shipping_details ?: [];
        $details['status'] = 'cancelled';
        $details['shipping_status'] = 'cancelled';
        $details['cancelledAt'] = now()->toISOString();

        $this->updateOrderShipping($order, [
            'order_status' => 'cancelled',
            'shipping_details' => $details,
        ]);

        return [
            'success' => true,
            'message' => 'Shiprocket order successfully cancelled.',
        ];
    }

    /**
     * Handle incoming tracking webhook events from Shiprocket.
     */
    public function handleWebhook(array $payload): array
    {
        $channelOrderId = !empty($payload['channel_order_id']) ? trim((string)$payload['channel_order_id']) : null;
        $orderId = !empty($payload['order_id']) ? trim((string)$payload['order_id']) : null;
        $awbCode = isset($payload['awb']) && $payload['awb'] !== '' ? trim((string)$payload['awb']) : null;
        $shipmentId = !empty($payload['shipment_id']) ? trim((string)$payload['shipment_id']) : null;

        $rawStatus = strtoupper(trim(
            $payload['current_status'] ?? $payload['shipment_status'] ?? ''
        ));
        $statusId = $payload['current_status_id'] ?? $payload['shipment_status_id'] ?? null;
        $timestamp = $payload['current_timestamp'] ?? null;

        // Unique event ID for idempotency deduplication
        $eventId = (string)($payload['event_id'] ?? (
            'sr_' . ($awbCode ?: $orderId ?: $channelOrderId ?: 'evt') . '_' .
            ($statusId ?? $rawStatus) .
            ($timestamp ? ('_' . strtotime($timestamp)) : '')
        ));

        Log::info('Shiprocket Webhook Received', [
            'eventId' => $eventId,
            'status' => $rawStatus,
            'awb' => $awbCode,
        ]);

        if (WebhookEvent::hasBeenProcessed('shiprocket', $eventId)) {
            Log::info('Duplicate Shiprocket webhook ignored', ['eventId' => $eventId]);
            return [
                'handled' => true,
                'duplicate' => true,
                'message' => 'Duplicate webhook event already processed.',
            ];
        }

        $redactedPayload = AuditLogger::redact($payload);
        foreach (['customer_name', 'customer_email', 'customer_phone', 'email', 'phone', 'address', 'billing_address', 'shipping_address'] as $piiKey) {
            if (array_key_exists($piiKey, $redactedPayload)) {
                $redactedPayload[$piiKey] = '[REDACTED]';
            }
        }

        // Locate order using any available identifier
        $order = null;

        // 1. Try channel_order_id (Merchant's order number or public_id)
        if ($channelOrderId && !str_starts_with($channelOrderId, 'enter ')) {
            $order = Order::where('order_number', $channelOrderId)
                ->orWhere('public_id', $channelOrderId)
                ->first();
        }

        // 2. Try order_id as order_number or public_id
        if (!$order && $orderId) {
            $order = Order::where('order_number', $orderId)
                ->orWhere('public_id', $orderId)
                ->first();
        }

        // 3. Try AWB code in tracking_number or shipping_details->awbCode
        if (!$order && $awbCode) {
            $order = Order::where('tracking_number', $awbCode)
                ->orWhere('shipping_details->awbCode', $awbCode)
                ->first();
        }

        // 4. Try Shiprocket internal order ID in shipping_details->shiprocketOrderId
        if (!$order && $orderId) {
            $order = Order::where('shipping_details->shiprocketOrderId', (int)$orderId)
                ->orWhere('shipping_details->shiprocketOrderId', (string)$orderId)
                ->first();
        }

        // 5. Try shipmentId in shipping_details->shipmentId
        if (!$order && $shipmentId) {
            $order = Order::where('shipping_details->shipmentId', (int)$shipmentId)
                ->orWhere('shipping_details->shipmentId', (string)$shipmentId)
                ->first();
        }

        if (!$order) {
            WebhookEvent::record('shiprocket', $eventId, $rawStatus, $redactedPayload, 'order_not_found');
            return [
                'handled' => false,
                'message' => 'Order not found for given webhook.',
            ];
        }

        $applied = $this->applyTrackingStatusToOrder($order, $rawStatus, [
            'awbCode' => $awbCode ?: ($order->shipping_details['awbCode'] ?? null),
            'courierName' => (!empty($payload['courier_name']) && !str_starts_with($payload['courier_name'], 'enter ')) ? $payload['courier_name'] : null,
            'expectedDeliveryDate' => !empty($payload['etd']) ? $payload['etd'] : null,
            'scans' => (!empty($payload['scans']) && is_array($payload['scans'])) ? $payload['scans'] : null,
            'currentTimestamp' => !empty($payload['current_timestamp']) ? $payload['current_timestamp'] : null,
            'lastWebhookUpdate' => now()->toISOString(),
        ]);

        WebhookEvent::record('shiprocket', $eventId, $rawStatus, $redactedPayload, 'processed');

        return [
            'handled' => true,
            'duplicate' => false,
            'orderNumber' => $order->order_number,
            'orderStatus' => $applied['orderStatus'],
            'shippingStatus' => $applied['shippingStatus'],
        ];
    }

    /**
     * Map a Shiprocket tracking/webhook status string to order_status, payment_status, and shipping_details.
     */
    private function applyTrackingStatusToOrder(Order $order, string $rawStatus, array $extraDetails = []): array
    {
        $details = is_array($order->shipping_details)
            ? $order->shipping_details
            : (json_decode((string)$order->shipping_details, true) ?: []);

        $details['currentShippingStatus'] = $rawStatus;

        foreach ($extraDetails as $key => $value) {
            if ($value !== null) {
                $details[$key] = $value;
            }
        }

        if (!empty($extraDetails['awbCode']) && empty($order->tracking_number)) {
            $order->tracking_number = $extraDetails['awbCode'];
        }

        $newOrderStatus = $order->order_status;
        $newPaymentStatus = $order->payment_status;
        $shippingStatus = preg_replace('/[\s\-]+/', '_', strtolower(trim($rawStatus)));

        $isTerminalOrder = in_array($order->order_status, ['delivered', 'returned', 'return_requested', 'return_approved', 'cancelled'], true);

        switch ($shippingStatus) {
            case 'picked_up':
            case 'in_transit':
            case 'out_for_delivery':
            case 'shipped':
            case 'dispatched':
            case 'reached_at_destination_hub':
            case 'reached_destination_hub':
                if (!$isTerminalOrder) {
                    $newOrderStatus = 'shipped';
                }
                break;
            case 'delivered':
                if (!in_array($order->order_status, ['returned', 'return_requested', 'return_approved', 'cancelled'], true)) {
                    $newOrderStatus = 'delivered';
                    $details['deliveredAt'] = $details['deliveredAt'] ?? now()->toISOString();
                    if ($order->payment_method === 'cod') {
                        $newPaymentStatus = 'paid';
                    }
                }
                break;
            case 'canceled':
            case 'cancelled':
                if (!in_array($order->order_status, ['delivered', 'returned', 'return_requested', 'return_approved'], true)) {
                    $newOrderStatus = 'cancelled';
                }
                break;
            case 'rto_initiated':
            case 'rto_in_transit':
            case 'rto_delivered':
            case 'rto_acknowledged':
            case 'rto':
                $shippingStatus = 'rto';
                break;
            default:
                break;
        }

        $details['status'] = $shippingStatus;
        $details['shipping_status'] = $shippingStatus;

        $this->updateOrderShipping($order, [
            'tracking_number' => $order->tracking_number,
            'order_status' => $newOrderStatus,
            'payment_status' => $newPaymentStatus,
            'shipping_details' => $details,
        ]);

        return [
            'orderStatus' => $newOrderStatus,
            'paymentStatus' => $newPaymentStatus,
            'shippingStatus' => $shippingStatus,
        ];
    }
}
