<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SonaraaCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_can_list_public_categories(): void
    {
        Category::create([
            'name' => 'Rings',
            'slug' => 'rings',
            'is_active' => true,
            'featured_in_nav' => true,
        ]);

        $response = $this->getJson('/api/v1/categories');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.0.name', 'Rings')
            ->assertJsonPath('data.0.slug', 'rings');
    }

    public function test_can_view_category_by_slug(): void
    {
        Category::create([
            'name' => 'Necklaces',
            'slug' => 'necklaces',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/categories/necklaces');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'necklaces');
    }

    public function test_admin_can_create_category(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/categories', [
            'name' => 'Bracelets',
            'slug' => 'bracelets',
            'isActive' => true,
            'featuredInNav' => true,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Bracelets');

        $this->assertDatabaseHas('categories', ['slug' => 'bracelets']);
    }

    public function test_admin_can_update_category_and_reorder(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $cat1 = Category::create(['name' => 'Cat 1', 'slug' => 'cat-1', 'display_order' => 1]);
        $cat2 = Category::create(['name' => 'Cat 2', 'slug' => 'cat-2', 'display_order' => 2]);

        // Partial update: image and displayOrder
        $res = $this->actingAs($admin)->patchJson("/api/v1/admin/categories/{$cat1->public_id}", [
            'displayOrder' => 9,
            'image' => 'https://example.com/cat.jpg',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.displayOrder', 9)
            ->assertJsonPath('data.image', 'https://example.com/cat.jpg');

        // Reorder
        $reorderRes = $this->actingAs($admin)->putJson('/api/v1/admin/categories/reorder', [
            'items' => [
                ['id' => $cat2->public_id, 'displayOrder' => 0],
                ['id' => $cat1->public_id, 'displayOrder' => 1],
            ],
        ]);

        $reorderRes->assertOk()
            ->assertJsonPath('success', true);

        $this->assertEquals(0, $cat2->fresh()->display_order);
        $this->assertEquals(1, $cat1->fresh()->display_order);
    }

    public function test_public_cannot_view_draft_product(): void
    {
        Product::create([
            'name' => 'Hidden Gold Ring',
            'slug' => 'hidden-gold-ring',
            'sku' => 'HGR-001',
            'status' => 'draft',
            'mrp' => 12000,
            'selling_price' => 10000,
            'stock_status' => 'in_stock',
        ]);

        $response = $this->getJson('/api/v1/products/hidden-gold-ring');
        $response->assertNotFound();
    }

    public function test_admin_can_create_product(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);

        $cat = Category::create([
            'name' => 'Necklaces',
            'slug' => 'necklaces',
            'is_active' => true,
        ]);

        $payload = [
            'name' => 'Royal Kundan Necklace',
            'slug' => 'royal-kundan-necklace',
            'sku' => 'RKN-001',
            'brand' => 'Sonaraa Signature',
            'categoryIds' => [$cat->public_id],
            'tags' => ['festive', 'gold'],
            'shortDescription' => 'Exquisite handcrafted kundan necklace.',
            'description' => 'A royal piece designed for weddings and festivities.',
            'highlights' => ['22k Gold Finish', 'Handcrafted'],
            'mrp' => 45000,
            'sellingPrice' => 39999,
            'status' => 'active',
            'specifications' => [
                'metalType' => 'Gold',
                'metalPurity' => '22K',
                'grossWeightGrams' => 24.5,
                'isHallmarked' => true,
            ],
            'inventory' => [
                'availableQuantity' => 5,
                'lowStockThreshold' => 2,
            ],
        ];

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/products', $payload);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Royal Kundan Necklace')
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('products', ['slug' => 'royal-kundan-necklace']);
    }

    public function test_admin_can_partial_update_product(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cat = Category::create(['name' => 'Rings', 'slug' => 'rings', 'is_active' => true]);

        $product = Product::create([
            'name' => 'Silver Band',
            'slug' => 'silver-band',
            'sku' => 'SLV-001',
            'status' => 'draft',
            'mrp' => 1000,
            'selling_price' => 500,
            'stock_status' => 'in_stock',
        ]);
        $product->categories()->attach($cat->id);

        // Partial update: only selling price and status
        $res = $this->actingAs($admin)->patchJson("/api/v1/admin/products/{$product->public_id}", [
            'sellingPrice' => 450,
            'status' => 'active',
        ]);

        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.sellingPrice', 450)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.name', 'Silver Band');
    }

    public function test_admin_partial_price_update_syncs_uniform_variant_prices_and_cart(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $product = Product::create([
            'name' => 'Clover Necklace',
            'slug' => 'clover-necklace-sync',
            'sku' => 'CLV-SYNC-1',
            'status' => 'active',
            'mrp' => 999,
            'selling_price' => 279,
            'sale_price' => 279,
        ]);

        $yg = $product->variants()->create([
            'sku' => 'CLV-SYNC-1-YG',
            'name' => '18K Yellow Gold',
            'price' => 279,
            'mrp' => 999,
        ]);
        $rg = $product->variants()->create([
            'sku' => 'CLV-SYNC-1-RG',
            'name' => '18K Rose Gold',
            'price' => 279,
            'mrp' => 999,
        ]);

        $res = $this->actingAs($admin)->patchJson("/api/v1/admin/products/{$product->public_id}", [
            'sellingPrice' => 10,
            'salePrice' => 10,
        ]);

        $res->assertOk()
            ->assertJsonPath('data.sellingPrice', 10)
            ->assertJsonPath('data.salePrice', 10)
            ->assertJsonPath('data.variants.0.price', 10)
            ->assertJsonPath('data.variants.1.price', 10);

        $cartRes = $this->actingAs($customer)->putJson('/api/v1/cart', [
            'items' => [
                ['productId' => $product->public_id, 'variantId' => $yg->public_id, 'quantity' => 1],
            ],
        ]);

        $cartRes->assertOk()
            ->assertJsonPath('data.items.0.price', 10)
            ->assertJsonPath('data.subtotal', 10);
    }

    public function test_admin_can_quick_update_status_and_stock(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $product = Product::create([
            'name' => 'Gold Studs',
            'slug' => 'gold-studs',
            'sku' => 'GS-001',
            'status' => 'active',
            'mrp' => 2000,
            'selling_price' => 1500,
            'stock_status' => 'in_stock',
        ]);

        // Toggle status to archived
        $this->actingAs($admin)->patchJson("/api/v1/admin/products/{$product->public_id}/status", [
            'status' => 'archived',
        ])->assertOk()
            ->assertJsonPath('data.status', 'archived');

        // Adjust stock to 25
        $this->actingAs($admin)->patchJson("/api/v1/admin/products/{$product->public_id}/stock", [
            'stock' => 25,
        ])->assertOk()
            ->assertJsonPath('data.inventory.availableQuantity', 25)
            ->assertJsonPath('data.inventory.stockStatus', 'in_stock');
    }

    public function test_admin_can_duplicate_product(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $product = Product::create([
            'name' => 'Original Bangle',
            'slug' => 'original-bangle',
            'sku' => 'OB-001',
            'status' => 'active',
            'mrp' => 3000,
            'selling_price' => 2500,
            'stock_status' => 'in_stock',
        ]);

        $res = $this->actingAs($admin)->postJson("/api/v1/admin/products/{$product->public_id}/duplicate");

        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Original Bangle (Copy)')
            ->assertJsonPath('data.status', 'draft');

        $this->assertDatabaseCount('products', 2);
    }

    public function test_admin_can_soft_delete_product(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $product = Product::create([
            'name' => 'Vintage Brooch',
            'slug' => 'vintage-brooch',
            'sku' => 'VB-001',
            'status' => 'active',
            'mrp' => 1500,
            'selling_price' => 1200,
            'stock_status' => 'in_stock',
        ]);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/products/{$product->public_id}")
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSoftDeleted('products', ['id' => $product->id]);
    }

    public function test_can_save_category_with_image_url_png_and_jpg_files(): void
    {
        \Illuminate\Support\Facades\Storage::fake('public');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // 1. With image URL
        $resUrl = $this->actingAs($admin)->postJson('/api/v1/admin/categories', [
            'name' => 'Chokers',
            'image' => 'https://cdn.sonaraa.com/categories/chokers.png',
        ]);
        $resUrl->assertCreated()
            ->assertJsonPath('data.image', 'https://cdn.sonaraa.com/categories/chokers.png');

        // 2. With uploaded PNG file
        $pngFile = \Illuminate\Http\UploadedFile::fake()->image('category-icon.png', 400, 400);
        $resPng = $this->actingAs($admin)->post('/api/v1/admin/categories', [
            'name' => 'Anklets',
            'image' => $pngFile,
        ], ['Accept' => 'application/json']);
        $resPng->assertCreated();
        $this->assertNotNull($resPng->json('data.image'));
        $this->assertStringContainsString('.png', $resPng->json('data.image'));

        // 3. With uploaded JPG file
        $jpgFile = \Illuminate\Http\UploadedFile::fake()->image('category-hero.jpg', 600, 600);
        $resJpg = $this->actingAs($admin)->post('/api/v1/admin/categories', [
            'name' => 'Mangalsutras',
            'image' => $jpgFile,
        ], ['Accept' => 'application/json']);
        $resJpg->assertCreated();
        $this->assertNotNull($resJpg->json('data.image'));
        $this->assertStringContainsString('.jpg', $resJpg->json('data.image'));
    }

    public function test_can_save_product_with_image_urls_png_and_jpg(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cat = Category::create(['name' => 'Nosepins', 'slug' => 'nosepins', 'is_active' => true]);

        $res = $this->actingAs($admin)->postJson('/api/v1/admin/products', [
            'name' => 'Solitaire Diamond Nosepin',
            'slug' => 'solitaire-diamond-nosepin',
            'sku' => 'NP-001',
            'categoryIds' => [$cat->public_id],
            'mrp' => 1999,
            'sellingPrice' => 999,
            'status' => 'active',
            'images' => [
                'https://cdn.sonaraa.com/products/nosepin-front.png',
                'https://cdn.sonaraa.com/products/nosepin-side.jpg',
            ],
            'hoverImage' => 'https://cdn.sonaraa.com/products/nosepin-hover.png',
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.images.0', 'https://cdn.sonaraa.com/products/nosepin-front.png')
            ->assertJsonPath('data.images.1', 'https://cdn.sonaraa.com/products/nosepin-side.jpg')
            ->assertJsonPath('data.hoverImage', 'https://cdn.sonaraa.com/products/nosepin-hover.png');
    }

    public function test_admin_can_bulk_create_products_via_json(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cat = Category::create(['name' => 'Anklets', 'slug' => 'anklets', 'is_active' => true]);

        $payload = [
            'products' => [
                [
                    'name' => 'Silver Bell Anklet',
                    'sku' => 'ANK-001',
                    'categoryIds' => [$cat->public_id],
                    'mrp' => 1899,
                    'sellingPrice' => 1499,
                    'tags' => ['silver', 'daily-wear'],
                    'stock' => 10,
                ],
                [
                    'name' => 'Rose Gold Floral Anklet',
                    'sku' => 'ANK-002',
                    'categoryIds' => [$cat->public_id],
                    'mrp' => 2499,
                    'sellingPrice' => 1999,
                    'stock' => 5,
                ],
            ],
        ];

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/products/bulk', $payload);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.createdCount', 2)
            ->assertJsonPath('data.failedCount', 0);

        $this->assertDatabaseHas('products', ['sku' => 'ANK-001']);
        $this->assertDatabaseHas('products', ['sku' => 'ANK-002']);
    }

    public function test_admin_bulk_create_reports_errors_for_duplicates(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $cat = Category::create(['name' => 'Brooches', 'slug' => 'brooches', 'is_active' => true]);

        Product::create([
            'name' => 'Existing Royal Brooch',
            'slug' => 'existing-royal-brooch',
            'sku' => 'BR-EXISTING',
            'mrp' => 1000,
            'selling_price' => 800,
        ]);

        $payload = [
            'products' => [
                [
                    'name' => 'New Peacock Brooch',
                    'sku' => 'BR-002',
                    'categoryIds' => [$cat->public_id],
                    'sellingPrice' => 1200,
                ],
                [
                    'name' => 'Duplicate Brooch',
                    'sku' => 'BR-EXISTING',
                    'categoryIds' => [$cat->public_id],
                    'sellingPrice' => 800,
                ],
            ],
        ];

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/products/bulk', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.createdCount', 1)
            ->assertJsonPath('data.failedCount', 1)
            ->assertJsonPath('data.errors.0.sku', 'BR-EXISTING');

        $this->assertDatabaseHas('products', ['sku' => 'BR-002']);
    }

    public function test_admin_can_bulk_import_products_via_csv(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        Category::create(['name' => 'Chokers', 'slug' => 'chokers', 'is_active' => true]);

        $csvContent = "Name,SKU,MRP,Selling Price,Stock,Categories\n";
        $csvContent .= "Kundan Choker,CHK-001,4999,3999,15,chokers\n";
        $csvContent .= "Pearl Choker,CHK-002,2999,2499,8,chokers\n";

        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('products.csv', $csvContent);

        $response = $this->actingAs($admin)->postJson('/api/v1/admin/products/import-csv', [
            'file' => $file,
        ]);

        $response->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.createdCount', 2)
            ->assertJsonPath('data.failedCount', 0);

        $this->assertDatabaseHas('products', ['sku' => 'CHK-001']);
        $this->assertDatabaseHas('products', ['sku' => 'CHK-002']);
    }

    public function test_admin_can_download_csv_import_template(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($admin)->get('/api/v1/admin/products/import-template?download=1');

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('sonaraa_products_template.csv', $response->headers->get('Content-Disposition'));
    }

    public function test_admin_can_view_json_import_template(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $response = $this->actingAs($admin)->getJson('/api/v1/admin/products/import-template');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'data' => [
                    'columns',
                    'requiredFields',
                    'optionalFields',
                    'sampleRows',
                    'downloadCsvUrl',
                ],
            ]);
    }

    public function test_admin_categories_list_has_pagination_and_context_menu(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        for ($i = 1; $i <= 5; $i++) {
            Category::create([
                'name' => "Category {$i}",
                'slug' => "category-{$i}",
                'is_active' => true,
                'display_order' => $i,
            ]);
        }

        // Test paginated list (limit=2)
        $response = $this->actingAs($admin)->getJson('/api/v1/admin/categories?limit=2&page=1');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.limit', 2)
            ->assertJsonPath('meta.hasContextMenu', true)
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.hasContextMenu', true)
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'name',
                        'slug',
                        'productCount',
                        'hasContextMenu',
                        'contextMenu' => [
                            'canEdit',
                            'canDelete',
                            'canAddSubcategory',
                            'actions',
                        ],
                    ],
                ],
                'meta' => [
                    'page',
                    'limit',
                    'total',
                    'totalPages',
                    'hasContextMenu',
                ],
            ]);

        // Test unpaginated fallback (all=true)
        $allRes = $this->actingAs($admin)->getJson('/api/v1/admin/categories?all=true');
        $allRes->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonPath('meta.total', 5);
    }

    public function test_admin_can_recreate_previously_deleted_or_duplicate_slug_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // Step 1: Create category
        $createRes = $this->actingAs($admin)->postJson('/api/v1/admin/categories', [
            'name' => 'Antique Rings',
            'slug' => 'antique-rings',
            'isActive' => true,
        ]);
        $createRes->assertCreated();
        $publicId = $createRes->json('data.id');

        // Step 2: Delete category
        $deleteRes = $this->actingAs($admin)->deleteJson("/api/v1/admin/categories/{$publicId}");
        $deleteRes->assertOk();

        // Step 3: Re-create same category with exact same name and slug - MUST NOT say "already taken"
        $recreateRes = $this->actingAs($admin)->postJson('/api/v1/admin/categories', [
            'name' => 'Antique Rings',
            'slug' => 'antique-rings',
            'isActive' => true,
        ]);
        $recreateRes->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'Antique Rings')
            ->assertJsonPath('data.slug', 'antique-rings');
    }

    public function test_admin_auto_increments_slug_when_active_duplicate_slug_is_submitted(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // First category
        $res1 = $this->actingAs($admin)->postJson('/api/v1/admin/categories', [
            'name' => 'Kundan Sets',
            'slug' => 'kundan-sets',
            'isActive' => true,
        ]);
        $res1->assertCreated()->assertJsonPath('data.slug', 'kundan-sets');

        // Second category with identical slug - automatically receives unique suffixed slug
        $res2 = $this->actingAs($admin)->postJson('/api/v1/admin/categories', [
            'name' => 'Kundan Sets Duplicate',
            'slug' => 'kundan-sets',
            'isActive' => true,
        ]);
        $res2->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.slug', 'kundan-sets-1');
    }

    public function test_admin_can_find_subcategories_via_search_and_flat_mode(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        // Parent category
        $parent = Category::create([
            'name' => 'Royal Jewellery',
            'slug' => 'royal-jewellery',
            'is_active' => true,
        ]);

        // Subcategory under parent
        $child = Category::create([
            'parent_id' => $parent->id,
            'name' => 'Temple Chokers',
            'slug' => 'temple-chokers',
            'is_active' => true,
        ]);

        // Default admin categories index now returns all categories (both root and subcategories) with parent info
        $indexRes = $this->actingAs($admin)->getJson('/api/v1/admin/categories');
        $indexRes->assertOk();
        $allSlugs = collect($indexRes->json('data'))->pluck('slug')->all();
        $this->assertContains('royal-jewellery', $allSlugs);
        $this->assertContains('temple-chokers', $allSlugs);

        $childItem = collect($indexRes->json('data'))->firstWhere('slug', 'temple-chokers');
        $this->assertEquals($parent->public_id, $childItem['parentId']);
        $this->assertEquals('Royal Jewellery', $childItem['parentName']);

        // rootOnly=true explicitly returns only root categories
        $rootRes = $this->actingAs($admin)->getJson('/api/v1/admin/categories?rootOnly=true');
        $rootRes->assertOk();
        $rootSlugs = collect($rootRes->json('data'))->pluck('slug')->all();
        $this->assertContains('royal-jewellery', $rootSlugs);
        $this->assertNotContains('temple-chokers', $rootSlugs);

        // Searching for subcategory by name finds it!
        $searchRes = $this->actingAs($admin)->getJson('/api/v1/admin/categories?search=Temple');
        $searchRes->assertOk();
        $foundSlugs = collect($searchRes->json('data'))->pluck('slug')->all();
        $this->assertContains('temple-chokers', $foundSlugs);
        $firstItem = collect($searchRes->json('data'))->firstWhere('slug', 'temple-chokers');
        $this->assertEquals($parent->public_id, $firstItem['parentId']);
        $this->assertEquals('Royal Jewellery', $firstItem['parentName']);
    }

    public function test_admin_can_create_category_with_react_payload(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $parent = Category::create([
            'name' => 'Hair Accessories Parent',
            'slug' => 'hair-accessories-parent',
            'is_active' => true,
        ]);

        $payload = [
            'name' => 'test category new one',
            'slug' => 'test-category-new-one',
            'description' => 'Fugiat ipsam sed optio accusantium quas iusto deserunt totam',
            'displayOrder' => 48,
            'featuredInNav' => false,
            'isActive' => true,
            'parentId' => $parent->public_id,
            'subcategories' => null,
            'image' => 'https://cdn.sonaraa.com/categories/cb106ff9.png',
            'bannerImage' => 'https://cdn.sonaraa.com/categories/9097e95f.png',
        ];

        $res = $this->actingAs($admin)->postJson('/api/v1/admin/categories', $payload);
        $res->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.name', 'test category new one')
            ->assertJsonPath('data.parentId', $parent->public_id)
            ->assertJsonPath('data.parentName', 'Hair Accessories Parent');
    }

    public function test_demo_2_payload(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $payload = [
            'name' => 'DEMO 2',
            'slug' => 'DEM',
            'image' => 'https://cdn.sonaraa.com/categories/hair.jpg',
            'bannerImage' => 'https://cdn.sonaraa.com/categories/hair-banner.jpg',
            'description' => 'Bows, claws, clips & hairbands',
            'displayOrder' => 5,
            'isActive' => true,
            'featuredInNav' => true,
            'subcategories' => [
                [
                    'name' => 'demo',
                    'slug' => 'demo-23',
                ],
            ],
        ];

        $res = $this->actingAs($admin)->postJson('/api/v1/admin/categories', $payload);
        $res->assertCreated();
    }
}
