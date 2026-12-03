<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Campaign;
use App\Models\Coupon;
use App\Models\HeroSlide;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Testimonial;
use Illuminate\Database\Seeder;

class SonaraaCmsSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Announcements
        $announcements = [
            [
                'highlight_text' => 'NEW',
                'text' => 'Buy 8 pieces for ₹799 with coupon FLAT8 🎁 + Free velvet travel pouch',
                'link_text' => 'Check Offer',
                'link' => '/shop',
                'display_order' => 1,
                'is_active' => true,
            ],
            [
                'highlight_text' => 'FREE SHIPPING',
                'text' => 'Free Express Delivery across India on all prepaid orders ₹499+ 🚚',
                'link_text' => 'Learn More',
                'link' => '/collections/anti-tarnish',
                'display_order' => 2,
                'is_active' => true,
            ],
            [
                'highlight_text' => '100% WATERPROOF',
                'text' => 'Shower, swim & workout safe. 18K Real Gold PVD Coating with 1 Year Guarantee',
                'link_text' => 'Read Guarantee',
                'link' => '/shop',
                'display_order' => 3,
                'is_active' => true,
            ],
        ];

        foreach ($announcements as $a) {
            Announcement::updateOrCreate(
                ['text' => $a['text']],
                $a
            );
        }

        // 2. Hero Slides
        $slides = [
            [
                'badge_text' => 'FESTIVE EDIT',
                'title' => 'Elegance Lives Forever',
                'subtitle' => '18K Real Gold Plated Anti-Tarnish Jewellery — 100% Shower, Pool & Gym Safe.',
                'desktop_image' => 'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=1920&q=85',
                'mobile_image' => 'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=800&q=85',
                'cta_text' => 'Shop Now',
                'cta_link' => '/shop',
                'display_order' => 1,
                'is_active' => true,
            ],
            [
                'badge_text' => 'NEW ARRIVALS',
                'title' => 'Fresh Off The Lathe',
                'subtitle' => 'Hand-finished 18K solid gold plated heirlooms crafted in limited micro-batches.',
                'desktop_image' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=1920&q=85',
                'mobile_image' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=800&q=85',
                'cta_text' => 'Explore Collection',
                'cta_link' => '/collections/exclusive',
                'display_order' => 2,
                'is_active' => true,
            ],
            [
                'badge_text' => 'SPECIAL COMBO',
                'title' => 'Buy 8 Jewels @ ₹799',
                'subtitle' => 'Special celebratory bundle offer. Use coupon code FLAT8 at checkout + Free Mystery Gift.',
                'desktop_image' => 'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=1920&q=85',
                'mobile_image' => 'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=85',
                'cta_text' => 'Grab The Box',
                'cta_link' => '/collections/bestsellers',
                'display_order' => 3,
                'is_active' => true,
            ],
        ];

        foreach ($slides as $s) {
            HeroSlide::updateOrCreate(
                ['title' => $s['title']],
                $s
            );
        }

        // 3. Homepage Sections
        $sections = [
            [
                'key' => 'exclusive',
                'title' => 'Fresh Off The Lathe',
                'subtitle' => 'Sonaraa Exclusive Collection — Hand-finished 18K solid gold plated heirlooms in limited micro-batches',
                'product_count' => 8,
                'display_order' => 1,
                'filter_type' => 'tag',
                'filter_value' => 'exclusive',
            ],
            [
                'key' => 'trending',
                'title' => 'Trending Accessories',
                'subtitle' => 'Curated Viral Edits — What fashion editors and celebrities are wearing this week',
                'product_count' => 8,
                'display_order' => 2,
                'filter_type' => 'tag',
                'filter_value' => 'trending',
            ],
            [
                'key' => 'bestsellers',
                'title' => "Everyone's Favorites",
                'subtitle' => 'Rated 4.9/5 by 25,000+ Indian Women — Everyday anti-tarnish staples our community loves',
                'product_count' => 8,
                'display_order' => 3,
                'filter_type' => 'tag',
                'filter_value' => 'bestseller',
            ],
            [
                'key' => 'anti-tarnish',
                'title' => 'Lifetime Polish Guarantee',
                'subtitle' => 'Anti-Tarnish Collection — 100% Shower, Pool & Gym Safe with 18K Real Gold PVD Coating',
                'product_count' => 8,
                'display_order' => 4,
                'filter_type' => 'tag',
                'filter_value' => 'anti-tarnish',
            ],
            [
                'key' => 'hair-accessories',
                'title' => 'French Girl Aesthetic',
                'subtitle' => 'Velvet bows, crystal claw clips, and pearl barrettes for effortless hairstyle glamour',
                'product_count' => 8,
                'display_order' => 5,
                'filter_type' => 'category',
                'filter_value' => 'hair-accessories',
            ],
        ];

        foreach ($sections as $sec) {
            HomepageSection::updateOrCreate(['key' => $sec['key']], $sec);
        }

        // 4. Testimonials
        $testimonials = [
            [
                'author_name' => 'Ayesha Khan',
                'location' => 'Mumbai, Maharashtra',
                'rating' => 5,
                'content' => 'I literally took a shower and went swimming with the clover necklace and snake chain — ZERO tarnishing! It looks like real 18K solid gold.',
                'display_order' => 1,
                'is_active' => true,
            ],
            [
                'author_name' => 'Riya Sharma',
                'location' => 'Bengaluru, Karnataka',
                'rating' => 5,
                'content' => 'The quality for ₹199–₹299 is UNREAL. You would easily pay ₹2,500+ in retail malls for this exact same finish. Packaging was gorgeous too!',
                'display_order' => 2,
                'is_active' => true,
            ],
            [
                'author_name' => 'Sneha Patel',
                'location' => 'Ahmedabad, Gujarat',
                'rating' => 5,
                'content' => 'Got the Buy 8 for ₹799 box with my bridesmaids! Each piece was pristine and came with anti-tarnish pouches. Will definitely order again.',
                'display_order' => 3,
                'is_active' => true,
            ],
            [
                'author_name' => 'Pooja Malhotra',
                'location' => 'New Delhi, Delhi',
                'rating' => 5,
                'content' => 'Super fast delivery in 2 days. The croissant hoops are weightless and the shine is stunning. Highly recommend Sonaraa!',
                'display_order' => 4,
                'is_active' => true,
            ],
        ];

        foreach ($testimonials as $t) {
            Testimonial::updateOrCreate(['author_name' => $t['author_name']], $t);
        }

        // 5. Store Settings
        $settings = [
            'brandName' => 'Sonaraa.',
            'tagline' => '100% Anti-Tarnish • 18K Real Gold PVD Everyday Luxury Jewellery',
            'freeShippingThreshold' => 499,
            'shippingFee' => 49,
            'giftBoxPrice' => 99,
            'supportEmail' => 'care@sonaraa.com',
            'supportPhone' => '+91 98765 43210',
            'instagramHandle' => '@sonaraa.jewels',
            'returnWindowDays' => 7,
            'currency' => 'INR',
            'currencySymbol' => '₹',
        ];

        foreach ($settings as $key => $val) {
            StoreSetting::setSetting($key, $val);
        }

        // 6. Coupons (Covering all scenarios: Flat, Percentage, Free Shipping, and Expired)
        $coupons = [
            [
                'code' => 'FLAT8',
                'description' => 'Buy 8 Jewels @ ₹799 — Flat ₹100 OFF + Free Surprise Gift',
                'discount_type' => 'flat',
                'discount_value' => 100.00,
                'min_order_value' => 799.00,
                'max_discount' => null,
                'usage_limit' => 10000,
                'used_count' => 421,
                'valid_from' => now()->subMonth(),
                'valid_until' => now()->addYear(),
                'is_active' => true,
            ],
            [
                'code' => 'FLAT15',
                'description' => 'VIP Welcome Offer — 15% OFF on your first jewellery order',
                'discount_type' => 'percentage',
                'discount_value' => 15.00,
                'min_order_value' => 499.00,
                'max_discount' => 200.00,
                'usage_limit' => 5000,
                'used_count' => 88,
                'valid_from' => now()->subMonth(),
                'valid_until' => now()->addYear(),
                'is_active' => true,
            ],
            [
                'code' => 'GOLD20',
                'description' => 'Festive Special — 20% OFF on premium luxury orders over ₹999',
                'discount_type' => 'percentage',
                'discount_value' => 20.00,
                'min_order_value' => 999.00,
                'max_discount' => 300.00,
                'usage_limit' => 1000,
                'used_count' => 14,
                'valid_from' => now()->subWeek(),
                'valid_until' => now()->addMonths(6),
                'is_active' => true,
            ],
            [
                'code' => 'FREESHIP',
                'description' => 'Free Shipping coupon for any order value',
                'discount_type' => 'flat',
                'discount_value' => 49.00,
                'min_order_value' => 0.00,
                'max_discount' => 49.00,
                'usage_limit' => 2000,
                'used_count' => 19,
                'valid_from' => now()->subMonth(),
                'valid_until' => now()->addYear(),
                'is_active' => true,
            ],
            [
                'code' => 'EXPIRED50',
                'description' => 'Expired Summer Sale Coupon (tests validation of expired coupons)',
                'discount_type' => 'percentage',
                'discount_value' => 50.00,
                'min_order_value' => 199.00,
                'max_discount' => 500.00,
                'usage_limit' => 100,
                'used_count' => 100,
                'valid_from' => now()->subYear(),
                'valid_until' => now()->subMonth(), // EXPIRED
                'is_active' => false,
            ],
        ];

        foreach ($coupons as $cpn) {
            Coupon::updateOrCreate(
                ['code' => $cpn['code']],
                $cpn
            );
        }

        // 7. Budget Campaigns & Product Pivot Linking
        $campaignData = [
            [
                'slug' => 'under-99',
                'title' => 'Under ₹99 Steal Store',
                'discount_percentage' => 70,
                'products' => ['minimalist-french-velvet-pearl-bow-hair-clip'],
            ],
            [
                'slug' => 'under-199',
                'title' => 'Under ₹199 Dainty Finds',
                'discount_percentage' => 60,
                'products' => [
                    'waterproof-snake-bone-herringbone-chain',
                    'chunky-twisted-croissant-hoop-earrings',
                    'double-band-pave-zircon-eternity-ring',
                    'gold-plated-butterfly-charm-bracelet',
                    'waterproof-figaro-link-chain-anklet',
                ],
            ],
            [
                'slug' => 'under-299',
                'title' => 'Under ₹299 Daily Luxuries',
                'discount_percentage' => 50,
                'products' => [
                    'clover-mother-of-pearl-pendant-necklace',
                    'textured-18k-dome-statement-ring',
                    'baroque-freshwater-pearl-drop-huggie-earrings',
                ],
            ],
            [
                'slug' => 'under-399',
                'title' => 'Under ₹399 Signature Pieces',
                'discount_percentage' => 45,
                'products' => [
                    'celestial-layered-star-moon-choker-set',
                    'dainty-baguette-solitaire-tennis-bracelet',
                ],
            ],
            [
                'slug' => 'under-499',
                'title' => 'Under ₹499 Premium Edit',
                'discount_percentage' => 40,
                'products' => [
                    'imperial-emerald-cut-solitaire-tennis-necklace',
                ],
            ],
            [
                'slug' => 'under-599',
                'title' => 'Under ₹599 Solitaire Luxe',
                'discount_percentage' => 35,
                'products' => [
                    'imperial-emerald-cut-solitaire-tennis-necklace',
                    'celestial-layered-star-moon-choker-set',
                ],
            ],
        ];

        foreach ($campaignData as $idx => $cData) {
            $campaign = Campaign::updateOrCreate(
                ['slug' => $cData['slug']],
                [
                    'title' => $cData['title'],
                    'description' => 'Curated budget jewellery store with 18K gold finish.',
                    'banner_desktop' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=1600&q=80',
                    'status' => 'active',
                    'discount_percentage' => $cData['discount_percentage'],
                    'display_order' => $idx + 1,
                ]
            );

            // Attach products
            $productIds = [];
            foreach ($cData['products'] as $pOrder => $pSlug) {
                $p = Product::where('slug', $pSlug)->first();
                if ($p) {
                    $productIds[$p->id] = ['display_order' => $pOrder + 1];
                }
            }
            if (!empty($productIds)) {
                $campaign->products()->sync($productIds);
            }
        }
    }
}
