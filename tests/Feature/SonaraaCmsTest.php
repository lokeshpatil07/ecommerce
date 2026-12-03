<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\HeroSlide;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Testimonial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SonaraaCmsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->customer = User::factory()->create([
            'role' => 'customer',
            'is_active' => true,
        ]);
    }

    public function test_can_fetch_consolidated_homepage_data(): void
    {
        HeroSlide::create([
            'title' => 'Shimmering Jewels',
            'desktop_image' => 'https://example.com/desktop.jpg',
            'display_order' => 1,
            'is_active' => true,
        ]);

        Announcement::create([
            'text' => 'Free shipping above ₹1999',
            'display_order' => 1,
            'is_active' => true,
        ]);

        HomepageSection::create([
            'key' => 'bestsellers',
            'title' => 'Bestsellers',
            'display_order' => 1,
            'is_enabled' => true,
        ]);

        Testimonial::create([
            'author_name' => 'Meera Patel',
            'content' => 'Exceptional finish and fast delivery!',
            'rating' => 5,
            'display_order' => 1,
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/homepage');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'settings' => ['brandName', 'supportEmail', 'currencySymbol'],
                    'announcements',
                    'heroSlides',
                    'sections',
                    'featuredProductsBySection',
                    'moodboards',
                    'valueProps',
                    'brandStory' => ['heading', 'title', 'description', 'link', 'stats'],
                    'budgetStores',
                    'testimonials',
                ]
            ])
            ->assertJsonPath('data.brandStory.stats.rating', 4.9)
            ->assertJsonPath('data.valueProps.0.title', '100% Anti-Tarnish')
            ->assertJsonPath('data.moodboards.0.vibe', 'WORKWEAR')
            ->assertJsonPath('data.budgetStores.0.budgetLimit', 99);
    }

    public function test_can_validate_coupons(): void
    {
        Coupon::create([
            'code' => 'SAVE20',
            'description' => '20% discount up to ₹1,000',
            'discount_type' => 'percentage',
            'discount_value' => 20,
            'min_order_value' => 2000,
            'max_discount' => 1000,
            'is_active' => true,
        ]);

        // Below minimum order value
        $this->postJson('/api/v1/coupons/validate', [
            'code' => 'SAVE20',
            'subtotal' => 1500,
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('error.code', 'COUPON_INVALID');

        // Valid coupon above min order value
        $res = $this->postJson('/api/v1/coupons/validate', [
            'code' => 'SAVE20',
            'subtotal' => 3000,
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.code', 'SAVE20')
            ->assertJsonPath('data.discountAmount', 600)
            ->assertJsonPath('data.finalSubtotal', 2400);

        // Invalid coupon code
        $this->postJson('/api/v1/coupons/validate', [
            'code' => 'NONEXISTENT',
            'subtotal' => 3000,
        ])->assertStatus(404)
            ->assertJsonPath('error.code', 'COUPON_NOT_FOUND');
    }

    public function test_admin_can_manage_campaigns_and_link_products(): void
    {
        // 1. Create campaign
        $createRes = $this->actingAs($this->admin)->postJson('/api/v1/admin/campaigns', [
            'title' => 'Akshaya Tritiya 2026',
            'status' => 'active',
            'discountPercentage' => 10,
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.title', 'Akshaya Tritiya 2026');

        $campaignId = $createRes->json('data.id');
        $campaignSlug = $createRes->json('data.slug');

        // 2. Create products
        $product = Product::create([
            'name' => 'Akshaya Gold Bangle',
            'slug' => 'akshaya-gold-bangle',
            'sku' => 'AGB-001',
            'mrp' => 50000,
            'selling_price' => 45000,
            'status' => 'active',
            'stock_status' => 'in_stock',
        ]);

        // 3. Sync product to campaign
        $this->actingAs($this->admin)->putJson("/api/v1/admin/campaigns/{$campaignId}/products", [
            'productIds' => [$product->public_id],
        ])->assertOk()->assertJsonPath('success', true);

        // 4. Verify public campaign show includes the product
        $publicRes = $this->getJson("/api/v1/campaigns/{$campaignSlug}");
        $publicRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.products.0.name', 'Akshaya Gold Bangle');

        // 5. Verify product list filtering by campaignSlug
        $filterRes = $this->getJson("/api/v1/products?campaignSlug={$campaignSlug}");
        $filterRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.slug', 'akshaya-gold-bangle');
    }

    public function test_admin_can_manage_hero_slides_and_announcements(): void
    {
        // Hero slide creation
        $slideRes = $this->actingAs($this->admin)->postJson('/api/v1/admin/hero-slides', [
            'title' => 'Grand Bridal Suite',
            'desktopImage' => 'https://example.com/bridal.jpg',
            'ctaText' => 'View Bridal',
            'ctaLink' => '/collections/bridal',
            'displayOrder' => 1,
            'isActive' => true,
        ]);

        $slideRes->assertCreated()
            ->assertJsonPath('success', true);

        $slideId = $slideRes->json('data.id');

        // Announcement creation
        $annRes = $this->actingAs($this->admin)->postJson('/api/v1/admin/announcements', [
            'text' => 'Flash Sale: 24 Hours Only!',
            'link' => '/sale',
            'displayOrder' => 1,
            'isActive' => true,
        ]);

        $annRes->assertCreated()
            ->assertJsonPath('success', true);

        // Verify public listing includes the new slide and announcement
        $this->getJson('/api/v1/hero-slides')
            ->assertOk()
            ->assertJsonPath('data.0.title', 'Grand Bridal Suite');

        $this->getJson('/api/v1/announcements')
            ->assertOk()
            ->assertJsonPath('data.0.text', 'Flash Sale: 24 Hours Only!');

        // Delete hero slide
        $this->actingAs($this->admin)->deleteJson("/api/v1/admin/hero-slides/{$slideId}")
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_admin_can_reorder_homepage_sections(): void
    {
        $sec1 = HomepageSection::create([
            'key' => 'sec-one',
            'title' => 'Section One',
            'display_order' => 1,
            'is_enabled' => true,
        ]);

        $sec2 = HomepageSection::create([
            'key' => 'sec-two',
            'title' => 'Section Two',
            'display_order' => 2,
            'is_enabled' => true,
        ]);

        // Reorder putting sec2 first
        $this->actingAs($this->admin)->putJson('/api/v1/admin/homepage/sections/reorder', [
            'sectionIds' => [$sec2->public_id, $sec1->public_id],
        ])->assertOk()
            ->assertJsonPath('data.0.id', $sec2->public_id)
            ->assertJsonPath('data.1.id', $sec1->public_id);

        $this->assertEquals(0, $sec2->fresh()->display_order);
        $this->assertEquals(1, $sec1->fresh()->display_order);
    }

    public function test_admin_can_update_store_settings(): void
    {
        $this->actingAs($this->admin)->patchJson('/api/v1/admin/settings', [
            'brandName' => 'Sonaraa Royal',
            'freeShippingThreshold' => 2499,
            'supportPhone' => '+91 99999 88888',
        ])->assertOk()
            ->assertJsonPath('data.brandName', 'Sonaraa Royal')
            ->assertJsonPath('data.freeShippingThreshold', 2499);

        // Public settings reflect admin change
        $this->getJson('/api/v1/settings')
            ->assertOk()
            ->assertJsonPath('data.brandName', 'Sonaraa Royal')
            ->assertJsonPath('data.freeShippingThreshold', 2499);
    }

    public function test_customer_cannot_access_admin_cms(): void
    {
        $this->actingAs($this->customer)->getJson('/api/v1/admin/campaigns')->assertForbidden();
        $this->actingAs($this->customer)->postJson('/api/v1/admin/coupons', ['code' => 'HACK'])->assertForbidden();
        $this->actingAs($this->customer)->patchJson('/api/v1/admin/settings', ['brandName' => 'Hacked'])->assertForbidden();
        $this->actingAs($this->customer)->postJson('/api/v1/admin/hero-slides', ['title' => 'Hacked'])->assertForbidden();
    }

    public function test_homepage_endpoint_delivers_all_curated_copy_and_marketing_blocks(): void
    {
        $response = $this->getJson('/api/v1/homepage');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.brandStory.heading', 'OUR STORY & PHILOSOPHY')
            ->assertJsonPath('data.brandStory.title', 'A Legacy of Grace, Purity & Craftsmanship')
            ->assertJsonPath('data.brandStory.stats.rating', 4.9)
            ->assertJsonPath('data.brandStory.stats.communitySize', '50,000+ Queens')
            ->assertJsonCount(5, 'data.moodboards')
            ->assertJsonCount(5, 'data.valueProps')
            ->assertJsonCount(6, 'data.budgetStores')
            ->assertJsonPath('data.budgetStores.0.budgetLimit', 99)
            ->assertJsonPath('data.budgetStores.5.budgetLimit', 599);
    }

    public function test_admin_can_create_hero_slide_and_announcement_with_form_fields(): void
    {
        // 1. Create Hero Slide with UI field aliases
        $slideRes = $this->actingAs($this->admin)->postJson('/api/v1/admin/hero-slides', [
            'badgeText' => 'FESTIVE EDIT',
            'mainHeading' => 'Elegance Lives Forever',
            'subheading' => '18K Real Gold Plated Anti-Tarnish Jewellery',
            'ctaLabel' => 'Shop Now',
            'ctaDestination' => '/shop',
            'imageUrl' => 'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=1920&q=85',
        ]);

        $slideRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.badgeText', 'FESTIVE EDIT')
            ->assertJsonPath('data.heading', 'Elegance Lives Forever')
            ->assertJsonPath('data.subheading', '18K Real Gold Plated Anti-Tarnish Jewellery')
            ->assertJsonPath('data.ctaLabel', 'Shop Now')
            ->assertJsonPath('data.ctaDestination', '/shop');

        // 2. Create Announcement with UI field aliases
        $annRes = $this->actingAs($this->admin)->postJson('/api/v1/admin/announcements', [
            'highlightBadge' => 'NEW',
            'announcementMessage' => 'Buy 8 pieces for ₹799 with coupon FLAT8',
            'linkLabel' => 'Check Offer',
            'linkUrl' => '/shop',
        ]);

        $annRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.highlightBadge', 'NEW')
            ->assertJsonPath('data.announcementMessage', 'Buy 8 pieces for ₹799 with coupon FLAT8')
            ->assertJsonPath('data.linkLabel', 'Check Offer')
            ->assertJsonPath('data.linkUrl', '/shop');
    }

    public function test_admin_can_manage_homepage_sections_full_crud(): void
    {
        // 1. Create section
        $createRes = $this->actingAs($this->admin)->postJson('/api/v1/admin/homepage/sections', [
            'key' => 'bridal-collection',
            'title' => 'Bridal & Festive Heirlooms',
            'subtitle' => 'Hand-finished 18K solid gold plated heirlooms',
            'productCount' => 4,
            'displayOrder' => 6,
            'isEnabled' => true,
            'filterType' => 'tag',
            'filterValue' => 'anti-tarnish',
        ]);

        $createRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.key', 'bridal-collection')
            ->assertJsonPath('data.title', 'Bridal & Festive Heirlooms')
            ->assertJsonPath('data.subtitle', 'Hand-finished 18K solid gold plated heirlooms')
            ->assertJsonPath('data.productCount', 4)
            ->assertJsonPath('data.displayOrder', 6)
            ->assertJsonPath('data.isEnabled', true)
            ->assertJsonPath('data.filterType', 'tag')
            ->assertJsonPath('data.filterValue', 'anti-tarnish');

        $sectionId = $createRes->json('data.id');

        // 2. Update section
        $updateRes = $this->actingAs($this->admin)->patchJson("/api/v1/admin/homepage/sections/{$sectionId}", [
            'title' => 'Sonaraa Signature Heirlooms',
            'subtitle' => '18K anti-tarnish micro-batches',
            'productCount' => 8,
            'displayOrder' => 2,
            'isEnabled' => true,
            'filterType' => 'category',
            'filterValue' => 'cat-earrings',
        ]);

        $updateRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.id', $sectionId)
            ->assertJsonPath('data.title', 'Sonaraa Signature Heirlooms')
            ->assertJsonPath('data.subtitle', '18K anti-tarnish micro-batches')
            ->assertJsonPath('data.productCount', 8)
            ->assertJsonPath('data.displayOrder', 2)
            ->assertJsonPath('data.filterType', 'category')
            ->assertJsonPath('data.filterValue', 'cat-earrings');

        // 3. List sections
        $listRes = $this->actingAs($this->admin)->getJson('/api/v1/admin/homepage/sections');
        $listRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => [['id', 'key', 'title']]]);

        // 4. Delete section
        $deleteRes = $this->actingAs($this->admin)->deleteJson("/api/v1/admin/homepage/sections/{$sectionId}");
        $deleteRes->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Homepage section deleted successfully');

        $this->assertDatabaseMissing('homepage_sections', ['public_id' => $sectionId]);
    }
}

