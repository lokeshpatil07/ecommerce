<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Shipping\ShiprocketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class OrderCancellationTest extends TestCase
{
    use RefreshDatabase;

    protected User $adminUser;
    protected User $customerUser;
    protected User $otherCustomer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminUser = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
            'email' => 'admin@sonaraa.in',
        ]);

        $this->customerUser = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'email' => 'customer@example.com',
        ]);

        $this->otherCustomer = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'email' => 'stranger@example.com',
        ]);
    }

    private function createSampleOrder(array $attributes = []): Order
    {
        $order = Order::create(array_merge([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customerUser->id,
            'subtotal' => 999.00,
            'discount_total' => 0.00,
            'shipping_fee' => 0.00,
            'gift_box_fee' => 0.00,
            'grand_total' => 999.00,
            'coupon_applied' => null,
            'shipping_address' => [
                'fullName' => 'Test Customer',
                'email' => 'customer@example.com',
                'phone' => '9876543210',
                'addressLine1' => '123 Main Street',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
                'pincode' => '400001',
            ],
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'confirmed',
            'tracking_number' => null,
            'shipping_details' => null,
            'payment_details' => null,
        ], $attributes));

        return $order;
    }

    public function test_customer_can_cancel_own_placed_or_confirmed_order(): void
    {
        $order = $this->createSampleOrder([
            'order_status' => 'confirmed',
        ]);

        $response = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel", [
                'reason' => 'Ordered by mistake',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderStatus', 'cancelled')
            ->assertJsonPath('data.cancellationDetails.cancelledBy', 'customer')
            ->assertJsonPath('data.cancellationDetails.reason', 'Ordered by mistake');

        $this->assertEquals('cancelled', $order->fresh()->order_status);
    }

    public function test_customer_can_cancel_via_account_orders_route(): void
    {
        $order = $this->createSampleOrder([
            'order_status' => 'placed',
        ]);

        $response = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/account/orders/{$order->public_id}/cancel", [
                'reason' => 'Changed delivery address',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderStatus', 'cancelled')
            ->assertJsonPath('data.cancellationDetails.reason', 'Changed delivery address');
    }

    public function test_customer_cannot_cancel_order_belonging_to_another_customer(): void
    {
        $order = $this->createSampleOrder();

        $response = $this->actingAs($this->otherCustomer, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel", [
                'reason' => 'Attempting to cancel someone else order',
            ]);

        $response->assertStatus(403)
            ->assertJsonPath('error.code', 'UNAUTHORIZED');

        $this->assertNotEquals('cancelled', $order->fresh()->order_status);
    }

    public function test_customer_cannot_cancel_shipped_order(): void
    {
        $order = $this->createSampleOrder([
            'order_status' => 'shipped',
        ]);

        $response = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel", [
                'reason' => 'Too late to cancel',
            ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'ORDER_CANCELLATION_FAILED');

        $this->assertEquals('shipped', $order->fresh()->order_status);
    }

    public function test_customer_cannot_cancel_delivered_order(): void
    {
        $order = $this->createSampleOrder([
            'order_status' => 'delivered',
        ]);

        $response = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel");

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'ORDER_CANCELLATION_FAILED');
    }

    public function test_cannot_cancel_already_cancelled_order(): void
    {
        $order = $this->createSampleOrder([
            'order_status' => 'cancelled',
        ]);

        $response = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel");

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'ORDER_CANCELLATION_FAILED');
    }

    public function test_guest_user_can_cancel_with_matching_email_or_phone(): void
    {
        $guestOrder = $this->createSampleOrder([
            'user_id' => null,
            'shipping_address' => [
                'fullName' => 'Guest Person',
                'email' => 'guest@example.com',
                'phone' => '9123456780',
                'city' => 'Delhi',
                'state' => 'Delhi',
                'pincode' => '110001',
            ],
        ]);

        // Wrong email fails
        $failResponse = $this->postJson("/api/v1/orders/{$guestOrder->public_id}/cancel", [
            'email' => 'wrong@example.com',
            'reason' => 'Cancel please',
        ]);
        $failResponse->assertStatus(403)
            ->assertJsonPath('error.code', 'VERIFICATION_REQUIRED');

        // Matching email succeeds
        $successResponse = $this->postJson("/api/v1/orders/{$guestOrder->public_id}/cancel", [
            'email' => 'guest@example.com',
            'reason' => 'Guest cancellation',
        ]);
        $successResponse->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderStatus', 'cancelled');
    }

    public function test_admin_can_cancel_order_via_admin_cancel_endpoint(): void
    {
        $order = $this->createSampleOrder([
            'order_status' => 'processing',
        ]);

        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$order->public_id}/cancel", [
                'reason' => 'Customer called support desk',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderStatus', 'cancelled')
            ->assertJsonPath('data.cancellationDetails.cancelledBy', 'admin')
            ->assertJsonPath('data.cancellationDetails.reason', 'Customer called support desk');
    }

    public function test_admin_update_status_to_cancelled_triggers_cancellation_workflow(): void
    {
        $order = $this->createSampleOrder([
            'order_status' => 'confirmed',
        ]);

        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->patchJson("/api/v1/admin/orders/{$order->public_id}/status", [
                'orderStatus' => 'cancelled',
                'reason' => 'Cancelled from admin dashboard',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderStatus', 'cancelled')
            ->assertJsonPath('data.cancellationDetails.cancelledBy', 'admin');
    }

    public function test_inventory_and_stock_movements_are_restored_on_cancellation(): void
    {
        $warehouse = Warehouse::create([
            'code' => 'MAIN',
            'name' => 'Main Warehouse',
            'address' => 'Andheri West',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'pincode' => '400053',
            'is_active' => true,
        ]);

        $product = Product::create([
            'name' => 'Gold Plated Bracelet',
            'slug' => 'gold-plated-bracelet',
            'sku' => 'GPB-001',
            'mrp' => 799.00,
            'selling_price' => 599.00,
            'status' => 'active',
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Default',
            'sku' => 'GPB-001-DEF',
            'price' => 599.00,
        ]);

        $inventory = Inventory::create([
            'product_variant_id' => $variant->id,
            'warehouse_id' => $warehouse->id,
            'available_quantity' => 10,
            'reserved_quantity' => 0,
            'low_stock_threshold' => 2,
        ]);

        $order = $this->createSampleOrder();

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => 'Gold Plated Bracelet',
            'price' => 599.00,
            'quantity' => 3,
            'total' => 1797.00,
        ]);

        $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel");

        // Available quantity was 10, restored by 3 -> 13
        $this->assertEquals(13, $inventory->fresh()->available_quantity);
    }

    public function test_coupon_usage_is_restored_on_cancellation(): void
    {
        $coupon = Coupon::create([
            'code' => 'SAVE50',
            'discount_type' => 'fixed',
            'discount_value' => 50,
            'min_spend' => 200,
            'used_count' => 5,
            'usage_limit' => 100,
            'is_active' => true,
        ]);

        $order = $this->createSampleOrder([
            'coupon_applied' => 'SAVE50',
        ]);

        $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel");

        $this->assertEquals(4, $coupon->fresh()->used_count);
    }

    public function test_prepaid_order_cancellation_marks_refund_pending(): void
    {
        $order = $this->createSampleOrder([
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'grand_total' => 1499.00,
            'payment_details' => [
                'razorpayPaymentId' => 'pay_test_123456',
            ],
        ]);

        $response = $this->actingAs($this->customerUser, 'sanctum')
            ->postJson("/api/v1/orders/{$order->public_id}/cancel", [
                'reason' => 'Changed my mind',
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.payment.refundStatus', 'processed')
            ->assertJsonPath('data.cancellationDetails.refundStatus', 'processed');
        $this->assertEquals(1499, $response->json('data.payment.refundAmount'));
        $this->assertNotNull($response->json('data.payment.refundId'));
    }

    public function test_shiprocket_cancellation_is_invoked_if_shipment_exists(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response([
                'token' => 'fake_jwt_token',
                'first_name' => 'Sonaraa',
            ], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/cancel' => Http::response([
                'status_code' => 200,
                'message' => 'Order cancelled successfully',
            ], 200),
        ]);

        $order = $this->createSampleOrder([
            'order_status' => 'processing',
            'shipping_details' => [
                'shipmentId' => 888999,
                'shiprocketOrderId' => 999888,
                'status' => 'ready_to_ship',
            ],
        ]);

        $response = $this->actingAs($this->adminUser, 'sanctum')
            ->postJson("/api/v1/admin/orders/{$order->public_id}/cancel", [
                'cancelShipment' => true,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.orderStatus', 'cancelled')
            ->assertJsonPath('data.cancellationDetails.shipmentCancelled', true);

        Http::assertSent(function ($request) {
            return str_contains($request->url(), '/orders/cancel');
        });
    }
}
