<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('sonaraa:create-admin {email=admin@sonaraa.com} {password=Admin@123456}', function (string $email = 'admin@sonaraa.com', string $password = 'Admin@123456') {
    $user = \App\Models\User::updateOrCreate(
        ['email' => $email],
        [
            'name' => 'Sonaraa Super Admin',
            'phone' => '+919876543210',
            'password' => $password,
            'role' => 'admin',
            'is_active' => true,
            'email_verified_at' => now(),
        ]
    );

    $this->info('Successfully created/updated Sonaraa admin user!');
    $this->line("Email:    {$user->email}");
    $this->line("Password: {$password}");
    $this->line("Role:     {$user->role}");
    $this->line('Active:   ' . ($user->is_active ? 'Yes' : 'No'));
})->purpose('Create or reset Sonaraa admin user credentials');

Artisan::command('shiprocket:test-order {--keep : Keep the test order on Shiprocket without cancelling} {--pincode=411014 : Destination pincode} {--cod : Use COD payment instead of Prepaid}', function (\App\Services\Shipping\ShiprocketService $service) {
    $this->info('====================================================');
    $this->info('  Shiprocket Live Order Integration Test');
    $this->info('====================================================');

    if (!$service->isConfigured()) {
        $this->error('Shiprocket credentials are not configured in .env!');
        return 1;
    }

    $this->line('1. Authenticating with Shiprocket...');
    try {
        $token = $service->getToken();
        $this->info('   ✓ Successfully authenticated! JWT token obtained.');
    } catch (\Throwable $e) {
        $this->error('   ✗ Authentication failed: ' . $e->getMessage());
        return 1;
    }

    $destPincode = (string)$this->option('pincode');
    $isCod = (bool)$this->option('cod');
    $this->line("2. Checking courier serviceability for destination pincode {$destPincode}...");

    $serviceability = $service->checkServiceability($destPincode, 0.2, $isCod);
    if ($serviceability['serviceable']) {
        $this->info("   ✓ Pincode {$destPincode} is serviceable! (" . count($serviceability['couriers']) . " courier partners available)");
        if (!empty($serviceability['recommendedCourier'])) {
            $rec = $serviceability['recommendedCourier'];
            $this->line("     Recommended Courier: {$rec['courierName']} (Est. Rate: Rs. {$rec['rate']}, Delivery: " . ($rec['etd'] ?? "{$rec['estimatedDeliveryDays']} days") . ")");
        }
    } else {
        $this->warn("   ⚠ Serviceability notice: " . ($serviceability['message'] ?? 'Not serviceable'));
    }

    $testOrderNumber = 'SON-TEST-' . time();
    $this->line("3. Creating live test order {$testOrderNumber} on Shiprocket...");

    $pickupLocation = config('services.shiprocket.pickup_location', 'work');
    $payload = [
        'order_id' => $testOrderNumber,
        'order_date' => now()->format('Y-m-d H:i'),
        'pickup_location' => $pickupLocation,
        'channel_id' => '',
        'comment' => 'Sonaraa API Integration Test Order',
        'billing_customer_name' => 'Lokesh',
        'billing_last_name' => 'Patil',
        'billing_address' => 'Nyati Enthral, Kharadi',
        'billing_address_2' => 'Kharadi South Main Road',
        'billing_city' => 'Pune',
        'billing_pincode' => $destPincode,
        'billing_state' => 'Maharashtra',
        'billing_country' => 'India',
        'billing_email' => 'customer@sonaraa.com',
        'billing_phone' => '9172879403',
        'shipping_is_billing' => true,
        'order_items' => [
            [
                'name' => '18K Anti-Tarnish Gold Solitaire Ring (Test)',
                'sku' => 'SON-TEST-RNG-01',
                'units' => 1,
                'selling_price' => 599,
                'discount' => 0,
                'tax' => 0,
                'hsn' => 7117,
            ],
        ],
        'payment_method' => $isCod ? 'COD' : 'Prepaid',
        'shipping_charges' => 0,
        'giftwrap_charges' => 0,
        'total_discount' => 0,
        'sub_total' => 599,
        'length' => 10,
        'breadth' => 10,
        'height' => 5,
        'weight' => 0.2,
    ];

    $response = \Illuminate\Support\Facades\Http::baseUrl(rtrim(config('services.shiprocket.base_url', 'https://apiv2.shiprocket.in/v1/external'), '/'))
        ->withToken($token)
        ->post('/orders/create/adhoc', $payload);

    if (!$response->successful()) {
        $this->error('   ✗ Shiprocket order creation failed: ' . ($response->json('message') ?? $response->body()));
        return 1;
    }

    $data = $response->json();
    $srOrderId = $data['order_id'] ?? null;
    $srShipmentId = $data['shipment_id'] ?? null;

    $this->info('   ✓ ORDER SUCCESSFULLY CREATED ON SHIPROCKET!');
    $this->table(
        ['Key', 'Value'],
        [
            ['Internal Order Number', $testOrderNumber],
            ['Shiprocket Order ID', $srOrderId],
            ['Shiprocket Shipment ID', $srShipmentId],
            ['Status', $data['status'] ?? 'NEW'],
            ['Pickup Warehouse', $pickupLocation],
            ['Payment Method', $payload['payment_method']],
        ]
    );

    $this->line('');
    $this->info("You can view this order live on your Shiprocket panel: https://app.shiprocket.in/orders");

    if ($this->option('keep')) {
        $this->warn("Note: Order {$srOrderId} was kept as requested. You can cancel it from your Shiprocket dashboard.");
    } else {
        $this->line('');
        $this->line("4. Cleaning up test order {$srOrderId} from Shiprocket...");
        $cancelRes = \Illuminate\Support\Facades\Http::baseUrl(rtrim(config('services.shiprocket.base_url', 'https://apiv2.shiprocket.in/v1/external'), '/'))
            ->withToken($token)
            ->post('/orders/cancel', ['ids' => [$srOrderId]]);

        if ($cancelRes->successful()) {
            $this->info("   ✓ Test order {$srOrderId} cancelled successfully on Shiprocket (no residue left).");
        } else {
            $this->warn("   ⚠ Could not auto-cancel: " . ($cancelRes->json('message') ?? 'Please cancel manually from the dashboard.'));
        }
    }

    $this->info('====================================================');
    return 0;
})->purpose('Test live Shiprocket integration by creating and verifying a test order');

Artisan::command('shiprocket:sync-tracking {--limit=50 : Maximum number of active orders to check}', function (\App\Services\Shipping\ShiprocketService $service) {
    if (!$service->isConfigured()) {
        $this->warn('Shiprocket credentials are not configured; skipping tracking sync.');
        return 0;
    }

    $summary = $service->syncActiveShipments((int) $this->option('limit'));
    $this->info("Checked {$summary['checked']} orders, updated {$summary['updated']} order statuses (errors: {$summary['errors']}).");
    return 0;
})->purpose('Sync order_status and payment_status from live Shiprocket tracking');

\Illuminate\Support\Facades\Schedule::command('shiprocket:sync-tracking')
    ->everyFifteenMinutes()
    ->withoutOverlapping();

