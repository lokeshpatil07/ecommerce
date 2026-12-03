<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\Shipping\ShiprocketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ShiprocketShippingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customerA;
    private User $customerB;
    private Product $product;
    private Order $prepaidOrder;
    private Order $codOrder;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('cache.default', 'array');
        Config::set('session.driver', 'array');
        Config::set('services.shiprocket.email', 'shipping@sonaraa.com');
        Config::set('services.shiprocket.password', 'ValidShiprocketPassword123!');
        Config::set('services.shiprocket.base_url', 'https://apiv2.shiprocket.in/v1/external');
        Config::set('services.shiprocket.pickup_location', 'SonaraaKharadi');
        Config::set('services.shiprocket.pickup_pincode', '411014');
        Config::set('services.shiprocket.webhook_token', 'shiprocket_secret_api_key_456');

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->customerA = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'email' => 'customerA@example.com',
        ]);

        $this->customerB = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
            'email' => 'customerB@example.com',
        ]);

        $this->product = Product::create([
            'name' => '18K Gold Solitaire Ring',
            'slug' => '18k-gold-solitaire-ring',
            'sku' => 'SON-RNG-001',
            'mrp' => 699,
            'selling_price' => 599,
            'status' => 'active',
        ]);

        $this->prepaidOrder = Order::create([
            'order_number' => 'SON-100001',
            'user_id' => $this->customerA->id,
            'subtotal' => 599,
            'discount_total' => 0,
            'shipping_fee' => 0,
            'grand_total' => 599,
            'shipping_address' => [
                'fullName' => 'Ananya Sharma',
                'phone' => '9876543210',
                'email' => 'customerA@example.com',
                'addressLine1' => 'Flat 201, Green Acres',
                'addressLine2' => 'Kharadi',
                'pincode' => '411014',
                'city' => 'Pune',
                'state' => 'Maharashtra',
            ],
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'placed',
        ]);

        $this->prepaidOrder->items()->create([
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'price' => 599,
            'quantity' => 1,
            'total' => 599,
        ]);

        $this->codOrder = Order::create([
            'order_number' => 'SON-100002',
            'user_id' => $this->customerA->id,
            'subtotal' => 599,
            'discount_total' => 0,
            'shipping_fee' => 0,
            'grand_total' => 599,
            'shipping_address' => [
                'fullName' => 'Ananya Sharma',
                'phone' => '9876543210',
                'email' => 'customerA@example.com',
                'addressLine1' => 'Flat 201, Green Acres',
                'pincode' => '411014',
                'city' => 'Pune',
                'state' => 'Maharashtra',
            ],
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'order_status' => 'confirmed',
        ]);

        $this->codOrder->items()->create([
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'price' => 599,
            'quantity' => 1,
            'total' => 599,
        ]);
    }

    // 1. Shiprocket authentication succeeds
    public function test_01_shiprocket_authentication_succeeds(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response([
                'token' => 'jwt_token_auth_success',
            ], 200),
        ]);

        $shiprocket = new ShiprocketService();
        $token = $shiprocket->getToken();

        $this->assertEquals('jwt_token_auth_success', $token);
        $this->assertEquals('jwt_token_auth_success', Cache::get('shiprocket_jwt_token'));
    }

    // 2. Shiprocket authentication fails
    public function test_02_shiprocket_authentication_fails(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response([
                'message' => 'Invalid email or password.',
            ], 401),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Shiprocket authentication failed');

        $shiprocket = new ShiprocketService();
        $shiprocket->getToken();
    }

    // 3. Serviceability succeeds
    public function test_03_serviceability_succeeds(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/serviceability/*' => Http::response([
                'status' => 200,
                'data' => [
                    'available_courier_companies' => [
                        [
                            'courier_company_id' => 10,
                            'courier_name' => 'Delhivery Surface',
                            'rate' => 45.0,
                            'etd' => '2026-11-20',
                            'estimated_delivery_days' => 3,
                            'rating' => 4.5,
                            'cod' => 1,
                        ],
                        [
                            'courier_company_id' => 24,
                            'courier_name' => 'Bluedart Air',
                            'rate' => 70.0,
                            'etd' => '2026-11-19',
                            'estimated_delivery_days' => 2,
                            'rating' => 4.8,
                            'cod' => 1,
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/shipping/serviceability?pincode=411014');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.serviceable', true)
            ->assertJsonPath('data.cheapestCourier.courierName', 'Delhivery Surface')
            ->assertJsonPath('data.recommendedCourier.courierName', 'Bluedart Air');
    }

    // 4. Serviceability fails
    public function test_04_serviceability_fails(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/serviceability/*' => Http::response([
                'status' => 200,
                'data' => [
                    'available_courier_companies' => [],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/shipping/serviceability?pincode=999999');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.serviceable', false);
    }

    // 5. Prepaid shipment is blocked when payment is pending
    public function test_05_prepaid_shipment_is_blocked_when_payment_is_pending(): void
    {
        $this->assertEquals('pending', $this->prepaidOrder->payment_status);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->prepaidOrder->public_id}/shipment");

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'PREPAID_PAYMENT_PENDING');
    }

    // 6. Prepaid shipment succeeds after verified payment
    public function test_06_prepaid_shipment_succeeds_after_verified_payment(): void
    {
        $this->prepaidOrder->update([
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 9001,
                'shipment_id' => 8001,
                'status' => 'NEW',
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->prepaidOrder->public_id}/shipment");

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.shiprocketOrderId', 9001)
            ->assertJsonPath('data.shipmentId', 8001)
            ->assertJsonPath('data.status', 'ready_to_ship');

        $this->prepaidOrder->refresh();
        $this->assertEquals(8001, $this->prepaidOrder->shipping_details['shipmentId']);
        $this->assertEquals('ready_to_ship', $this->prepaidOrder->shipping_details['status']);
        $this->assertEquals('confirmed', $this->prepaidOrder->order_status);
    }

    // 7. COD shipment succeeds without prior payment
    public function test_07_cod_shipment_succeeds(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc' => function ($request) {
                $body = json_decode($request->body(), true);
                $this->assertEquals('COD', $body['payment_method']);
                $this->assertEquals(599, $body['sub_total']);
                $this->assertEquals('SonaraaKharadi', $body['pickup_location']);

                return Http::response([
                    'order_id' => 9002,
                    'shipment_id' => 8002,
                    'status' => 'NEW',
                ], 200);
            },
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment");

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.shipmentId', 8002);
    }

    // 8. Duplicate shipment creation is prevented
    public function test_08_duplicate_shipment_creation_is_prevented(): void
    {
        $this->codOrder->update([
            'shipping_details' => [
                'shipmentId' => 8002,
                'shiprocketOrderId' => 9002,
                'status' => 'ready_to_ship',
            ],
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment");

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'SHIPMENT_ALREADY_EXISTS');
    }

    // 9. AWB generation works and maintains separate statuses
    public function test_09_awb_generation_works(): void
    {
        $this->codOrder->update([
            'shipping_details' => [
                'shipmentId' => 8002,
                'shiprocketOrderId' => 9002,
                'status' => 'ready_to_ship',
            ],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/assign/awb' => Http::response([
                'response' => [
                    'data' => [
                        'awb_code' => 'DELHIVERY_SON_9988',
                        'courier_name' => 'Delhivery Express',
                        'courier_company_id' => 10,
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment/awb", [
                'courierId' => 10,
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.awbCode', 'DELHIVERY_SON_9988');

        $this->codOrder->refresh();
        $this->assertEquals('DELHIVERY_SON_9988', $this->codOrder->tracking_number);
        $this->assertEquals('awb_generated', $this->codOrder->shipping_details['status']);
        // Crucial: Generating AWB does not prematurely mark order as shipped
        $this->assertNotEquals('shipped', $this->codOrder->order_status);
    }

    // 10. Pickup scheduling works
    public function test_10_pickup_scheduling_works(): void
    {
        $this->codOrder->update([
            'shipping_details' => [
                'shipmentId' => 8002,
                'status' => 'awb_generated',
            ],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/generate/pickup' => Http::response([
                'response' => [
                    'pickup_scheduled_date' => '2026-11-18',
                    'pickup_token_number' => 'TOKEN_12345',
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment/pickup");

        $response->assertOk()
            ->assertJsonPath('data.pickupScheduledDate', '2026-11-18')
            ->assertJsonPath('data.pickupToken', 'TOKEN_12345');

        $this->codOrder->refresh();
        $this->assertEquals('pickup_scheduled', $this->codOrder->shipping_details['status']);
    }

    // 11. Label generation works
    public function test_11_label_generation_works(): void
    {
        $this->codOrder->update([
            'shipping_details' => [
                'shipmentId' => 8002,
            ],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/generate/label' => Http::response([
                'label_url' => 'https://shiprocket-labels.s3.amazonaws.com/sonaraa_label_8002.pdf',
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment/label");

        $response->assertOk()
            ->assertJsonPath('data.labelUrl', 'https://shiprocket-labels.s3.amazonaws.com/sonaraa_label_8002.pdf');

        $this->codOrder->refresh();
        $this->assertEquals('https://shiprocket-labels.s3.amazonaws.com/sonaraa_label_8002.pdf', $this->codOrder->shipping_details['labelUrl']);
    }

    // 12. Manifest generation works
    public function test_12_manifest_generation_works(): void
    {
        $this->codOrder->update([
            'shipping_details' => [
                'shipmentId' => 8002,
            ],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/manifests/generate' => Http::response([
                'manifest_url' => 'https://shiprocket-labels.s3.amazonaws.com/sonaraa_manifest_8002.pdf',
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment/manifest");

        $response->assertOk()
            ->assertJsonPath('data.manifestUrl', 'https://shiprocket-labels.s3.amazonaws.com/sonaraa_manifest_8002.pdf');

        $this->codOrder->refresh();
        $this->assertEquals('https://shiprocket-labels.s3.amazonaws.com/sonaraa_manifest_8002.pdf', $this->codOrder->shipping_details['manifestUrl']);
    }

    // 13. Tracking works
    public function test_13_tracking_works(): void
    {
        $this->codOrder->update([
            'tracking_number' => 'AWB_TRACK_123',
            'shipping_details' => [
                'shipmentId' => 8002,
                'awbCode' => 'AWB_TRACK_123',
            ],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/track/awb/AWB_TRACK_123' => Http::response([
                'tracking_data' => [
                    'track_status' => 1,
                    'shipment_track' => [
                        [
                            'current_status' => 'IN_TRANSIT',
                            'courier_name' => 'Delhivery',
                            'edd' => '2026-11-20',
                        ],
                    ],
                    'shipment_track_activities' => [
                        [
                            'activity' => 'Parcel left origin hub',
                            'location' => 'Pune Hub',
                            'date' => '2026-11-17 18:00',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment/track");

        $response->assertOk()
            ->assertJsonPath('data.awbCode', 'AWB_TRACK_123')
            ->assertJsonPath('data.currentStatus', 'IN_TRANSIT')
            ->assertJsonCount(1, 'data.scans');
    }

    // 14. Cancellation works
    public function test_14_cancellation_works(): void
    {
        $this->codOrder->update([
            'shipping_details' => [
                'shiprocketOrderId' => 9002,
                'shipmentId' => 8002,
                'status' => 'ready_to_ship',
            ],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/cancel' => Http::response([
                'message' => 'Order canceled successfully.',
            ], 200),
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment/cancel");

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->codOrder->refresh();
        $this->assertEquals('cancelled', $this->codOrder->order_status);
        $this->assertEquals('cancelled', $this->codOrder->shipping_details['status']);
    }

    // 15. Invalid webhook token is rejected
    public function test_15_invalid_webhook_token_is_rejected(): void
    {
        $payload = [
            'order_id' => $this->codOrder->order_number,
            'current_status' => 'DELIVERED',
        ];

        // 1. Missing header
        $resMissing = $this->postJson('/api/v1/webhooks/delivery-status', $payload);
        $resMissing->assertStatus(401)
            ->assertJsonPath('error.code', 'UNAUTHORIZED_WEBHOOK');

        // 2. Token in body (must be rejected)
        $resBodyToken = $this->postJson('/api/v1/webhooks/delivery-status', array_merge($payload, ['token' => 'shiprocket_secret_api_key_456']));
        $resBodyToken->assertStatus(401);

        // 3. Incorrect token in x-api-key header
        $resWrongToken = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'x-api-key' => 'wrong_token',
        ]);
        $resWrongToken->assertStatus(401);
    }

    // 16. Valid webhook updates tracking and marks order delivered
    public function test_16_valid_webhook_updates_tracking(): void
    {
        $this->codOrder->update([
            'order_status' => 'shipped',
            'payment_status' => 'pending',
            'tracking_number' => 'AWB_WEBHOOK_777',
        ]);

        $payload = [
            'order_id' => $this->codOrder->order_number,
            'awb' => 'AWB_WEBHOOK_777',
            'current_status' => 'DELIVERED',
            'event_id' => 'EVT_UNIQUE_001',
        ];

        $response = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'x-api-key' => 'shiprocket_secret_api_key_456',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderStatus', 'delivered');

        $this->codOrder->refresh();
        $this->assertEquals('delivered', $this->codOrder->order_status);
        // COD order should transition to paid upon delivery
        $this->assertEquals('paid', $this->codOrder->payment_status);
        $this->assertEquals('delivered', $this->codOrder->shipping_details['status']);
    }

    // 17. Duplicate webhook events do not cause duplicate processing
    public function test_17_duplicate_webhook_events_do_not_cause_duplicate_processing(): void
    {
        $payload = [
            'order_id' => $this->codOrder->order_number,
            'awb' => 'AWB_WEBHOOK_777',
            'current_status' => 'DELIVERED',
            'event_id' => 'EVT_DUPLICATE_999',
        ];

        // First execution
        $first = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'x-api-key' => 'shiprocket_secret_api_key_456',
        ]);
        $first->assertOk()->assertJsonPath('data.duplicate', false);

        // Duplicate delivery
        $second = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'x-api-key' => 'shiprocket_secret_api_key_456',
        ]);
        $second->assertOk()->assertJsonPath('data.duplicate', true);
    }

    // 18. Customers cannot access other customers' orders
    public function test_18_customers_cannot_access_other_customers_orders(): void
    {
        // Customer B tries to view Customer A's order tracking
        Sanctum::actingAs($this->customerB);
        $forbiddenRes = $this->getJson("/api/v1/orders/{$this->prepaidOrder->order_number}/track");

        $forbiddenRes->assertStatus(403)
            ->assertJsonPath('error.code', 'FORBIDDEN');

        // Customer A (owner) can view
        Sanctum::actingAs($this->customerA);
        $ownerRes = $this->getJson("/api/v1/orders/{$this->prepaidOrder->order_number}/track");

        $ownerRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.orderNumber', $this->prepaidOrder->order_number);

        // Guest with wrong email is rejected
        app('auth')->forgetGuards();
        $guestWrong = $this->getJson("/api/v1/orders/{$this->prepaidOrder->order_number}/track?email=wrong@email.com");
        $guestWrong->assertStatus(403);

        // Guest with correct email succeeds
        $guestCorrect = $this->getJson("/api/v1/orders/{$this->prepaidOrder->order_number}/track?email=customerA@example.com");
        $guestCorrect->assertOk();
    }

    // 19. Admin authorization is enforced
    public function test_19_admin_authorization_is_enforced(): void
    {
        // 1. Unauthenticated guest
        $guest = $this->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment");
        $guest->assertStatus(401);

        // 2. Customer user (forbidden from admin shipping endpoints)
        $customer = $this->actingAs($this->customerA)
            ->postJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment");
        $customer->assertStatus(403);
    }

    // 20. Official Shiprocket sample payload compatibility verification
    public function test_20_shiprocket_official_sample_payload_is_compatible(): void
    {
        $this->codOrder->update([
            'order_status' => 'shipped',
            'payment_status' => 'pending',
            'tracking_number' => '59629792084',
            'shipping_details' => [
                'shiprocketOrderId' => 13905312,
                'awbCode' => '59629792084',
                'status' => 'in_transit',
            ],
        ]);

        $payload = [
            'awb' => 59629792084,
            'current_status' => 'Delivered',
            'order_id' => '13905312',
            'current_timestamp' => '2021-07-02 16:41:59',
            'etd' => '2021-07-02 16:41:59',
            'current_status_id' => 7,
            'shipment_status' => 'Delivered',
            'shipment_status_id' => 7,
            'channel_order_id' => 'enter your channel order id',
            'channel' => 'enter your channel name',
            'courier_name' => 'enter courier_name',
            'scans' => [
                [
                    'date' => '2019-06-25 12:08:00',
                    'activity' => 'SHIPMENT DELIVERED',
                    'location' => 'PATIALA',
                ],
                [
                    'date' => '2019-06-25 10:18:00',
                    'activity' => 'SHIPMENT OUT FOR DELIVERY',
                    'location' => 'PATIALA',
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'x-api-key' => 'shiprocket_secret_api_key_456',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.handled', true)
            ->assertJsonPath('data.orderStatus', 'delivered')
            ->assertJsonPath('data.shippingStatus', 'delivered');

        $this->codOrder->refresh();
        $this->assertEquals('delivered', $this->codOrder->order_status);
        $this->assertEquals('paid', $this->codOrder->payment_status);
        $this->assertEquals('delivered', $this->codOrder->shipping_details['status']);
        $this->assertEquals('2021-07-02 16:41:59', $this->codOrder->shipping_details['expectedDeliveryDate']);
        $this->assertCount(2, $this->codOrder->shipping_details['scans']);

        // Duplicate delivery check for same payload
        $duplicateRes = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'x-api-key' => 'shiprocket_secret_api_key_456',
        ]);
        $duplicateRes->assertOk()->assertJsonPath('data.duplicate', true);
    }

    // 21. Authorization header authentication (raw and Bearer)
    public function test_21_shiprocket_authorization_header_webhook_auth(): void
    {
        $payload = [
            'order_id' => $this->prepaidOrder->order_number,
            'awb' => 'AWB_AUTH_HDR_123',
            'current_status' => 'IN_TRANSIT',
            'event_id' => 'EVT_AUTH_HDR_01',
        ];

        // 1. Raw Authorization header matching configured key
        $resRaw = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'Authorization' => 'shiprocket_secret_api_key_456',
        ]);
        $resRaw->assertOk()->assertJsonPath('success', true);

        // 2. Bearer Authorization header
        $payload['event_id'] = 'EVT_AUTH_HDR_02';
        $resBearer = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'Authorization' => 'Bearer shiprocket_secret_api_key_456',
        ]);
        $resBearer->assertOk()->assertJsonPath('success', true);

        // 3. Wrong Authorization header is rejected
        $payload['event_id'] = 'EVT_AUTH_HDR_03';
        $resWrong = $this->postJson('/api/v1/webhooks/delivery-status', $payload, [
            'Authorization' => 'wrong_token',
        ]);
        $resWrong->assertStatus(401);
    }

    // 22. Auto create shipment on payment confirmation when SHIPROCKET_AUTO_CREATE_SHIPMENT is enabled
    public function test_22_auto_create_shipment_when_enabled(): void
    {
        Config::set('services.shiprocket.auto_create_shipment', true);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response([
                'token' => 'fake_jwt_token',
                'first_name' => 'Sonaraa',
            ], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 991122,
                'shipment_id' => 881122,
                'status' => 'NEW',
                'status_code' => 1,
            ], 200),
            'https://api.razorpay.com/v1/*' => Http::response([
                'id' => 'pay_test_auto_ship',
                'status' => 'captured',
            ], 200),
        ]);

        $order = Order::create([
            'order_number' => Order::generateOrderNumber(),
            'user_id' => $this->customerA->id,
            'subtotal' => 2999,
            'grand_total' => 2999,
            'shipping_address' => [
                'fullName' => 'Auto Ship User',
                'phone' => '9876543210',
                'email' => 'autoship@example.com',
                'addressLine1' => 'Flat 101',
                'pincode' => '400053',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
            ],
            'payment_method' => 'razorpay',
            'payment_status' => 'pending',
            'order_status' => 'placed',
            'payment_details' => [
                'razorpayOrderId' => 'order_auto_ship_99',
            ],
        ]);

        $order->items()->create([
            'product_id' => $this->product->id,
            'product_name' => $this->product->name,
            'price' => 2999,
            'quantity' => 1,
            'total' => 2999,
        ]);

        $response = $this->postJson("/api/v1/orders/{$order->public_id}/confirm-payment", [
            'razorpayPaymentId' => 'pay_test_auto_ship',
            'razorpayOrderId' => 'order_auto_ship_99',
            'razorpaySignature' => 'test_signature_valid',
        ]);

        $response->assertOk();
        $order->refresh();

        $this->assertEquals('paid', $order->payment_status);
        $this->assertEquals('confirmed', $order->order_status);
        $this->assertNotNull($order->shipping_details);
        $this->assertEquals(991122, $order->shipping_details['shiprocketOrderId']);
        $this->assertEquals(881122, $order->shipping_details['shipmentId']);
    }

    // 23. Shiprocket payload uses items subtotal so invoice does not double-count shipping charges
    public function test_23_shiprocket_payload_subtotal_does_not_double_count_shipping_fee(): void
    {
        $capturedPayload = null;

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc' => function ($request) use (&$capturedPayload) {
                $capturedPayload = json_decode($request->body(), true);
                return Http::response([
                    'order_id' => 954961,
                    'shipment_id' => 854961,
                    'status' => 'NEW',
                ], 200);
            },
        ]);

        $order = Order::create([
            'order_number' => 'SON-954961',
            'user_id' => $this->customerA->id,
            'subtotal' => 279,
            'discount_total' => 0,
            'shipping_fee' => 49,
            'grand_total' => 328,
            'shipping_address' => [
                'fullName' => 'Lokesh Patil',
                'phone' => '9172879403',
                'email' => 'lokesh@example.com',
                'addressLine1' => 'Nyati Enthral, Kharadi',
                'pincode' => '411014',
                'city' => 'Pune',
                'state' => 'Maharashtra',
            ],
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'order_status' => 'confirmed',
        ]);

        $order->items()->create([
            'product_id' => $this->product->id,
            'product_name' => 'Clover Mother of Pearl Pendant Necklace 18K Yellow Gold',
            'price' => 279,
            'quantity' => 1,
            'total' => 279,
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/orders/{$order->public_id}/shipment");

        $response->assertStatus(201);
        $this->assertNotNull($capturedPayload);

        // Subtotal must be 279 (items subtotal), NOT 328 (grand total)
        $this->assertEquals(279, $capturedPayload['sub_total']);
        $this->assertEquals(49, $capturedPayload['shipping_charges']);

        // When Shiprocket calculates: sub_total (279) + shipping_charges (49) = 328 (Net Total matches customer payment!)
        $expectedNetTotal = $capturedPayload['sub_total'] + $capturedPayload['shipping_charges'] - $capturedPayload['total_discount'] + $capturedPayload['giftwrap_charges'];
        $this->assertEquals(328, $expectedNetTotal);
    }

    // 24. Shiprocket live postcode details lookup
    public function test_24_shiprocket_live_postcode_lookup(): void
    {
        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/open/postcode/details*' => Http::response([
                'success' => true,
                'postcode_details' => [
                    'postcode' => '425001',
                    'city' => 'Jalgaon',
                    'state' => 'Maharashtra',
                    'country' => 'India',
                ],
            ], 200),
        ]);

        $shiprocket = app(\App\Services\Shipping\ShiprocketService::class);
        $details = $shiprocket->getPostcodeDetails('425001');

        $this->assertNotNull($details);
        $this->assertEquals('Jalgaon', $details['city']);
        $this->assertEquals('Maharashtra', $details['state']);
    }

    // 25. Tracking lookup automatically syncs order_status and shipping_details
    public function test_25_tracking_endpoint_syncs_order_status_automatically(): void
    {
        $this->codOrder->update([
            'order_status' => 'confirmed',
            'tracking_number' => '80204440304',
            'shipping_details' => [
                'shipmentId' => 8002,
                'awbCode' => '80204440304',
                'status' => 'pickup_scheduled',
            ],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/track/awb/80204440304' => Http::response([
                'tracking_data' => [
                    'track_status' => 1,
                    'shipment_track' => [
                        [
                            'current_status' => 'IN TRANSIT',
                            'courier_name' => 'Blue Dart Air',
                            'edd' => '2026-12-01',
                        ],
                    ],
                    'shipment_track_activities' => [
                        ['activity' => 'In transit', 'location' => 'Mumbai Hub', 'date' => '2026-11-30 10:00'],
                    ],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($this->admin, 'sanctum')
            ->getJson("/api/v1/admin/orders/{$this->codOrder->public_id}/shipment/track");

        $res->assertOk()
            ->assertJsonPath('data.synced', true)
            ->assertJsonPath('data.orderStatus', 'shipped')
            ->assertJsonPath('data.shippingStatus', 'in_transit');

        $fresh = $this->codOrder->fresh();
        $this->assertEquals('shipped', $fresh->order_status);
        $this->assertEquals('in_transit', $fresh->shipping_details['status']);
    }

    // 26. Single & bulk sync endpoints update delivered COD orders to delivered + paid
    public function test_26_admin_sync_endpoints_update_delivered_cod_order_and_bulk_sync(): void
    {
        $this->codOrder->update([
            'order_status' => 'confirmed',
            'payment_status' => 'pending',
            'tracking_number' => '80204397405',
            'shipping_details' => ['awbCode' => '80204397405', 'status' => 'pickup_scheduled'],
        ]);

        // Order with non-AWB string ("Blue Dart Express") should be skipped safely in bulk sync
        $this->prepaidOrder->update([
            'order_status' => 'shipped',
            'tracking_number' => 'Blue Dart Express',
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/track/awb/80204397405' => Http::response([
                'tracking_data' => [
                    'track_status' => 1,
                    'shipment_track' => [
                        ['current_status' => 'DELIVERED', 'courier_name' => 'Blue Dart Air'],
                    ],
                    'shipment_track_activities' => [],
                ],
            ], 200),
        ]);

        $res = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/admin/shipping/sync-tracking');

        $res->assertOk()
            ->assertJsonPath('data.checked', 2)
            ->assertJsonPath('data.updated', 1)
            ->assertJsonPath('data.errors', 0);

        $freshCod = $this->codOrder->fresh();
        $this->assertEquals('delivered', $freshCod->order_status);
        $this->assertEquals('paid', $freshCod->payment_status);
        $this->assertEquals('delivered', $freshCod->shipping_details['status']);
        $this->assertNotEmpty($freshCod->shipping_details['deliveredAt']);
    }

    // 27. Artisan command shiprocket:sync-tracking runs cleanly
    public function test_27_artisan_sync_tracking_command_updates_active_orders(): void
    {
        $this->codOrder->update([
            'order_status' => 'confirmed',
            'tracking_number' => '1091410041530',
            'shipping_details' => ['awbCode' => '1091410041530', 'status' => 'awb_generated'],
        ]);

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/track/awb/1091410041530' => Http::response([
                'tracking_data' => [
                    'track_status' => 1,
                    'shipment_track' => [
                        ['current_status' => 'OUT FOR DELIVERY', 'courier_name' => 'Delhivery Air'],
                    ],
                    'shipment_track_activities' => [],
                ],
            ], 200),
        ]);

        $this->artisan('shiprocket:sync-tracking')
            ->assertExitCode(0);

        $this->assertEquals('shipped', $this->codOrder->fresh()->order_status);
        $this->assertEquals('out_for_delivery', $this->codOrder->fresh()->shipping_details['status']);
    }

    // 28. Shipment creation automatically generates AWB internally without scheduling pickup
    public function test_28_create_shipment_generates_awb_internally_without_auto_pickup(): void
    {
        Config::set('services.shiprocket.auto_create_shipment', true);

        $pickupCalled = false;

        Http::fake([
            'https://apiv2.shiprocket.in/v1/external/auth/login' => Http::response(['token' => 'jwt_fake'], 200),
            'https://apiv2.shiprocket.in/v1/external/orders/create/adhoc' => Http::response([
                'order_id' => 992233,
                'shipment_id' => 882233,
                'status' => 'NEW',
            ], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/assign/awb' => Http::response([
                'response' => [
                    'data' => [
                        'awb_code' => '90757458724',
                        'courier_name' => 'Blue Dart Air',
                        'courier_company_id' => 1,
                    ],
                ],
            ], 200),
            'https://apiv2.shiprocket.in/v1/external/courier/generate/pickup' => function () use (&$pickupCalled) {
                $pickupCalled = true;
                return Http::response(['pickup_status' => 1], 200);
            },
            'https://api.razorpay.com/v1/*' => Http::response([
                'id' => 'pay_test_awb_auto',
                'status' => 'captured',
                'amount' => 59900,
                'currency' => 'INR',
            ], 200),
        ]);

        $this->prepaidOrder->update([
            'payment_details' => ['razorpayOrderId' => 'order_awb_auto_1'],
        ]);

        $res = $this->postJson("/api/v1/orders/{$this->prepaidOrder->public_id}/confirm-payment", [
            'razorpayPaymentId' => 'pay_test_awb_auto',
            'razorpayOrderId' => 'order_awb_auto_1',
            'razorpaySignature' => 'test_signature_valid',
        ]);

        $res->assertOk();

        $fresh = $this->prepaidOrder->fresh();
        $this->assertFalse($pickupCalled, 'Pickup must NOT be auto-scheduled; admin triggers it manually.');
        $this->assertEquals('90757458724', $fresh->tracking_number);
        $this->assertEquals('awb_generated', $fresh->shipping_details['status']);
        $this->assertEquals('Blue Dart Air', $fresh->shipping_details['courierName']);
        $this->assertArrayNotHasKey('pickupScheduledDate', $fresh->shipping_details);

        // Verify GET /api/v1/admin/orders exposes top-level shipmentId for pickup scheduling
        $listRes = $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/admin/orders?page=1&limit=20');

        $listRes->assertOk();
        $listed = collect($listRes->json('data'))->firstWhere('id', $this->prepaidOrder->public_id);
        $this->assertNotNull($listed);
        $this->assertEquals(882233, $listed['shipmentId']);
        $this->assertEquals(992233, $listed['shiprocketOrderId']);
        $this->assertEquals('awb_generated', $listed['shippingStatus']);
    }
}
