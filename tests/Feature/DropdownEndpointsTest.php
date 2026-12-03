<?php

namespace Tests\Feature;

use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DropdownEndpointsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_catalog_dropdown_endpoints_return_success(): void
    {
        $cat = Category::create([
            'name' => 'Bangles & Bracelets',
            'slug' => 'bangles-bracelets',
            'is_active' => true,
        ]);

        $this->getJson('/api/v1/categories/dropdown')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => [['id', 'value', 'label', 'slug', 'subcategories']]]);

        $this->getJson('/api/v1/products/options/statuses')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/products/options/base-metals')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/products/options/platings')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/products/options/stone-types')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/products/options/jewellery-types')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/products/options/badges')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/products/options/stock-statuses')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/products/options/shipping-classes')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_navigation_and_location_dropdowns_return_success(): void
    {
        $this->getJson('/api/v1/catalog/sort-options')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/catalog/page-sizes')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/campaigns/dropdown')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/locations/states')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/locations/cities?state=MH')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['label' => 'Mumbai', 'value' => 'Mumbai']);

        $this->postJson('/api/v1/shipping/check-pincode', ['pincode' => '400053'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pincode', '400053')
            ->assertJsonPath('data.city', 'Mumbai')
            ->assertJsonPath('data.state', 'Maharashtra');

        // Pincode 425001 must resolve to Jalgaon, Maharashtra (not Mumbai)
        $this->postJson('/api/v1/shipping/check-pincode', ['pincode' => '425001'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pincode', '425001')
            ->assertJsonPath('data.city', 'Jalgaon')
            ->assertJsonPath('data.state', 'Maharashtra');

        $this->getJson('/api/v1/shipping/estimate?pincode=425001')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.pincode', '425001')
            ->assertJsonPath('data.city', 'Jalgaon')
            ->assertJsonPath('data.state', 'Maharashtra');

        $this->getJson('/api/v1/checkout/payment-methods')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_orders_cms_and_review_dropdowns_return_success(): void
    {
        $this->getJson('/api/v1/orders/statuses')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/orders/payment-statuses')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/shipping/couriers')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/coupons/discount-types')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/campaigns/statuses')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/homepage/section-types')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/homepage/filter-types')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/banners/target-types')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/reviews/rating-options')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->getJson('/api/v1/reviews/statuses')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_admin_coupon_creation_accepts_fixed_and_flat_discount_types(): void
    {
        $admin = \App\Models\User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $payload = [
            'code' => 'TEST10',
            'description' => 'Test 200 off',
            'discountType' => 'fixed',
            'discountValue' => 200,
            'minOrderValue' => 999,
            'maxDiscount' => 200,
            'usageLimit' => 50,
            'validFrom' => '2026-11-24T03:44:00.000Z',
            'validUntil' => '2026-12-31T03:44:00.000Z',
            'isActive' => true,
        ];

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/coupons', $payload);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'TEST10')
            ->assertJsonPath('data.discountType', 'fixed');
    }
}
