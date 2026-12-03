<?php

namespace Tests\Feature;

use App\Models\Address;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AddressManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $otherUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create([
            'email' => 'customer@example.com',
            'role' => 'customer',
        ]);

        $this->otherUser = User::factory()->create([
            'email' => 'other@example.com',
            'role' => 'customer',
        ]);
    }

    // 1. Unauthenticated request is rejected
    public function test_01_unauthenticated_request_is_rejected(): void
    {
        $response = $this->getJson('/api/v1/account/addresses');
        $response->assertStatus(401);
    }

    // 2. Customer can list empty addresses
    public function test_02_customer_can_list_empty_addresses(): void
    {
        $response = $this->actingAs($this->user)->getJson('/api/v1/account/addresses');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
                'data' => [],
            ]);
    }

    // 3. Customer can create first address, which automatically becomes default
    public function test_03_first_address_automatically_becomes_default(): void
    {
        $payload = [
            'fullName' => 'Ananya Sharma',
            'phone' => '9876543210',
            'email' => 'ananya@example.com',
            'addressLine1' => 'Flat 402, Lotus Grandeur',
            'addressLine2' => 'Veera Desai Road',
            'landmark' => 'Near Country Club',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'pincode' => '400053',
            'country' => 'India',
            'type' => 'home',
        ];

        $response = $this->actingAs($this->user)->postJson('/api/v1/account/addresses', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'success' => true,
                'data' => [
                    'fullName' => 'Ananya Sharma',
                    'phone' => '9876543210',
                    'addressLine1' => 'Flat 402, Lotus Grandeur',
                    'city' => 'Mumbai',
                    'state' => 'Maharashtra',
                    'pincode' => '400053',
                    'type' => 'home',
                    'isDefault' => true,
                ],
            ]);

        $this->assertDatabaseHas('addresses', [
            'user_id' => $this->user->id,
            'full_name' => 'Ananya Sharma',
            'pincode' => '400053',
            'is_default' => 1,
        ]);
    }

    // 4. Customer can add multiple addresses; adding second without isDefault keeps first as default
    public function test_04_adding_second_address_defaults_to_false(): void
    {
        // First address
        $this->actingAs($this->user)->postJson('/api/v1/account/addresses', [
            'fullName' => 'Home Address',
            'phone' => '9876543210',
            'addressLine1' => 'Home Line 1',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'type' => 'home',
        ]);

        // Second address
        $response = $this->actingAs($this->user)->postJson('/api/v1/account/addresses', [
            'fullName' => 'Work Office',
            'phone' => '9876543210',
            'addressLine1' => 'Tech Park, Floor 5',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'type' => 'work',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.isDefault', false);

        $list = $this->actingAs($this->user)->getJson('/api/v1/account/addresses');
        $list->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    // 5. Creating a new address with isDefault=true unsets previous default
    public function test_05_creating_with_is_default_unsets_previous_default(): void
    {
        $res1 = $this->actingAs($this->user)->postJson('/api/v1/account/addresses', [
            'fullName' => 'Address 1',
            'phone' => '9876543210',
            'addressLine1' => 'Line 1',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
        ]);
        $id1 = $res1->json('data.id');

        $res2 = $this->actingAs($this->user)->postJson('/api/v1/account/addresses', [
            'fullName' => 'Address 2',
            'phone' => '9876543210',
            'addressLine1' => 'Line 2',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'isDefault' => true,
        ]);
        $id2 = $res2->json('data.id');

        $this->assertDatabaseHas('addresses', ['public_id' => $id1, 'is_default' => 0]);
        $this->assertDatabaseHas('addresses', ['public_id' => $id2, 'is_default' => 1]);
    }

    // 6. View single address
    public function test_06_customer_can_view_single_address(): void
    {
        $addr = Address::create([
            'user_id' => $this->user->id,
            'full_name' => 'Test User',
            'phone' => '9876543210',
            'address_line1' => 'Line 1',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'is_default' => true,
        ]);

        $response = $this->actingAs($this->user)->getJson("/api/v1/account/addresses/{$addr->public_id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.fullName', 'Test User')
            ->assertJsonPath('data.id', $addr->public_id);
    }

    // 7. Customer can update address
    public function test_07_customer_can_update_address(): void
    {
        $addr = Address::create([
            'user_id' => $this->user->id,
            'full_name' => 'Original Name',
            'phone' => '9876543210',
            'address_line1' => 'Line 1',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'is_default' => true,
        ]);

        $response = $this->actingAs($this->user)->putJson("/api/v1/account/addresses/{$addr->public_id}", [
            'fullName' => 'Updated Name',
            'addressLine1' => 'Updated Line 1',
            'pincode' => '400053',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.fullName', 'Updated Name')
            ->assertJsonPath('data.addressLine1', 'Updated Line 1')
            ->assertJsonPath('data.pincode', '400053');
    }

    // 8. Customer can set default address via PATCH endpoint
    public function test_08_customer_can_set_default_via_patch(): void
    {
        $addr1 = Address::create([
            'user_id' => $this->user->id,
            'full_name' => 'Address 1',
            'phone' => '9876543210',
            'address_line1' => 'Line 1',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'is_default' => true,
        ]);

        $addr2 = Address::create([
            'user_id' => $this->user->id,
            'full_name' => 'Address 2',
            'phone' => '9876543210',
            'address_line1' => 'Line 2',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'is_default' => false,
        ]);

        $response = $this->actingAs($this->user)->patchJson("/api/v1/account/addresses/{$addr2->public_id}/default");

        $response->assertStatus(200)
            ->assertJsonPath('data.isDefault', true);

        $this->assertDatabaseHas('addresses', ['id' => $addr1->id, 'is_default' => 0]);
        $this->assertDatabaseHas('addresses', ['id' => $addr2->id, 'is_default' => 1]);
    }

    // 9. Deleting default address promotes remaining address to default
    public function test_09_deleting_default_address_promotes_remaining(): void
    {
        $addr1 = Address::create([
            'user_id' => $this->user->id,
            'full_name' => 'Address 1',
            'phone' => '9876543210',
            'address_line1' => 'Line 1',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'is_default' => true,
        ]);

        $addr2 = Address::create([
            'user_id' => $this->user->id,
            'full_name' => 'Address 2',
            'phone' => '9876543210',
            'address_line1' => 'Line 2',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '411014',
            'is_default' => false,
        ]);

        $response = $this->actingAs($this->user)->deleteJson("/api/v1/account/addresses/{$addr1->public_id}");

        $response->assertStatus(200);
        $this->assertDatabaseMissing('addresses', ['id' => $addr1->id]);
        $this->assertDatabaseHas('addresses', ['id' => $addr2->id, 'is_default' => 1]);
    }

    // 10. Customer cannot access, update, or delete other customer's address
    public function test_10_customer_cannot_access_other_customer_address(): void
    {
        $otherAddr = Address::create([
            'user_id' => $this->otherUser->id,
            'full_name' => 'Other Person',
            'phone' => '9876543210',
            'address_line1' => 'Line X',
            'city' => 'Delhi',
            'state' => 'Delhi',
            'pincode' => '110001',
            'is_default' => true,
        ]);

        // Attempt show
        $this->actingAs($this->user)->getJson("/api/v1/account/addresses/{$otherAddr->public_id}")
            ->assertStatus(404);

        // Attempt update
        $this->actingAs($this->user)->putJson("/api/v1/account/addresses/{$otherAddr->public_id}", [
            'fullName' => 'Hacked',
        ])->assertStatus(404);

        // Attempt delete
        $this->actingAs($this->user)->deleteJson("/api/v1/account/addresses/{$otherAddr->public_id}")
            ->assertStatus(404);
    }

    // 11. Invalid Indian pincode fails validation
    public function test_11_invalid_pincode_fails_validation(): void
    {
        $response = $this->actingAs($this->user)->postJson('/api/v1/account/addresses', [
            'fullName' => 'Bad Pincode User',
            'phone' => '9876543210',
            'addressLine1' => 'Line 1',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'pincode' => '012345', // Starts with 0, invalid
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_ERROR')
            ->assertJsonPath('error.details.0.field', 'pincode');
    }

    // 12. Admin can view customer address for support and management
    public function test_12_admin_can_view_customer_address(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'role' => 'admin',
        ]);

        $addr = Address::create([
            'user_id' => $this->user->id,
            'full_name' => 'Customer Address',
            'phone' => '9876543210',
            'address_line1' => 'Customer Street',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'pincode' => '400053',
            'is_default' => true,
        ]);

        $response = $this->actingAs($admin)->getJson("/api/v1/account/addresses/{$addr->public_id}");
        $response->assertStatus(200)
            ->assertJsonPath('data.fullName', 'Customer Address');
    }
}
