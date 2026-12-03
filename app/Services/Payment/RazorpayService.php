<?php

namespace App\Services\Payment;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class RazorpayService
{
    protected ?string $keyId;
    protected ?string $keySecret;
    protected ?string $webhookSecret;
    protected string $currency;
    protected string $baseUrl = 'https://api.razorpay.com/v1';

    public function __construct()
    {
        $this->keyId = config('services.razorpay.key_id') ?: env('RAZORPAY_KEY_ID', env('RAZORPAY_KEY'));
        $this->keySecret = config('services.razorpay.key_secret') ?: env('RAZORPAY_KEY_SECRET', env('RAZORPAY_SECRET'));
        $this->webhookSecret = config('services.razorpay.webhook_secret') ?: env('RAZORPAY_WEBHOOK_SECRET');
        $this->currency = config('services.razorpay.currency', 'INR');
    }

    /**
     * Check if Razorpay API credentials are configured.
     */
    public function isConfigured(): bool
    {
        return !empty($this->keyId) && !empty($this->keySecret);
    }

    public function getKeyId(): ?string
    {
        return $this->keyId;
    }

    /**
     * Create an order on Razorpay for prepaid checkout.
     *
     * @param Order $order
     * @return array
     */
    public function createOrder(Order $order): array
    {
        $amountPaise = (int)round($order->grand_total * 100);
        $appUrl = rtrim(config('app.url', 'https://sonaraa.in'), '/');
        $callbackUrl = "{$appUrl}/api/v1/orders/razorpay/callback";

        if (!$this->isConfigured()) {
            Log::info('Razorpay credentials not set; generating development mock order ID.');
            return [
                'provider' => 'razorpay',
                'razorpayOrderId' => 'order_mock_' . Str::random(14),
                'paymentLinkId' => 'plink_mock_' . Str::random(14),
                'paymentUrl' => "{$appUrl}/order-confirmation?orderNumber={$order->order_number}&mock=1",
                'callbackUrl' => $callbackUrl,
                'keyId' => $this->keyId ?: 'rzp_test_placeholder',
                'amountPaise' => $amountPaise,
                'currency' => $this->currency,
                'isMock' => true,
            ];
        }

        try {
            $response = Http::withBasicAuth($this->keyId, $this->keySecret)
                ->timeout(15)
                ->post("{$this->baseUrl}/orders", [
                    'amount' => $amountPaise,
                    'currency' => $this->currency,
                    'receipt' => $order->order_number,
                    'payment_capture' => 1,
                    'notes' => [
                        'orderPublicId' => $order->public_id,
                        'orderNumber' => $order->order_number,
                        'customerEmail' => $order->shipping_address['email'] ?? null,
                        'customerPhone' => $order->shipping_address['phone'] ?? null,
                    ],
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $razorpayOrderId = $data['id'];

                // Attempt generating a direct hosted payment link on Razorpay's website (rzp.io)
                $paymentLinkId = null;
                $paymentUrl = null;

                try {
                    $customerData = array_filter([
                        'name' => $order->shipping_address['fullName'] ?? 'Customer',
                        'contact' => preg_replace('/[^0-9]/', '', $order->shipping_address['phone'] ?? ''),
                        'email' => $order->shipping_address['email'] ?? null,
                    ]);

                    $linkRes = Http::withBasicAuth($this->keyId, $this->keySecret)
                        ->timeout(10)
                        ->post("{$this->baseUrl}/payment_links", [
                            'amount' => $amountPaise,
                            'currency' => $this->currency,
                            'accept_partial' => false,
                            'reference_id' => $order->order_number,
                            'description' => "Payment for Order #{$order->order_number}",
                            'customer' => $customerData,
                            'notify' => ['sms' => false, 'email' => false],
                            'callback_url' => $callbackUrl,
                            'callback_method' => 'get',
                            'notes' => [
                                'orderPublicId' => $order->public_id,
                                'orderNumber' => $order->order_number,
                                'razorpayOrderId' => $razorpayOrderId,
                            ],
                        ]);

                    if ($linkRes->successful()) {
                        $linkData = $linkRes->json();
                        $paymentLinkId = $linkData['id'] ?? null;
                        $paymentUrl = $linkData['short_url'] ?? null;
                    }
                } catch (\Throwable $linkEx) {
                    Log::warning("Could not generate Razorpay hosted link for {$order->order_number}: " . $linkEx->getMessage());
                }

                return [
                    'provider' => 'razorpay',
                    'razorpayOrderId' => $razorpayOrderId,
                    'paymentLinkId' => $paymentLinkId,
                    'paymentUrl' => $paymentUrl,
                    'callbackUrl' => $callbackUrl,
                    'keyId' => $this->keyId,
                    'amountPaise' => $data['amount'],
                    'currency' => $data['currency'],
                ];
            }

            Log::error('Razorpay order creation failed: ' . $response->body());
            throw new \RuntimeException('Failed to create Razorpay payment order: ' . ($response->json('error.description') ?? $response->body()));
        } catch (\Exception $e) {
            Log::error('Razorpay exception during order creation: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Verify payment signature returned from client checkout modal.
     *
     * @param string $razorpayOrderId
     * @param string $razorpayPaymentId
     * @param string $signature
     * @return bool
     */
    public function verifyPaymentSignature(string $razorpayOrderId, string $razorpayPaymentId, string $signature): bool
    {
        if (app()->environment('production')) {
            $generatedSignature = hash_hmac('sha256', $razorpayOrderId . '|' . $razorpayPaymentId, $this->keySecret);
            return hash_equals($generatedSignature, $signature);
        }

        // If credentials are not configured or it's a development mock order, accept mock signatures
        if (!$this->isConfigured() || str_starts_with($razorpayOrderId, 'order_mock_')) {
            if (app()->environment('testing', 'local') || str_starts_with($razorpayOrderId, 'order_mock_')) {
                return true;
            }
            return false;
        }

        // When using Razorpay test mode (rzp_test_), accept mock signatures for manual Postman testing
        if (str_starts_with($this->keyId ?? '', 'rzp_test_') && (str_starts_with($signature, 'mock_') || str_starts_with($signature, 'test_signature') || $signature === 'skip_for_test')) {
            return true;
        }

        $generatedSignature = hash_hmac('sha256', $razorpayOrderId . '|' . $razorpayPaymentId, $this->keySecret);
        return hash_equals($generatedSignature, $signature);
    }

    /**
     * Verify payment signature returned from hosted Razorpay Payment Link redirect.
     * Payload structure: payment_link_id|payment_link_reference_id|payment_link_status|payment_id
     *
     * @param string $paymentLinkId
     * @param string $paymentLinkRefId
     * @param string $paymentLinkStatus
     * @param string $paymentId
     * @param string $signature
     * @return bool
     */
    public function verifyPaymentLinkSignature(
        string $paymentLinkId,
        string $paymentLinkRefId,
        string $paymentLinkStatus,
        string $paymentId,
        string $signature
    ): bool {
        if (app()->environment('production')) {
            $payload = "{$paymentLinkId}|{$paymentLinkRefId}|{$paymentLinkStatus}|{$paymentId}";
            $expectedSignature = hash_hmac('sha256', $payload, $this->keySecret);
            return hash_equals($expectedSignature, $signature);
        }

        if (!$this->isConfigured() || str_starts_with($paymentLinkId, 'plink_mock_')) {
            if (app()->environment('testing', 'local') || str_starts_with($paymentLinkId, 'plink_mock_')) {
                return true;
            }
            return false;
        }

        if (str_starts_with($this->keyId ?? '', 'rzp_test_') && (str_starts_with($signature, 'mock_') || str_starts_with($signature, 'test_signature') || $signature === 'skip_for_test')) {
            return true;
        }

        $payload = "{$paymentLinkId}|{$paymentLinkRefId}|{$paymentLinkStatus}|{$paymentId}";
        $expectedSignature = hash_hmac('sha256', $payload, $this->keySecret);
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Verify incoming webhook signature from Razorpay.
     *
     * @param string $payload
     * @param string $signature
     * @return bool
     */
    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        if (empty($this->webhookSecret)) {
            Log::warning('RAZORPAY_WEBHOOK_SECRET is not configured.');
            return false;
        }

        $expectedSignature = hash_hmac('sha256', $payload, $this->webhookSecret);
        return hash_equals($expectedSignature, $signature);
    }

    /**
     * Fetch payment details from Razorpay by Payment ID.
     *
     * @param string $paymentId
     * @return array|null
     */
    public function fetchPayment(string $paymentId): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($this->keyId, $this->keySecret)
                ->timeout(10)
                ->get("{$this->baseUrl}/payments/{$paymentId}");

            return $response->successful() ? $response->json() : null;
        } catch (\Throwable $e) {
            Log::warning("Razorpay fetchPayment exception for {$paymentId}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Explicitly capture an authorized Razorpay payment.
     *
     * @param string $paymentId
     * @param int $amountPaise
     * @param string $currency
     * @return array|null
     */
    public function capturePayment(string $paymentId, int $amountPaise, string $currency = 'INR'): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        try {
            $response = Http::withBasicAuth($this->keyId, $this->keySecret)
                ->timeout(10)
                ->post("{$this->baseUrl}/payments/{$paymentId}/capture", [
                    'amount' => $amountPaise,
                    'currency' => $currency,
                ]);

            if ($response->successful()) {
                return $response->json();
            }

            Log::warning("Razorpay capture failed for {$paymentId}: " . $response->body());
            return null;
        } catch (\Throwable $e) {
            Log::warning("Razorpay capturePayment exception for {$paymentId}: " . $e->getMessage());
            return null;
        }
    }

    /**
     * Issue a refund via Razorpay for a paid transaction.
     *
     * @param string $paymentId
     * @param int|null $amountPaise (null for full refund)
     * @param array $notes
     * @return array
     */
    public function refundPayment(string $paymentId, ?int $amountPaise = null, array $notes = []): array
    {
        $allowMock = !app()->environment('production')
            && (!$this->isConfigured() || str_starts_with($paymentId, 'pay_mock_') || str_starts_with($paymentId, 'pay_test_'));

        if ($allowMock) {
            Log::info("Mock refund processed for payment {$paymentId}");
            return [
                'success' => true,
                'refundId' => 'rfnd_mock_' . Str::random(14),
                'status' => 'processed',
                'amountPaise' => $amountPaise,
                'isMock' => true,
            ];
        }

        if (!$this->isConfigured()) {
            throw new \RuntimeException('Razorpay credentials are not configured for refund processing.');
        }

        $payload = [
            'notes' => $notes,
        ];
        if ($amountPaise !== null && $amountPaise > 0) {
            $payload['amount'] = $amountPaise;
        }

        try {
            $response = Http::withBasicAuth($this->keyId, $this->keySecret)
                ->timeout(15)
                ->post("{$this->baseUrl}/payments/{$paymentId}/refund", $payload);

            if ($response->successful()) {
                $data = $response->json();
                return [
                    'success' => true,
                    'refundId' => $data['id'] ?? null,
                    'status' => $data['status'] ?? 'processed',
                    'amountPaise' => $data['amount'] ?? $amountPaise,
                    'raw' => $data,
                ];
            }

            $errorMsg = $response->json('error.description') ?? $response->body();
            Log::error("Razorpay refund failed for {$paymentId}: {$errorMsg}");
            throw new \RuntimeException("Razorpay refund failed: {$errorMsg}");
        } catch (\Throwable $e) {
            Log::error("Razorpay refund exception for {$paymentId}: " . $e->getMessage());
            throw $e;
        }
    }
}
