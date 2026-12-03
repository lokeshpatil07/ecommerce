<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\HeroSlide;
use App\Models\Product;
use App\Models\Testimonial;
use App\Support\MediaHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_media_helper_transforms_all_image_paths_to_public_urls(): void
    {
        // 1. External URL should remain absolute
        $unsplash = 'https://images.unsplash.com/photo-1599643477877-530eb83abc8e';
        $this->assertEquals($unsplash, MediaHelper::publicUrl($unsplash));

        // 2. Relative storage path without leading slash
        $relativePath = 'media/products/gold-ring.webp';
        $publicUrl = MediaHelper::publicUrl($relativePath);
        $this->assertStringStartsWith('http', $publicUrl);
        $this->assertStringContainsString('/storage/media/products/gold-ring.webp', $publicUrl);

        // 3. Relative path with /storage/ prefix
        $withStorage = '/storage/media/categories/necklaces.jpg';
        $this->assertEquals($publicUrl = MediaHelper::publicUrl($withStorage), MediaHelper::publicUrl('media/categories/necklaces.jpg'));
        $this->assertStringStartsWith('http', $publicUrl);
        $this->assertStringNotContainsString('/storage/storage/', $publicUrl);

        // 4. Null and empty strings
        $this->assertNull(MediaHelper::publicUrl(null));
        $this->assertNull(MediaHelper::publicUrl(''));
        $this->assertNull(MediaHelper::publicUrl('   '));

        // 5. Array of images
        $urls = MediaHelper::publicUrls([
            'media/products/front.jpg',
            'https://cdn.example.com/side.jpg',
            null,
            '',
        ]);
        $this->assertCount(2, $urls);
        $this->assertStringStartsWith('http', $urls[0]);
        $this->assertEquals('https://cdn.example.com/side.jpg', $urls[1]);
    }

    public function test_products_endpoint_returns_public_urls_for_all_images(): void
    {
        $product = Product::create([
            'name' => '18K Gold Solitaire Ring',
            'slug' => '18k-gold-solitaire-ring',
            'sku' => 'RNG-001',
            'selling_price' => 299,
            'mrp' => 599,
            'status' => 'active',
            'hover_image' => 'media/products/ring-hover.jpg', // stored as relative path
        ]);

        $product->images()->create([
            'url' => 'media/products/ring-main.jpg', // stored as relative path
            'display_order' => 0,
            'is_hover' => false,
        ]);

        $product->variants()->create([
            'name' => 'Size 6',
            'sku' => 'RNG-001-6',
            'price' => 299,
            'images' => ['media/products/ring-variant.jpg'], // stored as relative path
        ]);

        $response = $this->getJson('/api/v1/products/' . $product->slug);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $data = $response->json('data');

        // Verify hoverImage is publicly accessible URL
        $this->assertStringStartsWith('http', $data['hoverImage']);
        $this->assertStringContainsString('/storage/media/products/ring-hover.jpg', $data['hoverImage']);

        // Verify main images are publicly accessible URLs
        $this->assertNotEmpty($data['images']);
        foreach ($data['images'] as $imgUrl) {
            $this->assertStringStartsWith('http', $imgUrl);
            $this->assertStringContainsString('/storage/media/products/ring-main.jpg', $imgUrl);
        }

        // Verify variant images are publicly accessible URLs
        $this->assertNotEmpty($data['variants'][0]['images']);
        foreach ($data['variants'][0]['images'] as $vUrl) {
            $this->assertStringStartsWith('http', $vUrl);
            $this->assertStringContainsString('/storage/media/products/ring-variant.jpg', $vUrl);
        }
    }

    public function test_categories_endpoint_returns_public_urls(): void
    {
        Category::create([
            'name' => 'Earrings',
            'slug' => 'earrings',
            'image' => 'media/categories/earrings.jpg',
            'banner_image' => '/storage/media/categories/banner.jpg',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/categories/earrings');

        $response->assertOk();
        $cat = $response->json('data');

        $this->assertStringStartsWith('http', $cat['image']);
        $this->assertStringContainsString('/storage/media/categories/earrings.jpg', $cat['image']);

        $this->assertStringStartsWith('http', $cat['bannerImage']);
        $this->assertStringContainsString('/storage/media/categories/banner.jpg', $cat['bannerImage']);
    }

    public function test_homepage_endpoint_returns_public_urls_for_hero_and_testimonials(): void
    {
        HeroSlide::create([
            'title' => 'Festive Collection',
            'desktop_image' => 'media/heroes/festive-desk.webp',
            'mobile_image' => 'media/heroes/festive-mob.webp',
            'is_active' => true,
            'display_order' => 1,
        ]);

        Testimonial::create([
            'author_name' => 'Pooja R.',
            'content' => 'Exceptional finish and luster!',
            'rating' => 5,
            'author_image' => 'media/testimonials/pooja.jpg',
            'is_active' => true,
        ]);

        $response = $this->getJson('/api/v1/homepage');

        $response->assertOk();
        $hero = $response->json('data.heroSlides.0');
        $this->assertStringStartsWith('http', $hero['desktopImage']);
        $this->assertStringStartsWith('http', $hero['mobileImage']);

        $testimonial = $response->json('data.testimonials.0');
        $this->assertStringStartsWith('http', $testimonial['authorImage']);
    }

    public function test_public_storage_route_serves_media_file_with_cors_and_cache_headers(): void
    {
        $dir = storage_path('app/public/media/products');
        @mkdir($dir, 0777, true);
        $file = $dir . '/test-ring.png';
        file_put_contents($file, 'dummy-png-binary-content');

        try {
            $response = $this->get('/storage/media/products/test-ring.png');

            $response->assertOk()
                ->assertHeader('Content-Type', 'image/png')
                ->assertHeader('Access-Control-Allow-Origin', '*')
                ->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
        } finally {
            @unlink($file);
        }
    }
}
