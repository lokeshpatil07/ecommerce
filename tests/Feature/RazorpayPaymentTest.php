<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RazorpayPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected User $customer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_test_mock12345',
                'entity' => 'order',
                'amount' => 399900,
                'currency' => 'INR',
                'receipt' => 'SON-TEST',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payment_links*' => Http::response([
                'id' => 'plink_test_mock12345',
                'short_url' => 'https://rzp.io/rzp/mock12345',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/*' => Http::response([
                'id' => 'pay_test_abc123',
                'entity' => 'payment',
                'amount' => 399900,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'card',
            ], 200),
        ]);

        $this->customer = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'Bangles',
            'slug' => 'bangles',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => 'Royal Heritage Bangle',
            'slug' => 'royal-heritage-bangle',
            'sku' => 'RHB-001',
            'status' => 'active',
            'mrp' => 5000,
            'selling_price' => 3999,
            'stock_status' => 'in_stock',
        ]);
        $this->product->categories()->attach($category->id);
    }

    public function test_prepaid_order_creation_returns_razorpay_payment_details(): void
    {
        $payload = [
            'items' => [
                ['productId' => $this->product->public_id, 'quantity' => 1],
            ],
            'shippingAddress' => [
                'fullName' => 'Ananya Sharma',
                'phone' => '9876543210',
                'email' => 'ananya@example.com',
                'addressLine1' => 'Flat 402, Lotus Towers',
                'pincode' => '400053',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
            ],
            'paymentMethod' => 'razorpay',
        ];

        $response = $this->actingAs($this->customer)->postJson('/api/v1/orders', $payload);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.paymentStatus', 'pending')
            ->assertJsonPath('data.orderStatus', 'placed')
            ->assertJsonPath('data.payment.provider', 'razorpay')
            ->assertJsonStructure([
                'data' => [
                    'id',
                    'orderNumber',
                    'grandTotal',
                    'payment' => [
                        'provider',
                        'razorpayOrderId',
                        'amountPaise',
                        'currency',
                    ],
                ],
            ]);

        $this->assertDatabaseHas('orders', [
            'public_id' => $response->json('data.id'),
            'payment_status' => 'pending',
            'payment_method' => 'razorpay',
        ]);
    }

    public function test_confirm_payment_updates_order_status_to_paid(): void
    {
        $order = Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customer->id,
            'subtotal' => 3999,
            'grand_total' => 3999,
            'shipping_address' => [
                'fullName' => 'Ananya Sharma',
                'phone' => '9876543210',
                'email' => 'ananya@example.com',
                'addressLine1' => 'Flat 402',
                'pincode' => '400053',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
            ],
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_details' => [
                'provider' => 'razorpay',
                'razorpayOrderId' => 'order_test_99999',
                'amountPaise' => 399900,
                'currency' => 'INR',
            ],
        ]);

        $response = $this->actingAs($this->customer)->postJson("/api/v1/orders/{$order->public_id}/confirm-payment", [
            'razorpayPaymentId' => 'pay_test_abc123',
            'razorpayOrderId' => 'order_test_99999',
            'razorpaySignature' => 'mock_signature_for_test',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.paymentStatus', 'paid')
            ->assertJsonPath('data.orderStatus', 'confirmed');

        $this->assertEquals('paid', $order->fresh()->payment_status);
        $this->assertEquals('confirmed', $order->fresh()->order_status);
        $this->assertEquals('pay_test_abc123', $order->fresh()->payment_details['razorpayPaymentId']);
    }

    public function test_confirm_payment_verifies_cryptographic_signature_when_configured(): void
    {
        Config::set('services.razorpay.key_id', 'rzp_test_validkey');
        Config::set('services.razorpay.key_secret', 'secret123456');

        $order = Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customer->id,
            'subtotal' => 2000,
            'grand_total' => 2000,
            'shipping_address' => ['fullName' => 'Test Customer'],
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_details' => [
                'razorpayOrderId' => 'order_live_123',
            ],
        ]);

        // 1. Invalid signature should be rejected with 422
        $badResponse = $this->postJson("/api/v1/orders/{$order->public_id}/confirm-payment", [
            'razorpayPaymentId' => 'pay_123456',
            'razorpayOrderId' => 'order_live_123',
            'razorpaySignature' => 'fake_tampered_signature',
        ]);

        $badResponse->assertStatus(422)
            ->assertJsonPath('error.code', 'PAYMENT_SIGNATURE_INVALID');

        // 2. Correct HMAC signature should pass (fake gateway payment matching 2000 INR = 200000 paise)
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_123456' => Http::response([
                'id' => 'pay_123456',
                'entity' => 'payment',
                'amount' => 200000,
                'currency' => 'INR',
                'order_id' => 'order_live_123',
                'status' => 'captured',
                'method' => 'card',
            ], 200),
        ]);

        $validSignature = hash_hmac('sha256', 'order_live_123|pay_123456', 'secret123456');

        $goodResponse = $this->postJson("/api/v1/orders/{$order->public_id}/confirm-payment", [
            'razorpayPaymentId' => 'pay_123456',
            'razorpayOrderId' => 'order_live_123',
            'razorpaySignature' => $validSignature,
        ]);

        $goodResponse->assertOk()
            ->assertJsonPath('data.paymentStatus', 'paid');
    }

    public function test_razorpay_webhook_marks_order_as_paid(): void
    {
        $order = Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customer->id,
            'subtotal' => 1500,
            'grand_total' => 1500,
            'shipping_address' => ['fullName' => 'Webhook User'],
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_details' => [
                'razorpayOrderId' => 'order_webhook_777',
            ],
        ]);

        $payload = [
            'event' => 'payment.captured',
            'payload' => [
                'payment' => [
                    'entity' => [
                        'id' => 'pay_webhook_abc',
                        'order_id' => 'order_webhook_777',
                        'status' => 'captured',
                        'amount' => 150000,
                    ],
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/webhooks/razorpay', $payload);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEquals('paid', $order->fresh()->payment_status);
        $this->assertEquals('confirmed', $order->fresh()->order_status);
        $this->assertEquals('pay_webhook_abc', $order->fresh()->payment_details['razorpayPaymentId']);
    }

    public function test_razorpay_payment_link_callback_confirms_order(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([
            'https://api.razorpay.com/v1/payments/pay_hosted_123' => Http::response([
                'id' => 'pay_hosted_123',
                'entity' => 'payment',
                'amount' => 99900,
                'currency' => 'INR',
                'status' => 'captured',
                'method' => 'upi',
            ], 200),
        ]);

        $order = Order::create([
            'order_number' => 'SON-TEST-LINK',
            'user_id' => $this->customer->id,
            'subtotal' => 999,
            'grand_total' => 999,
            'shipping_address' => ['fullName' => 'Hosted Checkout User'],
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_details' => [
                'paymentLinkId' => 'plink_test_999',
            ],
        ]);

        $response = $this->get('/api/v1/orders/razorpay/callback?' . http_build_query([
            'razorpay_payment_id' => 'pay_hosted_123',
            'razorpay_payment_link_id' => 'plink_test_999',
            'razorpay_payment_link_reference_id' => 'SON-TEST-LINK',
            'razorpay_payment_link_status' => 'paid',
            'razorpay_signature' => 'mock_signature',
        ]));

        $response->assertRedirect('/order-confirmation?orderNumber=SON-TEST-LINK&status=success');

        $this->assertEquals('paid', $order->fresh()->payment_status);
        $this->assertEquals('confirmed', $order->fresh()->order_status);
        $this->assertEquals('pay_hosted_123', $order->fresh()->payment_details['razorpayPaymentId']);
    }

    public function test_razorpay_webhook_supports_payment_link_paid_event(): void
    {
        $order = Order::create([
            'order_number' => 'SON-TEST-PLINK-WH',
            'user_id' => $this->customer->id,
            'subtotal' => 799,
            'grand_total' => 799,
            'shipping_address' => ['fullName' => 'PLink Webhook User'],
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_details' => [
                'paymentLinkId' => 'plink_wh_555',
            ],
        ]);

        $payload = [
            'event' => 'payment_link.paid',
            'payload' => [
                'payment_link' => [
                    'entity' => [
                        'id' => 'plink_wh_555',
                        'reference_id' => 'SON-TEST-PLINK-WH',
                        'status' => 'paid',
                    ],
                ],
                'payment' => [
                    'entity' => [
                        'id' => 'pay_wh_link_777',
                        'status' => 'captured',
                        'amount' => 79900,
                    ],
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/webhooks/razorpay', $payload);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEquals('paid', $order->fresh()->payment_status);
        $this->assertEquals('confirmed', $order->fresh()->order_status);
        $this->assertEquals('pay_wh_link_777', $order->fresh()->payment_details['razorpayPaymentId']);
    }
}
