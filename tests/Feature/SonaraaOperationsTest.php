<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SonaraaOperationsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_test_mock777',
                'entity' => 'order',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payment_links*' => Http::response([
                'id' => 'plink_test_mock777',
                'short_url' => 'https://rzp.io/rzp/mock777',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/*' => Http::response([
                'id' => 'pay_test_123',
                'status' => 'captured',
            ], 200),
        ]);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => 'Classic 18K Gold Solitaire Clover Necklace',
            'slug' => 'classic-18k-gold-solitaire-clover-necklace',
            'sku' => 'SON-NC-001',
            'mrp' => 799,
            'selling_price' => 389,
            'sale_price' => 289,
            'status' => 'active',
            'stock_status' => 'in_stock',
        ]);
    }

    public function test_review_submission_and_admin_moderation(): void
    {
        // 1. Submit review
        $res = $this->postJson("/api/v1/products/{$this->product->public_id}/reviews", [
            'rating' => 5,
            'title' => 'Pure Luxury!',
            'comment' => 'Looks expensive and never tarnishes.',
            'customerName' => 'Ananya S.',
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.isApproved', false);

        $reviewId = $res->json('data.id');

        // 2. Public view should NOT show unapproved review
        $publicRes = $this->getJson("/api/v1/products/{$this->product->public_id}/reviews");
        $publicRes->assertOk()->assertJsonCount(0, 'data');

        // 3. Admin approves review
        $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/reviews/{$reviewId}/approve")
            ->assertOk()
            ->assertJsonPath('data.isApproved', true);

        // 4. Public view now shows the approved review
        $publicAfter = $this->getJson("/api/v1/products/{$this->product->public_id}/reviews");
        $publicAfter->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.customerName', 'Ananya S.');
    }

    public function test_newsletter_subscription(): void
    {
        $res = $this->postJson('/api/v1/newsletter/subscribe', [
            'email' => 'queen@sonaraa.com',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.subscribed', true);

        $this->assertDatabaseHas('newsletters', ['email' => 'queen@sonaraa.com']);
    }

    public function test_shipping_estimate(): void
    {
        $res = $this->getJson('/api/v1/shipping/estimate?pincode=400053&subtotal=527');

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pincode', '400053')
            ->assertJsonPath('data.serviceable', true)
            ->assertJsonPath('data.shippingFee', 0);
    }

    public function test_order_creation_and_payment_confirmation(): void
    {
        Coupon::create([
            'code' => 'PINK10',
            'description' => '10% off',
            'discount_type' => 'percentage',
            'discount_value' => 10,
            'min_order_value' => 100,
            'is_active' => true,
        ]);

        $orderPayload = [
            'items' => [
                [
                    'productId' => $this->product->public_id,
                    'quantity' => 2,
                ]
            ],
            'couponCode' => 'PINK10',
            'shippingAddress' => [
                'fullName' => 'Pooja Verma',
                'phone' => '+91 98200 12345',
                'email' => 'pooja.verma@example.com',
                'addressLine1' => 'B-402, Lotus Grandeur',
                'pincode' => '400053',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
            ],
            'paymentMethod' => 'upi',
            'upiApp' => 'gpay',
            'giftBox' => false,
        ];

        // 1. Create order
        $orderRes = $this->actingAs($this->customer)->postJson('/api/v1/orders', $orderPayload);

        $orderRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.paymentMethod', 'upi')
            ->assertJsonPath('data.paymentStatus', 'pending')
            ->assertJsonPath('data.orderStatus', 'placed')
            ->assertJsonPath('data.couponApplied', 'PINK10');

        $orderId = $orderRes->json('data.id');
        $razorpayOrderId = $orderRes->json('data.payment.razorpayOrderId');

        // 2. Confirm payment
        $confirmRes = $this->postJson("/api/v1/orders/{$orderId}/confirm-payment", [
            'razorpayPaymentId' => 'pay_test_123',
            'razorpayOrderId' => $razorpayOrderId,
            'razorpaySignature' => 'test_signature_xyz',
        ]);

        $confirmRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.paymentStatus', 'paid')
            ->assertJsonPath('data.orderStatus', 'confirmed');

        // 3. Track order
        $this->getJson("/api/v1/orders/{$orderId}")
            ->assertOk()
            ->assertJsonPath('data.paymentStatus', 'paid');

        // 4. Customer order history
        $this->actingAs($this->customer)
            ->getJson('/api/v1/account/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_cod_order_creation(): void
    {
        $res = $this->postJson('/api/v1/orders', [
            'items' => [
                ['productId' => $this->product->public_id, 'quantity' => 1]
            ],
            'shippingAddress' => [
                'fullName' => 'Rahul Sharma',
                'phone' => '+91 98765 00000',
                'email' => 'rahul@example.com',
                'addressLine1' => 'Flat 101, City View',
                'pincode' => '110001',
                'city' => 'New Delhi',
                'state' => 'Delhi',
            ],
            'paymentMethod' => 'cod',
            'giftBox' => true,
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.paymentMethod', 'cod')
            ->assertJsonPath('data.paymentStatus', 'pending')
            ->assertJsonPath('data.orderStatus', 'confirmed');
    }

    public function test_cart_and_wishlist_sync(): void
    {
        // Cart sync
        $cartRes = $this->actingAs($this->customer)->putJson('/api/v1/cart', [
            'items' => [
                ['productId' => $this->product->public_id, 'quantity' => 2]
            ],
        ]);

        $cartRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.items.0.quantity', 2)
            ->assertJsonPath('data.subtotal', 578);

        $this->actingAs($this->customer)->getJson('/api/v1/cart')
            ->assertOk()
            ->assertJsonPath('data.subtotal', 578);

        // Wishlist sync
        $wishRes = $this->actingAs($this->customer)->putJson('/api/v1/wishlist', [
            'productIds' => [$this->product->public_id],
        ]);

        $wishRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.productIds.0', $this->product->public_id);

        $this->actingAs($this->customer)->getJson('/api/v1/wishlist')
            ->assertOk()
            ->assertJsonPath('data.productIds.0', $this->product->public_id);
    }

    public function test_admin_order_status_update(): void
    {
        $order = Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customer->id,
            'subtotal' => 289,
            'grand_total' => 338,
            'shipping_address' => ['fullName' => 'Test'],
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'confirmed',
        ]);

        $res = $this->actingAs($this->admin)->patchJson("/api/v1/admin/orders/{$order->public_id}/status", [
            'orderStatus' => 'shipped',
            'trackingNumber' => 'DTDC-99214488',
            'paymentStatus' => 'paid',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderStatus', 'shipped')
            ->assertJsonPath('data.trackingNumber', 'DTDC-99214488')
            ->assertJsonPath('data.paymentStatus', 'paid');
    }

    public function test_admin_media_upload(): void
    {
        Storage::fake('public');

        $file = UploadedFile::fake()->image('necklace.jpg', 600, 600);

        $res = $this->actingAs($this->admin)->postJson('/api/v1/admin/media/upload', [
            'file' => $file,
            'folder' => 'products',
        ]);

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => ['url', 'width', 'height', 'mimeType']
            ]);
    }

    public function test_admin_analytics_overview(): void
    {
        Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customer->id,
            'subtotal' => 1000,
            'grand_total' => 1000,
            'shipping_address' => ['fullName' => 'Customer'],
            'payment_method' => 'upi',
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        $res = $this->actingAs($this->admin)->getJson('/api/v1/admin/analytics/overview');

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'totalRevenue',
                    'totalOrders',
                    'totalProducts',
                    'activeProducts',
                    'activeCampaigns',
                    'lowStockCount',
                    'pendingReviews',
                    'revenueByDay',
                    'topProducts',
                ]
            ]);
    }
}
