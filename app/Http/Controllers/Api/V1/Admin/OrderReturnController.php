<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrderReturn;
use App\Services\Order\OrderReturnService;
use App\Services\Security\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderReturnController extends Controller
{
    /**
     * List customer return requests with status filtering and pagination.
     * Route: GET /api/v1/admin/returns
     */
    public function index(Request $request): JsonResponse
    {
        $query = OrderReturn::with('order.items')->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('return_number', 'like', "%{$search}%")
                    ->orWhereHas('order', function ($oq) use ($search) {
                        $oq->where('order_number', 'like', "%{$search}%")
                            ->orWhere('shipping_address->fullName', 'like', "%{$search}%")
                            ->orWhere('shipping_address->phone', 'like', "%{$search}%");
                    });
            });
        }

        $limit = min(max((int)$request->input('limit', 15), 1), 100);
        $paginated = $query->paginate($limit);

        $items = $paginated->getCollection()->map(fn(OrderReturn $r) => $this->transformReturn($r))->values();

        return ApiResponse::success($items, 200, [
            'page' => $paginated->currentPage(),
            'limit' => $paginated->perPage(),
            'total' => $paginated->total(),
            'totalPages' => $paginated->lastPage(),
        ]);
    }

    /**
     * Retrieve a single return request.
     * Route: GET /api/v1/admin/returns/{id}
     */
    public function show(string $id): JsonResponse
    {
        $return = OrderReturn::where('public_id', $id)
            ->orWhere('return_number', $id)
            ->orWhere('id', $id)
            ->with(['order.items', 'user'])
            ->firstOrFail();

        return ApiResponse::success($this->transformReturn($return));
    }

    /**
     * Approve return and create Shiprocket reverse pickup.
     * Route: POST /api/v1/admin/returns/{id}/approve
     */
    public function approve(Request $request, string $id, OrderReturnService $returnService): JsonResponse
    {
        $return = OrderReturn::where('public_id', $id)
            ->orWhere('return_number', $id)
            ->orWhere('id', $id)
            ->firstOrFail();

        $adminNotes = $request->input('adminNotes') ?? $request->input('admin_notes');
        $createShiprocket = $request->boolean('createShiprocket', true);

        try {
            $approved = $returnService->approveReturn($return, $request->user(), $adminNotes, $createShiprocket);

            return ApiResponse::success(
                $this->transformReturn($approved),
                200,
                ['message' => 'Return request approved successfully. Reverse pickup has been initiated.']
            );
        } catch (\DomainException $e) {
            return ApiResponse::error('RETURN_APPROVAL_FAILED', $e->getMessage(), 422);
        }
    }

    /**
     * Reject return request.
     * Route: POST /api/v1/admin/returns/{id}/reject
     */
    public function reject(Request $request, string $id, OrderReturnService $returnService): JsonResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $return = OrderReturn::where('public_id', $id)
            ->orWhere('return_number', $id)
            ->orWhere('id', $id)
            ->firstOrFail();

        try {
            $rejected = $returnService->rejectReturn($return, $request->user(), $validated['reason']);

            return ApiResponse::success(
                $this->transformReturn($rejected),
                200,
                ['message' => 'Return request has been rejected.']
            );
        } catch (\DomainException $e) {
            return ApiResponse::error('RETURN_REJECTION_FAILED', $e->getMessage(), 422);
        }
    }

    /**
     * Record warehouse Quality Check (QC) inspection.
     * Route: POST /api/v1/admin/returns/{id}/qc
     */
    public function recordQc(Request $request, string $id, OrderReturnService $returnService): JsonResponse
    {
        $validated = $request->validate([
            'passed' => 'required|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $return = OrderReturn::where('public_id', $id)
            ->orWhere('return_number', $id)
            ->orWhere('id', $id)
            ->firstOrFail();

        try {
            $inspected = $returnService->recordQcResult(
                $return,
                $request->user(),
                (bool)$validated['passed'],
                $validated['notes'] ?? null
            );

            return ApiResponse::success(
                $this->transformReturn($inspected),
                200,
                ['message' => 'QC inspection result recorded successfully.']
            );
        } catch (\DomainException $e) {
            return ApiResponse::error('QC_RECORD_FAILED', $e->getMessage(), 422);
        }
    }

    /**
     * Process financial refund and restock inventory.
     * Route: POST /api/v1/admin/returns/{id}/refund
     */
    public function processRefund(Request $request, string $id, OrderReturnService $returnService): JsonResponse
    {
        $return = OrderReturn::where('public_id', $id)
            ->orWhere('return_number', $id)
            ->orWhere('id', $id)
            ->firstOrFail();

        $restock = $request->boolean('restock', true);

        try {
            $refunded = $returnService->processRefundAndRestock($return, $request->user(), $restock);

            AuditLogger::log('admin.return_refund_processed', 'success', $request->user(), 'order_return', $refunded->public_id, [
                'return_number' => $refunded->return_number,
                'refund_amount' => (float) $refunded->refund_amount,
                'restock' => $restock,
            ], $request);

            return ApiResponse::success(
                $this->transformReturn($refunded),
                200,
                ['message' => 'Refund processed and inventory restocked successfully.']
            );
        } catch (\DomainException $e) {
            return ApiResponse::error('REFUND_FAILED', $e->getMessage(), 422);
        }
    }

    protected function transformReturn(OrderReturn $return): array
    {
        return [
            'id' => $return->public_id,
            'returnNumber' => $return->return_number,
            'orderId' => $return->order?->public_id,
            'orderNumber' => $return->order?->order_number,
            'customer' => [
                'name' => $return->order?->shipping_address['fullName'] ?? 'Customer',
                'phone' => $return->order?->shipping_address['phone'] ?? null,
                'email' => $return->order?->shipping_address['email'] ?? null,
            ],
            'status' => $return->status,
            'reason' => $return->reason,
            'customerNotes' => $return->customer_notes,
            'items' => $return->items,
            'images' => $return->images,
            'bankDetails' => $return->bank_details,
            'refundAmount' => (float)$return->refund_amount,
            'refundMethod' => $return->refund_method,
            'refundId' => $return->refund_id,
            'refundedAt' => $return->refunded_at?->toISOString(),
            'shiprocket' => [
                'returnOrderId' => $return->shiprocket_return_order_id,
                'returnShipmentId' => $return->shiprocket_return_shipment_id,
                'reverseAwbCode' => $return->reverse_awb_code,
                'reverseCourierName' => $return->reverse_courier_name,
            ],
            'qcStatus' => $return->qc_status,
            'qcNotes' => $return->qc_notes,
            'adminNotes' => $return->admin_notes,
            'rejectionReason' => $return->rejection_reason,
            'createdAt' => $return->created_at->toISOString(),
            'updatedAt' => $return->updated_at->toISOString(),
        ];
    }
}
