<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\Payment\PaymentVerificationService;
use App\Services\Payment\RazorpayService;
use App\Services\Security\AuditLogger;
use App\Services\Shipping\ShiprocketService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    /**
     * Secure carrier delivery status webhook endpoint.
     * Route: POST /api/v1/webhooks/delivery-status
     */
    public function handleDeliveryStatus(Request $request, ShiprocketService $shiprocket): JsonResponse
    {
        $configuredToken = config('services.shiprocket.webhook_token');

        if (!empty($configuredToken)) {
            $apiKeyHeader = $request->header('x-api-key') ?? $request->header('X-Api-Key');
            $authHeader = $request->header('Authorization') ?? $request->header('authorization');

            $receivedToken = $apiKeyHeader;

            if (empty($receivedToken) && !empty($authHeader)) {
                $receivedToken = str_starts_with($authHeader, 'Bearer ')
                    ? substr($authHeader, 7)
                    : $authHeader;
            }

            if (empty($receivedToken) || !hash_equals((string) $configuredToken, (string) $receivedToken)) {
                AuditLogger::log('webhook.shiprocket_unauthorized', 'forbidden', null, 'webhook', 'shiprocket', [], $request);
                return ApiResponse::error(
                    'UNAUTHORIZED_WEBHOOK',
                    'Invalid or missing webhook security token in Authorization or x-api-key header.',
                    401
                );
            }
        } elseif (app()->environment('production')) {
            Log::error('Shiprocket webhook received in production but SHIPROCKET_WEBHOOK_TOKEN is not configured.');
            return ApiResponse::error(
                'SERVER_CONFIGURATION_ERROR',
                'Shiprocket webhook security token is not configured on this server.',
                500
            );
        }

        $payload = $request->all();
        if (empty($payload)) {
            return ApiResponse::error('EMPTY_PAYLOAD', 'Webhook payload cannot be empty.', 400);
        }

        $result = $shiprocket->handleWebhook($payload);

        return ApiResponse::success($result, 200);
    }

    /**
     * Secure Razorpay payment webhook endpoint.
     * Route: POST /api/v1/webhooks/razorpay
     */
    public function handleRazorpay(
        Request $request,
        RazorpayService $razorpay,
        PaymentVerificationService $verifier
    ): JsonResponse {
        $signature = $request->header('X-Razorpay-Signature');
        $rawPayload = $request->getContent();
        $webhookSecret = config('services.razorpay.webhook_secret');

        if (!empty($webhookSecret)) {
            if (empty($signature) || !$razorpay->verifyWebhookSignature($rawPayload, $signature)) {
                Log::warning('Razorpay webhook signature verification failed.');
                AuditLogger::log('webhook.razorpay_invalid_signature', 'forbidden', null, 'webhook', 'razorpay', [], $request);
                return ApiResponse::error(
                    'INVALID_WEBHOOK_SIGNATURE',
                    'Invalid or missing X-Razorpay-Signature header.',
                    401
                );
            }
        } elseif (app()->environment('production')) {
            Log::error('Razorpay webhook received in production but RAZORPAY_WEBHOOK_SECRET is not configured.');
            return ApiResponse::error(
                'SERVER_CONFIGURATION_ERROR',
                'Razorpay webhook secret is not configured on this server.',
                500
            );
        }

        $payload = $request->all();
        if (empty($payload)) {
            return ApiResponse::error('EMPTY_PAYLOAD', 'Webhook payload cannot be empty.', 400);
        }

        try {
            $result = $verifier->handleWebhook($payload, $request->header('X-Razorpay-Event-Id'));
            return ApiResponse::success($result, 200);
        } catch (\DomainException $e) {
            return ApiResponse::error('WEBHOOK_VALIDATION_FAILED', $e->getMessage(), 422);
        }
    }
}
