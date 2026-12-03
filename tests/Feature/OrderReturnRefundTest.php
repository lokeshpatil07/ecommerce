<?php

namespace Tests\Feature;

use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderReturnRefundTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $customer;
    protected User $stranger;
    protected Product $product;
    protected ProductVariant $variant;
    protected Inventory $inventory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'email' => 'admin@sonaraa.in',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'email' => 'customer@example.com',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $this->stranger = User::factory()->create([
            'email' => 'stranger@example.com',
            'role' => 'customer',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => '18K Anti-Tarnish Solitaire Ring',
            'slug' => 'solitaire-ring-' . uniqid(),
            'sku' => 'SON-RNG-001',
            'selling_price' => 1299,
            'mrp' => 1999,
            'status' => 'active',
        ]);

        $this->variant = ProductVariant::create([
            'product_id' => $this->product->id,
            'name' => 'Rose Gold',
            'sku' => 'SON-RNG-001-RG',
            'price' => 1299,
            'mrp' => 1999,
        ]);

        $warehouse = Warehouse::firstOrCreate(
            ['code' => 'WH-MAIN'],
            ['name' => 'Main Warehouse', 'is_default' => true, 'is_active' => true]
        );

        $this->inventory = Inventory::create([
            'warehouse_id' => $warehouse->id,
            'product_variant_id' => $this->variant->id,
            'available_quantity' => 10,
            'low_stock_threshold' => 5,
        ]);
    }

    private function createDeliveredOrder(array $attrs = []): Order
    {
        $order = Order::create(array_merge([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customer->id,
            'subtotal' => 1299,
            'discount_total' => 0,
            'shipping_fee' => 0,
            'grand_total' => 1299,
            'shipping_address' => [
                'fullName' => 'Ananya Sharma',
                'phone' => '9876543210',
                'email' => 'customer@example.com',
                'addressLine1' => 'Flat 402, Lotus Towers',
                'city' => 'Pune',
                'state' => 'Maharashtra',
                'pincode' => '411014',
            ],
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'order_status' => 'delivered',
            'payment_details' => [
                'razorpayPaymentId' => 'pay_test_delivered_123',
                'provider' => 'razorpay',
            ],
            'shipping_details' => [
                'deliveredAt' => now()->subDays(2)->toISOString(),
            ],
        ], $attrs));

        $order->items()->create([
            'product_id' => $this->product->id,
            'product_variant_id' => $this->variant->id,
            'product_name' => '18K Anti-Tarnish Solitaire Ring (Rose Gold)',
            'price' => 1299,
            'quantity' => 1,
            'total' => 1299,
        ]);

        return $order;
    }

    // 1. Cannot request return if order is not delivered
    public function test_cannot_request_return_if_order_not_delivered(): void
    {
        $order = $this->createDeliveredOrder(['order_status' => 'shipped']);

        $res = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'defective_or_tarnished',
            'notes' => 'The ring has tarnished micro-coating defect',
        ]);

        $res->assertStatus(422)
            ->assertJsonPath('error.code', 'RETURN_REQUEST_FAILED');
    }

    // 2. Customer can request return for delivered order
    public function test_customer_can_request_return_for_delivered_order(): void
    {
        $order = $this->createDeliveredOrder();

        $res = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'defective_or_tarnished',
            'notes' => 'Micro-coating defect on prong',
            'images' => ['https://cdn.sonaraa.com/returns/defect1.jpg'],
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'requested')
            ->assertJsonPath('data.refundAmount', 1299)
            ->assertJsonPath('data.reason', 'defective_or_tarnished');

        $this->assertEquals('return_requested', $order->fresh()->order_status);
        $this->assertDatabaseHas('order_returns', [
            'order_id' => $order->id,
            'status' => 'requested',
            'refund_amount' => 1299,
        ]);
    }

    // 3. COD order return requires bank details or UPI
    public function test_cod_return_requires_bank_or_upi_details(): void
    {
        $order = $this->createDeliveredOrder([
            'payment_method' => 'cod',
            'payment_status' => 'paid',
        ]);

        // Attempt without bank details
        $resFail = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'wrong_item_received',
        ]);
        $resFail->assertStatus(422);

        // Attempt with UPI ID
        $resSuccess = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'wrong_item_received',
            'bankDetails' => [
                'upiId' => 'ananya@okhdfcbank',
            ],
        ]);
        $resSuccess->assertStatus(201);
    }

    // 4. Stranger cannot request return on another customer's order
    public function test_stranger_cannot_request_return_on_another_customers_order(): void
    {
        $order = $this->createDeliveredOrder();

        $res = $this->actingAs($this->stranger, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'size_fit_issue',
        ]);

        $res->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');
    }

    // 5. Admin can list return requests
    public function test_admin_can_list_returns(): void
    {
        $order = $this->createDeliveredOrder();
        $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'size_fit_issue',
        ]);

        $res = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/admin/returns');

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonCount(1, 'data');
    }

    // 6. Admin can approve return and trigger Shiprocket reverse pickup
    public function test_admin_can_approve_return_and_trigger_reverse_pickup(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/create/return' => Http::response([
                'order_id' => 771122,
                'shipment_id' => 661122,
                'status' => 'NEW',
            ], 200),
        ]);

        $order = $this->createDeliveredOrder();
        $returnRes = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'damaged_in_transit',
        ]);
        $returnId = $returnRes->json('data.id');

        $res = $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/returns/{$returnId}/approve", [
            'adminNotes' => 'Approved for reverse pickup',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true);

        $orderReturn = OrderReturn::where('public_id', $returnId)->first();
        $this->assertContains($orderReturn->status, ['approved', 'pickup_scheduled']);
        $this->assertEquals('return_approved', $order->fresh()->order_status);
    }

    // 7. Admin can reject return with reason
    public function test_admin_can_reject_return(): void
    {
        $order = $this->createDeliveredOrder();
        $returnRes = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'changed_mind',
        ]);
        $returnId = $returnRes->json('data.id');

        $res = $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/returns/{$returnId}/reject", [
            'reason' => 'Security seal has been broken and item has signs of wear.',
        ]);

        $res->assertOk();
        $orderReturn = OrderReturn::where('public_id', $returnId)->first();
        $this->assertEquals('rejected', $orderReturn->status);
        $this->assertEquals('delivered', $order->fresh()->order_status);
    }

    // 8. Admin can record QC inspection result
    public function test_admin_can_record_qc_result(): void
    {
        $order = $this->createDeliveredOrder();
        $returnRes = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'defective_or_tarnished',
        ]);
        $returnId = $returnRes->json('data.id');

        // Approve first
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/returns/{$returnId}/approve");

        // Record QC passed
        $res = $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/returns/{$returnId}/qc", [
            'passed' => true,
            'notes' => 'Authentic Sonaraa 18K piece verified, tag intact.',
        ]);

        $res->assertOk()
            ->assertJsonPath('data.qcStatus', 'passed');
    }

    // 9. Process refund triggers Razorpay refund, restocks inventory, and updates order to returned
    public function test_process_refund_triggers_gateway_refund_and_restocks_inventory(): void
    {
        Http::fake([
            'https://api.razorpay.com/v1/payments/*/refund' => Http::response([
                'id' => 'rfnd_test_return_999',
                'payment_id' => 'pay_test_delivered_123',
                'amount' => 129900,
                'status' => 'processed',
            ], 200),
        ]);

        $order = $this->createDeliveredOrder();
        $returnRes = $this->actingAs($this->customer, 'sanctum')->postJson("/api/v1/orders/{$order->public_id}/return", [
            'reason' => 'size_fit_issue',
        ]);
        $returnId = $returnRes->json('data.id');

        // Approve return
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/returns/{$returnId}/approve");

        $initialStock = $this->inventory->fresh()->available_quantity; // 10

        // Process refund and restock
        $res = $this->actingAs($this->admin, 'sanctum')->postJson("/api/v1/admin/returns/{$returnId}/refund", [
            'restock' => true,
        ]);

        $res->assertOk()
            ->assertJsonPath('data.status', 'refunded')
            ->assertJsonPath('data.refundMethod', 'razorpay_gateway');

        // Inventory must be incremented by 1 (10 -> 11)
        $this->assertEquals($initialStock + 1, $this->inventory->fresh()->available_quantity);

        // Stock movement recorded
        $this->assertDatabaseHas('stock_movements', [
            'inventory_id' => $this->inventory->id,
            'movement_type' => 'in',
            'quantity' => 1,
            'reference_type' => 'order_return',
        ]);

        // Order status updated
        $this->assertEquals('returned', $order->fresh()->order_status);
        $this->assertEquals('refunded', $order->fresh()->payment_status);
    }
}
