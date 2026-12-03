<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StoreSetting;
use App\Services\Inventory\InventoryService;
use App\Services\Order\OrderCancellationService;
use App\Services\Payment\PaymentVerificationService;
use App\Services\Payment\RazorpayService;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use App\Support\OrderAccessHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function store(Request $request, InventoryService $inventoryService)
    {
        $validated = $request->validate([
            'items' => 'required|array|min:1|max:50',
            'items.*.productId' => 'required|string|max:80',
            'items.*.variantId' => 'nullable|string|max:80',
            'items.*.quantity' => 'required|integer|min:1|max:100',
            'couponCode' => 'nullable|string|max:50',
            'shippingAddress' => 'required|array',
            'shippingAddress.fullName' => 'required|string|max:150',
            'shippingAddress.phone' => 'required|string|max:30',
            'shippingAddress.email' => 'required|email|max:150',
            'shippingAddress.addressLine1' => 'required|string|max:255',
            'shippingAddress.addressLine2' => 'nullable|string|max:255',
            'shippingAddress.pincode' => 'required|string|regex:/^[1-9][0-9]{5}$/',
            'shippingAddress.city' => 'required|string|max:100',
            'shippingAddress.state' => 'required|string|max:100',
            'paymentMethod' => ['required', Rule::in(['razorpay', 'cod', 'upi'])],
            'upiApp' => 'nullable|string|max:50',
            'giftBox' => 'nullable|boolean',
        ]);

        $user = OrderAccessHelper::resolveUser($request);
        $idempotencyKey = $request->header('Idempotency-Key');
        $idempotencyHash = $idempotencyKey
            ? hash('sha256', json_encode([
                'user_id' => $user?->id,
                'email' => OrderAccessHelper::normalizeEmail($validated['shippingAddress']['email']),
                'items' => $validated['items'],
                'couponCode' => $validated['couponCode'] ?? null,
                'paymentMethod' => $validated['paymentMethod'],
                'giftBox' => (bool) ($validated['giftBox'] ?? false),
            ]))
            : null;

        if ($idempotencyKey) {
            $existingQuery = Order::where('idempotency_key', $idempotencyKey);
            if ($user) {
                $existingQuery->where('user_id', $user->id);
            } else {
                $existingQuery->whereNull('user_id')
                    ->where('idempotency_hash', $idempotencyHash);
            }

            $existing = $existingQuery->with('items')->first();
            if ($existing) {
                if ($existing->idempotency_hash && !hash_equals($existing->idempotency_hash, $idempotencyHash)) {
                    return ApiResponse::error(
                        'IDEMPOTENCY_KEY_CONFLICT',
                        'This idempotency key has already been used with different checkout details.',
                        409
                    );
                }

                return ApiResponse::success($this->transformOrder($existing), 200);
            }
        }

        return DB::transaction(function () use ($validated, $user, $idempotencyKey, $idempotencyHash, $inventoryService) {
            $subtotal = 0;
            $orderItemsData = [];

            foreach ($validated['items'] as $itemInput) {
                $productRef = $itemInput['productId'];
                $product = Product::where('status', 'active')
                    ->where(function ($q) use ($productRef) {
                        $q->where('public_id', $productRef);
                        if (ctype_digit($productRef)) {
                            $q->orWhere('id', (int) $productRef);
                        }
                    })
                    ->first();

                if (!$product) {
                    throw ValidationException::withMessages(['items' => "Product {$productRef} is unavailable."]);
                }

                $variant = null;
                $price = (float) ($product->sale_price ?? $product->selling_price);
                $productImage = $product->images()->first()?->url ?? $product->hover_image;

                if (!empty($itemInput['variantId'])) {
                    $variantRef = $itemInput['variantId'];
                    $variant = ProductVariant::where('product_id', $product->id)
                        ->where(function ($q) use ($variantRef) {
                            $q->where('public_id', $variantRef);
                            if (ctype_digit($variantRef)) {
                                $q->orWhere('id', (int) $variantRef);
                            }
                        })
                        ->first();

                    if (!$variant) {
                        throw ValidationException::withMessages(['items' => "Variant {$variantRef} is invalid."]);
                    }

                    $price = (float) $variant->price;
                    if (!empty($variant->images) && is_array($variant->images)) {
                        $productImage = $variant->images[0] ?? $productImage;
                    }
                }

                $qty = (int) $itemInput['quantity'];
                $itemTotal = round($price * $qty, 2);
                $subtotal += $itemTotal;

                $orderItemsData[] = [
                    'product' => $product,
                    'variant' => $variant,
                    'product_name' => $product->name . ($variant && $variant->name !== 'Default' ? " ({$variant->name})" : ''),
                    'product_image' => MediaHelper::publicUrl($productImage),
                    'price' => $price,
                    'quantity' => $qty,
                    'total' => $itemTotal,
                ];
            }

            // Atomic coupon validation and redemption under row lock
            $discountTotal = 0;
            $couponApplied = null;
            if (!empty($validated['couponCode'])) {
                $coupon = Coupon::where('code', strtoupper(trim($validated['couponCode'])))
                    ->lockForUpdate()
                    ->first();

                if ($coupon) {
                    $check = $coupon->isValid($subtotal);
                    if ($check['valid']) {
                        $discountTotal = $coupon->calculateDiscount($subtotal);
                        $couponApplied = $coupon->code;
                        $coupon->increment('used_count');
                    }
                }
            }

            $settings = StoreSetting::getPublicSettings();
            $freeThreshold = (float) ($settings['freeShippingThreshold'] ?? 499);
            $eligibleSubtotal = max(0, $subtotal - $discountTotal);
            $shippingFee = ($eligibleSubtotal >= $freeThreshold) ? 0 : 49;

            $giftBoxFee = 0;
            if (!empty($validated['giftBox'])) {
                $giftBoxFee = (float) ($settings['giftBoxPrice'] ?? 99);
            }

            $grandTotal = round(max(0, $subtotal - $discountTotal + $shippingFee + $giftBoxFee), 2);

            $paymentMethod = $validated['paymentMethod'];
            $isCod = ($paymentMethod === 'cod');
            $paymentStatus = 'pending';
            $orderStatus = $isCod ? 'confirmed' : 'placed';

            $order = Order::create([
                'order_number' => Order::generateOrderNumber(),
                'user_id' => $user?->id,
                'subtotal' => $subtotal,
                'discount_total' => $discountTotal,
                'shipping_fee' => $shippingFee,
                'gift_box_fee' => $giftBoxFee,
                'grand_total' => $grandTotal,
                'coupon_applied' => $couponApplied,
                'shipping_address' => $validated['shippingAddress'],
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentStatus,
                'order_status' => $orderStatus,
                'tracking_number' => null,
                'payment_details' => null,
                'idempotency_key' => $idempotencyKey,
                'idempotency_hash' => $idempotencyHash,
            ]);

            foreach ($orderItemsData as $item) {
                $order->items()->create([
                    'product_id' => $item['product']->id,
                    'product_variant_id' => $item['variant']?->id,
                    'product_name' => $item['product_name'],
                    'product_image' => $item['product_image'],
                    'price' => $item['price'],
                    'quantity' => $item['quantity'],
                    'total' => $item['total'],
                ]);
            }

            // Lock and reserve inventory atomically inside the checkout transaction
            $inventoryService->reserveForOrder($order, $orderItemsData, $user);

            if (!$isCod) {
                $razorpay = app(RazorpayService::class);
                $paymentDetails = $razorpay->createOrder($order);
                $order->update(['payment_details' => $paymentDetails]);

                PaymentAttempt::create([
                    'order_id' => $order->id,
                    'provider' => 'razorpay',
                    'gateway_order_id' => $paymentDetails['razorpayOrderId'] ?? null,
                    'idempotency_key' => $idempotencyKey,
                    'amount_paise' => (int) round($grandTotal * 100),
                    'currency' => $paymentDetails['currency'] ?? config('services.razorpay.currency', 'INR'),
                    'status' => 'pending',
                ]);
            }

            AuditLogger::log('order.created', 'success', $user, 'order', $order->public_id, [
                'order_number' => $order->order_number,
                'payment_method' => $paymentMethod,
                'grand_total' => $grandTotal,
            ]);

            if ($isCod && config('services.shiprocket.auto_create_shipment', false)) {
                try {
                    app(\App\Services\Shipping\ShiprocketService::class)->createShipment($order->fresh(['items']));
                } catch (\Throwable $ex) {
                    Log::warning("Auto COD shipment creation failed for {$order->order_number}: " . $ex->getMessage());
                }
            }

            return ApiResponse::success($this->transformOrder($order->fresh(['items'])), 201);
        });
    }

    public function confirmPayment(Request $request, string $orderId, PaymentVerificationService $verifier)
    {
        $validated = $request->validate([
            'razorpayPaymentId' => 'required|string|max:100',
            'razorpayOrderId' => 'required|string|max:100',
            'razorpaySignature' => 'required|string|max:256',
        ]);

        $order = OrderAccessHelper::findPublicOrder($orderId);
        $user = OrderAccessHelper::resolveUser($request);

        if ($user && !OrderAccessHelper::canAccessOrder($user, $order)) {
            AuditLogger::log('payment.confirm_forbidden', 'forbidden', $user, 'order', $order->public_id, [], $request);
            return ApiResponse::error('FORBIDDEN', 'You do not have permission to confirm payment for this order.', 403);
        }

        try {
            $confirmed = $verifier->confirmPayment(
                $order,
                $validated['razorpayOrderId'],
                $validated['razorpayPaymentId'],
                $validated['razorpaySignature'],
                $user
            );

            return ApiResponse::success([
                'id' => $confirmed->public_id,
                'orderNumber' => $confirmed->order_number,
                'paymentStatus' => $confirmed->payment_status,
                'orderStatus' => $confirmed->order_status,
                'trackingNumber' => $confirmed->tracking_number,
            ]);
        } catch (\DomainException $e) {
            [$code, $message] = $this->splitDomainError($e, 'PAYMENT_VERIFICATION_FAILED');
            return ApiResponse::error($code, $message, 422);
        }
    }

    /**
     * Handle browser redirect callback after customer pays on Razorpay's website.
     * Route: GET/POST /api/v1/orders/razorpay/callback
     */
    public function handleRazorpayCallback(Request $request, PaymentVerificationService $verifier)
    {
        $paymentId = $request->input('razorpay_payment_id');
        $signature = $request->input('razorpay_signature');
        $paymentLinkId = $request->input('razorpay_payment_link_id');
        $paymentLinkRefId = $request->input('razorpay_payment_link_reference_id');
        $paymentLinkStatus = $request->input('razorpay_payment_link_status');
        $razorpayOrderId = $request->input('razorpay_order_id');

        $order = null;

        if (!empty($paymentLinkRefId)) {
            $order = Order::where('order_number', $paymentLinkRefId)->first();
        }
        if (!$order && !empty($paymentLinkId)) {
            $order = Order::where('payment_details->paymentLinkId', $paymentLinkId)->first();
        }
        if (!$order && !empty($razorpayOrderId)) {
            $order = Order::where('payment_details->razorpayOrderId', $razorpayOrderId)->first();
        }
        if (!$order && $request->filled('orderId')) {
            $ref = (string) $request->input('orderId');
            $order = Order::where('public_id', $ref)
                ->orWhere('order_number', $ref)
                ->first();
        }

        if (!$order) {
            if ($request->wantsJson()) {
                return ApiResponse::error('ORDER_NOT_FOUND', 'Unable to locate order from payment callback.', 404);
            }
            return redirect('/checkout?status=failed&message=Order+not+found');
        }

        try {
            $confirmed = $verifier->confirmHostedCallback(
                $order,
                $paymentId,
                $signature,
                $paymentLinkId,
                $paymentLinkRefId,
                $paymentLinkStatus,
                $razorpayOrderId
            );
        } catch (\DomainException $e) {
            [$code, $message] = $this->splitDomainError($e, 'PAYMENT_SIGNATURE_INVALID');
            Log::warning("Razorpay callback verification failed for Order {$order->order_number}: {$code}");

            if ($request->wantsJson()) {
                return ApiResponse::error($code, $message, 422);
            }
            return redirect("/checkout?orderNumber={$order->order_number}&status=failed&message=Payment+verification+failed");
        }

        if ($request->wantsJson()) {
            return ApiResponse::success([
                'orderNumber' => $confirmed->order_number,
                'orderStatus' => $confirmed->order_status,
                'paymentStatus' => $confirmed->payment_status,
                'message' => 'Payment successfully verified and order confirmed.',
            ]);
        }

        return redirect("/order-confirmation?orderNumber={$confirmed->order_number}&status=success");
    }

    public function show(Request $request, string $orderId)
    {
        $order = OrderAccessHelper::findPublicOrder($orderId, ['items']);
        $user = OrderAccessHelper::resolveUser($request);

        if ($user) {
            if (OrderAccessHelper::canAccessOrder($user, $order)) {
                return ApiResponse::success($this->transformOrder($order, false));
            }

            AuditLogger::log('order.access_denied', 'forbidden', $user, 'order', $order->public_id, [], $request);
            return ApiResponse::error(
                'FORBIDDEN',
                'You do not have permission to view this order.',
                403
            );
        }

        $isVerifiedGuest = OrderAccessHelper::verifyGuestOrder(
            $order,
            $request->input('email'),
            $request->input('phone')
        );

        return ApiResponse::success($this->transformOrder($order, !$isVerifiedGuest));
    }

    public function accountOrders(Request $request)
    {
        $user = $request->user();
        $limit = min(max((int) $request->input('limit', 10), 1), 50);

        // Only auto-link past guest orders when the customer's email is verified
        if ($user->hasVerifiedEmail() && !empty($user->email)) {
            $normalizedEmail = OrderAccessHelper::normalizeEmail($user->email);
            Order::whereNull('user_id')
                ->where(function ($q) use ($user, $normalizedEmail) {
                    $q->where('shipping_address->email', $user->email);
                    if ($normalizedEmail !== $user->email) {
                        $q->orWhere('shipping_address->email', $normalizedEmail);
                    }
                })
                ->update(['user_id' => $user->id]);
        }

        $query = Order::with('items')->latest();

        $paginated = $query->where(function ($q) use ($user) {
            $q->where('user_id', $user->id);
            if ($user->hasVerifiedEmail() && !empty($user->email)) {
                $normalizedEmail = OrderAccessHelper::normalizeEmail($user->email);
                $q->orWhere('shipping_address->email', $user->email);
                if ($normalizedEmail !== $user->email) {
                    $q->orWhere('shipping_address->email', $normalizedEmail);
                }
            }
        })->paginate($limit);

        $data = $paginated->getCollection()->map(fn ($o) => $this->transformOrder($o))->values();

        return ApiResponse::success($data, 200, [
            'page' => $paginated->currentPage(),
            'limit' => $paginated->perPage(),
            'total' => $paginated->total(),
            'totalPages' => $paginated->lastPage(),
        ]);
    }

    private function transformOrder(Order $order, bool $maskPii = false): array
    {
        $items = $order->items->map(fn ($i) => [
            'productId' => $i->product?->public_id ?? (string) $i->product_id,
            'variantId' => $i->variant?->public_id,
            'productName' => $i->product_name,
            'productImage' => MediaHelper::publicUrl($i->product_image),
            'price' => (float) $i->price,
            'quantity' => (int) $i->quantity,
            'total' => (float) $i->total,
        ])->values();

        $shippingAddress = $order->shipping_address;
        if ($maskPii && is_array($shippingAddress)) {
            $shippingAddress = $this->maskPiiAddress($shippingAddress);
        }

        $res = [
            'id' => $order->public_id,
            'orderNumber' => $order->order_number,
            'createdAt' => $order->created_at->toISOString(),
            'items' => $items,
            'subtotal' => (float) $order->subtotal,
            'discountTotal' => (float) $order->discount_total,
            'shippingFee' => (float) $order->shipping_fee,
            'grandTotal' => (float) $order->grand_total,
            'couponApplied' => $order->coupon_applied,
            'shippingAddress' => $shippingAddress,
            'paymentMethod' => $order->payment_method,
            'paymentStatus' => $order->payment_status,
            'orderStatus' => $order->order_status,
            'trackingNumber' => $order->tracking_number,
        ];

        if ($order->payment_details) {
            $payment = $order->payment_details;
            unset($payment['raw'], $payment['razorpaySignature']);
            $res['payment'] = $payment;
        }

        if ($order->shipping_details) {
            $res['shippingDetails'] = $order->shipping_details;
        }

        if (isset($order->shipping_details['cancellation'])) {
            $res['cancellationDetails'] = $order->shipping_details['cancellation'];
        }

        return $res;
    }

    /**
     * Mask customer PII to prevent unauthorized data harvesting via public order endpoints.
     */
    protected function maskPiiAddress(array $addr): array
    {
        $name = trim($addr['fullName'] ?? $addr['full_name'] ?? '');
        $maskedName = $this->maskName($name);

        $phone = preg_replace('/[^0-9]/', '', (string) ($addr['phone'] ?? ''));
        $maskedPhone = strlen($phone) > 4 ? str_repeat('*', strlen($phone) - 4) . substr($phone, -4) : '****';

        $email = trim((string) ($addr['email'] ?? ''));
        $maskedEmail = $this->maskEmail($email);

        $line1 = trim((string) ($addr['addressLine1'] ?? $addr['address_line1'] ?? ''));
        $maskedLine1 = !empty($line1) ? substr($line1, 0, 3) . '*** (masked)' : '';

        return [
            'fullName' => $maskedName,
            'phone' => $maskedPhone,
            'email' => $maskedEmail,
            'addressLine1' => $maskedLine1,
            'addressLine2' => null,
            'city' => $addr['city'] ?? '',
            'state' => $addr['state'] ?? '',
            'pincode' => $addr['pincode'] ?? '',
            'isMasked' => true,
        ];
    }

    private function maskEmail(string $email): string
    {
        if (!str_contains($email, '@')) {
            return '***@***.***';
        }
        [$user, $domain] = explode('@', $email, 2);
        $len = strlen($user);
        $maskedUser = $len <= 2 ? ($user[0] ?? '*') . '*' : $user[0] . str_repeat('*', $len - 2) . $user[$len - 1];
        return $maskedUser . '@' . $domain;
    }

    private function maskName(string $name): string
    {
        $parts = explode(' ', $name);
        $maskedParts = array_map(function ($part) {
            $len = strlen($part);
            if ($len <= 2) {
                return $part[0] ?? '*';
            }
            return $part[0] . str_repeat('*', $len - 2) . $part[$len - 1];
        }, $parts);
        return implode(' ', $maskedParts);
    }

    /**
     * Cancel an order (customer or verified guest).
     */
    public function cancel(Request $request, string $orderId, OrderCancellationService $cancellationService)
    {
        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:30',
        ]);

        $order = OrderAccessHelper::findPublicOrder($orderId, ['items']);
        $user = OrderAccessHelper::resolveUser($request);

        if ($user) {
            if (!OrderAccessHelper::canAccessOrder($user, $order)) {
                AuditLogger::log('order.cancel_denied', 'forbidden', $user, 'order', $order->public_id, [], $request);
                return ApiResponse::error(
                    'UNAUTHORIZED',
                    'You are not authorized to cancel this order.',
                    403
                );
            }
        } else {
            if (!OrderAccessHelper::verifyGuestOrder(
                $order,
                $validated['email'] ?? null,
                $validated['phone'] ?? null
            )) {
                return ApiResponse::error(
                    'VERIFICATION_REQUIRED',
                    'To cancel a guest order, please provide the email or 10-digit phone number used during checkout.',
                    403
                );
            }
        }

        try {
            $cancelledOrder = $cancellationService->cancel(
                $order,
                'customer',
                $validated['reason'] ?? null,
                $user
            );

            return ApiResponse::success(
                $this->transformOrder($cancelledOrder),
                200,
                ['message' => 'Your order has been successfully cancelled.']
            );
        } catch (\DomainException $e) {
            return ApiResponse::error(
                'ORDER_CANCELLATION_FAILED',
                $e->getMessage(),
                422
            );
        }
    }

    /**
     * Cancel an account order for authenticated customer.
     */
    public function cancelAccountOrder(Request $request, string $orderId, OrderCancellationService $cancellationService)
    {
        return $this->cancel($request, $orderId, $cancellationService);
    }

    private function splitDomainError(\DomainException $e, string $defaultCode): array
    {
        $msg = $e->getMessage();
        if (str_contains($msg, ': ')) {
            [$code, $rest] = explode(': ', $msg, 2);
            if (preg_match('/^[A-Z0-9_]+$/', $code)) {
                return [$code, $rest];
            }
        }
        return [$defaultCode, $msg];
    }
}
