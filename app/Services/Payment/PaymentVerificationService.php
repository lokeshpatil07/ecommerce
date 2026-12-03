<?php

namespace App\Services\Payment;

use App\Models\Order;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Security\AuditLogger;
use App\Services\Shipping\ShiprocketService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentVerificationService
{
    public const VALID_PAYMENT_TRANSITIONS = [
        'pending' => ['authorized', 'paid', 'failed'],
        'authorized' => ['paid', 'failed'],
        'failed' => ['pending', 'paid'],
        'paid' => ['refunded'],
        'refunded' => [],
    ];

    public function __construct(private readonly RazorpayService $razorpay)
    {
    }

    public function canTransition(string $from, string $to): bool
    {
        if ($from === $to) {
            return true;
        }
        return in_array($to, self::VALID_PAYMENT_TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Confirm an order payment after signature verification and gateway validation.
     *
     * @throws \DomainException
     */
    public function confirmPayment(
        Order $order,
        string $razorpayOrderId,
        string $razorpayPaymentId,
        string $signature,
        ?User $actor = null
    ): Order {
        $expectedOrderId = $order->payment_details['razorpayOrderId'] ?? null;
        if (!empty($expectedOrderId) && !hash_equals((string) $expectedOrderId, $razorpayOrderId)) {
            $this->recordFailedAttempt($order, $razorpayOrderId, $razorpayPaymentId, 'PAYMENT_ORDER_MISMATCH', 'Gateway order ID does not match order.');
            AuditLogger::log('payment.order_mismatch', 'failure', $actor, 'order', $order->public_id, [
                'order_number' => $order->order_number,
            ]);
            throw new \DomainException('PAYMENT_ORDER_MISMATCH: Gateway order ID does not match this order.');
        }

        if (!$this->razorpay->verifyPaymentSignature($razorpayOrderId, $razorpayPaymentId, $signature)) {
            $this->recordFailedAttempt($order, $razorpayOrderId, $razorpayPaymentId, 'PAYMENT_SIGNATURE_INVALID', 'Signature verification failed.');
            AuditLogger::log('payment.signature_invalid', 'failure', $actor, 'order', $order->public_id, [
                'order_number' => $order->order_number,
            ]);
            throw new \DomainException('PAYMENT_SIGNATURE_INVALID: The Razorpay payment signature could not be verified.');
        }

        $gatewayPayment = $this->verifyGatewayPayment(
            $order,
            $razorpayPaymentId,
            $expectedOrderId ?: $razorpayOrderId,
            null
        );

        return $this->finalizePaidOrder($order, [
            'razorpayOrderId' => $razorpayOrderId,
            'razorpayPaymentId' => $razorpayPaymentId,
            'gatewayStatus' => $gatewayPayment['status'] ?? 'captured',
            'method' => $gatewayPayment['method'] ?? null,
            'verifiedVia' => 'checkout_confirm',
        ], $actor);
    }

    /**
     * Confirm payment from Razorpay hosted callback redirect, verifying signature and gateway state.
     *
     * @throws \DomainException
     */
    public function confirmHostedCallback(
        Order $order,
        ?string $paymentId,
        ?string $signature,
        ?string $paymentLinkId,
        ?string $paymentLinkRefId,
        ?string $paymentLinkStatus,
        ?string $razorpayOrderId
    ): Order {
        $expectedOrderId = $order->payment_details['razorpayOrderId'] ?? null;
        $expectedLinkId = $order->payment_details['paymentLinkId'] ?? null;

        if ($razorpayOrderId && $expectedOrderId && !hash_equals((string) $expectedOrderId, $razorpayOrderId)) {
            throw new \DomainException('PAYMENT_ORDER_MISMATCH: Gateway order ID mismatch.');
        }
        if ($paymentLinkId && $expectedLinkId && !hash_equals((string) $expectedLinkId, $paymentLinkId)) {
            throw new \DomainException('PAYMENT_LINK_MISMATCH: Payment link ID mismatch.');
        }

        $isSignatureValid = false;
        if ($paymentLinkId && $paymentLinkStatus) {
            $isSignatureValid = $this->razorpay->verifyPaymentLinkSignature(
                $paymentLinkId,
                $paymentLinkRefId ?? '',
                $paymentLinkStatus,
                $paymentId ?? '',
                $signature ?? ''
            );
        } elseif ($razorpayOrderId && $paymentId && $signature) {
            $isSignatureValid = $this->razorpay->verifyPaymentSignature(
                $razorpayOrderId,
                $paymentId,
                $signature
            );
        } elseif (!$this->razorpay->isConfigured() && app()->environment('local', 'testing')) {
            $isSignatureValid = true;
        }

        if (!$isSignatureValid) {
            $this->recordFailedAttempt($order, $razorpayOrderId, $paymentId, 'PAYMENT_SIGNATURE_INVALID', 'Callback signature verification failed.');
            AuditLogger::log('payment.callback_signature_invalid', 'failure', null, 'order', $order->public_id, [
                'order_number' => $order->order_number,
            ]);
            throw new \DomainException('PAYMENT_SIGNATURE_INVALID: Cryptographic signature from Razorpay could not be verified.');
        }

        // Server-side gateway check whenever gateway credentials are configured
        if ($this->razorpay->isConfigured()) {
            if (empty($paymentId)) {
                throw new \DomainException('PAYMENT_VERIFICATION_FAILED: Missing gateway payment identifier.');
            }
            $gatewayPayment = $this->verifyGatewayPayment(
                $order,
                $paymentId,
                $expectedOrderId ?: $razorpayOrderId,
                $expectedLinkId ?: $paymentLinkId
            );
        } else {
            $gatewayPayment = ['status' => 'captured'];
        }

        return $this->finalizePaidOrder($order, array_filter([
            'razorpayPaymentId' => $paymentId,
            'paymentLinkId' => $paymentLinkId,
            'razorpayOrderId' => $razorpayOrderId,
            'gatewayStatus' => $gatewayPayment['status'] ?? 'captured',
            'method' => $gatewayPayment['method'] ?? null,
            'verifiedVia' => 'hosted_callback',
        ], fn ($v) => $v !== null), null);
    }

    /**
     * Handle Razorpay webhook events idempotently with amount, currency, and state machine checks.
     */
    public function handleWebhook(array $payload, ?string $headerEventId = null): array
    {
        $event = $payload['event'] ?? null;
        $paymentEntity = $payload['payload']['payment']['entity'] ?? [];
        $paymentLinkEntity = $payload['payload']['payment_link']['entity'] ?? [];
        $orderEntity = $payload['payload']['order']['entity'] ?? [];

        $razorpayOrderId = $paymentEntity['order_id'] ?? ($orderEntity['id'] ?? null);
        $razorpayPaymentId = $paymentEntity['id'] ?? null;
        $paymentLinkId = $paymentLinkEntity['id'] ?? null;
        $referenceId = $paymentLinkEntity['reference_id'] ?? null;

        $eventId = $headerEventId ?: (string) (
            $payload['id']
            ?? ('rzp_' . ($event ?? 'unknown') . '_' . ($razorpayPaymentId ?: $paymentLinkId ?: $razorpayOrderId ?: hash('sha256', json_encode($payload))))
        );

        if (WebhookEvent::hasBeenProcessed('razorpay', $eventId)) {
            return ['received' => true, 'duplicate' => true, 'event' => $event];
        }

        if (!in_array($event, ['order.paid', 'payment.captured', 'payment_link.paid'], true)) {
            WebhookEvent::record('razorpay', $eventId, $event, AuditLogger::redact($payload), 'ignored');
            return ['received' => true, 'event' => $event];
        }

        $order = null;
        if ($razorpayOrderId) {
            $order = Order::where('payment_details->razorpayOrderId', $razorpayOrderId)->first();
        }
        if (!$order && $paymentLinkId) {
            $order = Order::where('payment_details->paymentLinkId', $paymentLinkId)->first();
        }
        if (!$order && $referenceId) {
            $order = Order::where('order_number', $referenceId)->first();
        }

        if (!$order) {
            WebhookEvent::record('razorpay', $eventId, $event, AuditLogger::redact($payload), 'order_not_found');
            return ['received' => true, 'event' => $event];
        }

        $expectedPaise = (int) round((float) $order->grand_total * 100);
        $entityAmount = $paymentEntity['amount'] ?? ($orderEntity['amount'] ?? ($paymentLinkEntity['amount'] ?? null));
        $entityCurrency = $paymentEntity['currency'] ?? ($orderEntity['currency'] ?? ($paymentLinkEntity['currency'] ?? null));
        $entityStatus = $paymentEntity['status'] ?? null;

        if ($entityAmount !== null && (int) $entityAmount !== $expectedPaise) {
            $this->recordFailedAttempt($order, $razorpayOrderId, $razorpayPaymentId, 'AMOUNT_MISMATCH', "Webhook amount {$entityAmount} != expected {$expectedPaise}.");
            WebhookEvent::record('razorpay', $eventId, $event, AuditLogger::redact($payload), 'amount_mismatch');
            AuditLogger::log('webhook.razorpay_amount_mismatch', 'failure', null, 'order', $order->public_id, [
                'expected_paise' => $expectedPaise,
                'received_paise' => (int) $entityAmount,
            ]);
            throw new \DomainException('WEBHOOK_AMOUNT_MISMATCH: Payment amount does not match order total.');
        }

        $expectedCurrency = strtoupper((string) ($order->payment_details['currency'] ?? config('services.razorpay.currency', 'INR')));
        if ($entityCurrency !== null && strtoupper((string) $entityCurrency) !== $expectedCurrency) {
            WebhookEvent::record('razorpay', $eventId, $event, AuditLogger::redact($payload), 'currency_mismatch');
            throw new \DomainException('WEBHOOK_CURRENCY_MISMATCH: Payment currency does not match order currency.');
        }

        if ($event === 'payment.captured' && $entityStatus !== null && $entityStatus !== 'captured') {
            WebhookEvent::record('razorpay', $eventId, $event, AuditLogger::redact($payload), 'invalid_status');
            throw new \DomainException('WEBHOOK_INVALID_PAYMENT_STATUS: Payment status is not captured.');
        }

        $this->finalizePaidOrder($order, array_filter([
            'razorpayPaymentId' => $razorpayPaymentId,
            'paymentLinkId' => $paymentLinkId,
            'razorpayOrderId' => $razorpayOrderId,
            'gatewayStatus' => $entityStatus ?? 'captured',
            'method' => $paymentEntity['method'] ?? null,
            'verifiedVia' => 'webhook:' . $event,
        ], fn ($v) => $v !== null), null, $eventId, $event, $payload);

        return ['received' => true, 'duplicate' => false, 'event' => $event];
    }

    /**
     * Query Razorpay API to confirm payment status, amount, currency, and order match.
     */
    private function verifyGatewayPayment(
        Order $order,
        string $paymentId,
        ?string $expectedGatewayOrderId,
        ?string $expectedPaymentLinkId
    ): array {
        $isMockPaymentId = str_starts_with($paymentId, 'pay_test_') || str_starts_with($paymentId, 'pay_mock_');
        if (!$this->razorpay->isConfigured() || (app()->environment('local', 'testing') && $isMockPaymentId)) {
            $fetched = $this->razorpay->isConfigured() ? $this->razorpay->fetchPayment($paymentId) : null;
            if (!$fetched) {
                if (app()->environment('production')) {
                    throw new \DomainException('PAYMENT_VERIFICATION_FAILED: Unable to verify payment with gateway.');
                }
                return ['status' => 'captured'];
            }
        } else {
            $fetched = $this->razorpay->fetchPayment($paymentId);
            if (!$fetched) {
                $this->recordFailedAttempt($order, $expectedGatewayOrderId, $paymentId, 'GATEWAY_FETCH_FAILED', 'Unable to retrieve payment from gateway.');
                throw new \DomainException('PAYMENT_VERIFICATION_FAILED: Unable to verify payment with gateway.');
            }
        }

        $expectedPaise = (int) round((float) $order->grand_total * 100);
        if (($fetched['status'] ?? null) === 'authorized') {
            $captured = $this->razorpay->capturePayment($paymentId, $expectedPaise);
            if ($captured) {
                $fetched = $captured;
            }
        }

        if (($fetched['status'] ?? null) !== 'captured') {
            $this->recordFailedAttempt($order, $expectedGatewayOrderId, $paymentId, 'PAYMENT_NOT_CAPTURED', 'Payment is not in captured state.');
            throw new \DomainException('PAYMENT_NOT_CAPTURED: Payment has not been captured.');
        }

        if (isset($fetched['amount']) && (int) $fetched['amount'] !== $expectedPaise) {
            $this->recordFailedAttempt($order, $expectedGatewayOrderId, $paymentId, 'AMOUNT_MISMATCH', "Gateway amount {$fetched['amount']} != {$expectedPaise}.");
            AuditLogger::log('payment.amount_mismatch', 'failure', null, 'order', $order->public_id, [
                'expected_paise' => $expectedPaise,
                'received_paise' => (int) $fetched['amount'],
            ]);
            throw new \DomainException('PAYMENT_AMOUNT_MISMATCH: Gateway payment amount does not match order total.');
        }

        $expectedCurrency = strtoupper((string) ($order->payment_details['currency'] ?? config('services.razorpay.currency', 'INR')));
        if (!empty($fetched['currency']) && strtoupper((string) $fetched['currency']) !== $expectedCurrency) {
            $this->recordFailedAttempt($order, $expectedGatewayOrderId, $paymentId, 'CURRENCY_MISMATCH', 'Currency mismatch.');
            throw new \DomainException('PAYMENT_CURRENCY_MISMATCH: Payment currency does not match order.');
        }

        if (!empty($fetched['order_id']) && $expectedGatewayOrderId && !hash_equals((string) $expectedGatewayOrderId, (string) $fetched['order_id'])) {
            $this->recordFailedAttempt($order, $expectedGatewayOrderId, $paymentId, 'PAYMENT_ORDER_MISMATCH', 'Gateway payment belongs to another order.');
            throw new \DomainException('PAYMENT_ORDER_MISMATCH: Payment does not belong to this order.');
        }

        return $fetched;
    }

    private function finalizePaidOrder(
        Order $order,
        array $updates,
        ?User $actor,
        ?string $webhookEventId = null,
        ?string $webhookEventType = null,
        ?array $webhookPayload = null
    ): Order {
        $updated = DB::transaction(function () use ($order, $updates, $actor, $webhookEventId, $webhookEventType, $webhookPayload) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->order_status === 'cancelled' || $locked->payment_status === 'refunded') {
                throw new \DomainException('INVALID_PAYMENT_TRANSITION: Cannot mark a cancelled or refunded order as paid.');
            }

            if ($locked->payment_status === 'paid') {
                if ($webhookEventId) {
                    WebhookEvent::record('razorpay', $webhookEventId, $webhookEventType, AuditLogger::redact($webhookPayload ?? []), 'already_paid');
                }
                return $locked;
            }

            if (!$this->canTransition($locked->payment_status, 'paid')) {
                throw new \DomainException("INVALID_PAYMENT_TRANSITION: Cannot transition from {$locked->payment_status} to paid.");
            }

            $paymentDetails = $locked->payment_details ?: [];
            foreach ($updates as $k => $v) {
                $paymentDetails[$k] = $v;
            }
            $paymentDetails['confirmedAt'] = $paymentDetails['confirmedAt'] ?? now()->toISOString();
            unset($paymentDetails['razorpaySignature'], $paymentDetails['raw']);

            $locked->update([
                'payment_status' => 'paid',
                'order_status' => $locked->order_status === 'placed' ? 'confirmed' : $locked->order_status,
                'payment_details' => $paymentDetails,
            ]);

            PaymentAttempt::create([
                'order_id' => $locked->id,
                'provider' => 'razorpay',
                'gateway_order_id' => $paymentDetails['razorpayOrderId'] ?? null,
                'gateway_payment_id' => $paymentDetails['razorpayPaymentId'] ?? null,
                'idempotency_key' => $locked->idempotency_key,
                'amount_paise' => (int) round((float) $locked->grand_total * 100),
                'currency' => $paymentDetails['currency'] ?? config('services.razorpay.currency', 'INR'),
                'status' => 'paid',
                'metadata' => ['verifiedVia' => $updates['verifiedVia'] ?? 'unknown'],
            ]);

            if ($webhookEventId) {
                WebhookEvent::record('razorpay', $webhookEventId, $webhookEventType, AuditLogger::redact($webhookPayload ?? []), 'processed');
            }

            return $locked->fresh();
        });

        AuditLogger::log('payment.confirmed', 'success', $actor, 'order', $updated->public_id, [
            'order_number' => $updated->order_number,
            'verified_via' => $updates['verifiedVia'] ?? 'unknown',
        ]);

        if (config('services.shiprocket.auto_create_shipment', false)) {
            try {
                app(ShiprocketService::class)->createShipment($updated->fresh());
            } catch (\Throwable $ex) {
                Log::warning("Auto shipment creation failed for {$updated->order_number}: " . $ex->getMessage());
            }
        }

        return $updated;
    }

    private function recordFailedAttempt(
        Order $order,
        ?string $gatewayOrderId,
        ?string $gatewayPaymentId,
        string $errorCode,
        string $errorMessage
    ): void {
        try {
            PaymentAttempt::create([
                'order_id' => $order->id,
                'provider' => 'razorpay',
                'gateway_order_id' => $gatewayOrderId,
                'gateway_payment_id' => $gatewayPaymentId,
                'idempotency_key' => $order->idempotency_key,
                'amount_paise' => (int) round((float) $order->grand_total * 100),
                'currency' => config('services.razorpay.currency', 'INR'),
                'status' => 'failed',
                'error_code' => $errorCode,
                'error_message' => substr($errorMessage, 0, 500),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Failed to persist PaymentAttempt failure record: ' . $e->getMessage());
        }
    }
}
