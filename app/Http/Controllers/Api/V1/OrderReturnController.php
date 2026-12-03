<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Services\Order\OrderReturnService;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use App\Support\OrderAccessHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderReturnController extends Controller
{
    /**
     * Submit a customer return request for a delivered order.
     * Route: POST /api/v1/orders/{orderId}/return
     */
    public function store(Request $request, string $orderId, OrderReturnService $returnService): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:100',
            'notes' => 'nullable|string|max:1000',
            'items' => 'nullable|array',
            'items.*.productId' => 'required_with:items|string',
            'items.*.quantity' => 'required_with:items|integer|min:1|max:50',
            'images' => 'nullable|array|max:10',
            'images.*' => 'url|max:2048',
            'bankDetails' => 'nullable|array',
            'bankDetails.accountNumber' => 'nullable|string|max:30',
            'bankDetails.ifsc' => 'nullable|string|max:20',
            'bankDetails.accountHolder' => 'nullable|string|max:100',
            'bankDetails.upiId' => 'nullable|string|max:100',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:30',
        ]);

        $order = OrderAccessHelper::findPublicOrder($orderId, ['items']);
        $user = OrderAccessHelper::resolveUser($request);

        if ($user) {
            if (!OrderAccessHelper::canAccessOrder($user, $order)) {
                AuditLogger::log('return.access_denied', 'forbidden', $user, 'order', $order->public_id, [], $request);
                return ApiResponse::error('FORBIDDEN', 'You do not have permission to request a return for this order.', 403);
            }
        } else {
            if (!OrderAccessHelper::verifyGuestOrder(
                $order,
                $validated['email'] ?? $request->input('email'),
                $validated['phone'] ?? $request->input('phone')
            )) {
                return ApiResponse::error(
                    'VERIFICATION_REQUIRED',
                    'To request a return for a guest order, please provide the email address or 10-digit phone number used during checkout.',
                    403
                );
            }
        }

        $bankDetails = $validated['bankDetails'] ?? null;
        if ($bankDetails) {
            $validated['bank_details'] = $bankDetails;
        }

        try {
            $return = $returnService->requestReturn($order, $validated, $user);

            AuditLogger::log(
                'return.requested',
                'success',
                $user,
                'order_return',
                $return->public_id,
                ['order_number' => $order->order_number],
                $request
            );

            return ApiResponse::success(
                $this->transformReturn($return),
                201,
                ['message' => 'Your return request has been submitted successfully and is awaiting review.']
            );
        } catch (\DomainException $e) {
            return ApiResponse::error('RETURN_REQUEST_FAILED', $e->getMessage(), 422);
        }
    }

    /**
     * Retrieve return details and status for an order.
     * Route: GET /api/v1/orders/{orderId}/return
     */
    public function show(Request $request, string $orderId): JsonResponse
    {
        $order = OrderAccessHelper::findPublicOrder($orderId);
        $user = OrderAccessHelper::resolveUser($request);

        if ($user) {
            if (!OrderAccessHelper::canAccessOrder($user, $order)) {
                AuditLogger::log('return.view_denied', 'forbidden', $user, 'order', $order->public_id, [], $request);
                return ApiResponse::error('FORBIDDEN', 'You do not have permission to view returns for this order.', 403);
            }
        } else {
            if (!OrderAccessHelper::verifyGuestOrder(
                $order,
                $request->input('email'),
                $request->input('phone')
            )) {
                return ApiResponse::error(
                    'VERIFICATION_REQUIRED',
                    'Please log in or provide the checkout email or 10-digit phone number to view return details.',
                    403
                );
            }
        }

        $return = $order->returns()->latest()->first();

        if (!$return) {
            return ApiResponse::error('RETURN_NOT_FOUND', 'No return request found for this order.', 404);
        }

        return ApiResponse::success($this->transformReturn($return));
    }

    protected function transformReturn(OrderReturn $return): array
    {
        return [
            'id' => $return->public_id,
            'returnNumber' => $return->return_number,
            'orderNumber' => $return->order?->order_number,
            'status' => $return->status,
            'reason' => $return->reason,
            'customerNotes' => $return->customer_notes,
            'items' => $return->items,
            'images' => $return->images,
            'refundAmount' => (float)$return->refund_amount,
            'refundMethod' => $return->refund_method,
            'refundId' => $return->refund_id,
            'refundedAt' => $return->refunded_at?->toISOString(),
            'reverseAwbCode' => $return->reverse_awb_code,
            'reverseCourierName' => $return->reverse_courier_name,
            'qcStatus' => $return->qc_status,
            'qcNotes' => $return->qc_notes,
            'adminNotes' => $return->admin_notes,
            'rejectionReason' => $return->rejection_reason,
            'createdAt' => $return->created_at->toISOString(),
            'updatedAt' => $return->updated_at->toISOString(),
        ];
    }
}
