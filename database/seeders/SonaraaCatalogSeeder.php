<?php

namespace Database\Seeders;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductSpecification;
use App\Models\ProductVariant;
use App\Models\Tag;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class SonaraaCatalogSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Categories
        $categoriesData = [
            [
                'name' => 'Earrings',
                'slug' => 'earrings',
                'description' => '18K Gold Plated waterproof hoops, dainty studs, and sculptural huggies.',
                'image' => 'https://images.unsplash.com/photo-1599643477877-530eb83abc8e?auto=format&fit=crop&w=600&q=80',
                'display_order' => 1,
            ],
            [
                'name' => 'Necklaces',
                'slug' => 'necklaces',
                'description' => 'Anti-tarnish chains, layered chokers, and signature solitaire pendants.',
                'image' => 'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=600&q=80',
                'display_order' => 2,
            ],
            [
                'name' => 'Bracelets',
                'slug' => 'bracelets',
                'description' => 'Tennis bracelets, paperclip chains, and cuffs crafted for everyday luxury.',
                'image' => 'https://images.unsplash.com/photo-1611591475870-077a7d451cb9?auto=format&fit=crop&w=600&q=80',
                'display_order' => 3,
            ],
            [
                'name' => 'Rings',
                'slug' => 'rings',
                'description' => 'Adjustable signet rings, eternity zircon bands, and chunky dome statement rings.',
                'image' => 'https://images.unsplash.com/photo-1605100804763-247f67b3557e?auto=format&fit=crop&w=600&q=80',
                'display_order' => 4,
            ],
            [
                'name' => 'Anti-Tarnish Sets',
                'slug' => 'sets',
                'description' => 'Coordinated necklace, earring, and bracelet sets at festive bundle pricing.',
                'image' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=600&q=80',
                'display_order' => 5,
            ],
            [
                'name' => 'Hair Accessories',
                'slug' => 'hair-accessories',
                'description' => 'French velvet bows, crystal claw clips, and pearl barrettes.',
                'image' => 'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=600&q=80',
                'display_order' => 6,
            ],
            [
                'name' => 'Anklets',
                'slug' => 'anklets',
                'description' => 'Dainty waterproof anklets designed for poolside elegance and beach vacations.',
                'image' => 'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=600&q=80',
                'display_order' => 7,
            ],
        ];

        $categoryMap = [];
        foreach ($categoriesData as $c) {
            $cat = Category::updateOrCreate(
                ['slug' => $c['slug']],
                [
                    'name' => $c['name'],
                    'description' => $c['description'],
                    'image' => $c['image'],
                    'display_order' => $c['display_order'],
                    'is_active' => true,
                    'featured_in_nav' => true,
                ]
            );
            $categoryMap[$c['slug']] = $cat;
        }

        // 2. Brand
        $brand = Brand::firstOrCreate(
            ['slug' => 'sonaraa'],
            ['name' => 'Sonaraa.', 'is_active' => true]
        );

        // 3. Tags
        $tagNames = [
            'exclusive' => 'Exclusive',
            'bestseller' => 'Bestseller',
            'new-arrival' => 'New Arrival',
            'anti-tarnish' => 'Anti Tarnish',
            'trending' => 'Trending',
            'sale' => 'Sale',
            'featured' => 'Featured',
            'waterproof' => 'Waterproof',
            'hypoallergenic' => 'Hypoallergenic',
        ];

        $tagMap = [];
        foreach ($tagNames as $slug => $name) {
            $tagMap[$slug] = Tag::firstOrCreate(['slug' => $slug], ['name' => $name]);
        }

        // 4. Default Warehouse
        $warehouse = Warehouse::firstOrCreate(
            ['code' => 'MAIN'],
            ['name' => 'Sonaraa Central Warehouse', 'is_default' => true, 'is_active' => true]
        );

        // 5. Products Covering All Scenarios
        $productsData = [
            // Scenario 1: Bestseller, High Stock, 2 Variants
            [
                'name' => 'Clover Mother of Pearl Pendant Necklace',
                'slug' => 'clover-mother-of-pearl-pendant-necklace',
                'sku' => 'SON-JW-101',
                'category_slug' => 'necklaces',
                'tags' => ['bestseller', 'anti-tarnish', 'featured'],
                'mrp' => 999.00,
                'selling_price' => 299.00,
                'sale_price' => 279.00,
                'rating' => 4.90,
                'review_count' => 128,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Our #1 most-loved motif necklace. Features a genuine iridescent mother-of-pearl clover framed in 18K real gold PVD plating.',
                'description' => 'Engineered with medical-grade 316L stainless steel and finished with an ultra-durable 18K real gold PVD vacuum coating. Completely waterproof, sweatproof, and perfume-resistant.',
                'hover_image' => 'https://images.unsplash.com/photo-1599643477877-530eb83abc8e?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80',
                    'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Yellow Gold', 'sku' => 'SON-JW-101-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 279.00, 'mrp' => 999.00, 'stock' => 85],
                    ['name' => '18K Rose Gold', 'sku' => 'SON-JW-101-RG', 'color_name' => 'Rose Gold', 'color_hex' => '#B76E79', 'price' => 279.00, 'mrp' => 999.00, 'stock' => 45],
                ],
            ],

            // Scenario 2: Trending, Low Stock Alert (quantity = 3 <= threshold 5)
            [
                'name' => 'Chunky Twisted Croissant Hoop Earrings',
                'slug' => 'chunky-twisted-croissant-hoop-earrings',
                'sku' => 'SON-JW-102',
                'category_slug' => 'earrings',
                'tags' => ['trending', 'anti-tarnish'],
                'mrp' => 699.00,
                'selling_price' => 199.00,
                'sale_price' => 199.00,
                'rating' => 4.80,
                'review_count' => 64,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Sculptural, lightweight Parisian-style croissant hoops. Comfortable latch-back closure.',
                'description' => 'Hollow interior for all-day weightless comfort. Plated in high-luster 18K yellow gold that never fades in the shower.',
                'hover_image' => 'https://images.unsplash.com/photo-1630019852942-f89202989a59?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Yellow Gold', 'sku' => 'SON-JW-102-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 199.00, 'mrp' => 699.00, 'stock' => 3], // LOW STOCK TRIGGER
                ],
            ],

            // Scenario 3: Exclusive, Out of Stock (quantity = 0)
            [
                'name' => 'Dainty Baguette Solitaire Tennis Bracelet',
                'slug' => 'dainty-baguette-solitaire-tennis-bracelet',
                'sku' => 'SON-JW-103',
                'category_slug' => 'bracelets',
                'tags' => ['exclusive', 'anti-tarnish'],
                'mrp' => 1299.00,
                'selling_price' => 399.00,
                'sale_price' => 399.00,
                'rating' => 5.00,
                'review_count' => 42,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Precision cut AAAAA cubic zirconia baguettes set in a seamless flexible anti-tarnish link.',
                'description' => 'Each stone is hand-set with double safety clasp. Hypoallergenic and nickel-free.',
                'hover_image' => 'https://images.unsplash.com/photo-1611591475870-077a7d451cb9?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1611591475870-077a7d451cb9?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Yellow Gold', 'sku' => 'SON-JW-103-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 399.00, 'mrp' => 1299.00, 'stock' => 0], // OUT OF STOCK
                ],
            ],

            // Scenario 4: Under ₹99 Steal Store Item
            [
                'name' => 'Minimalist French Velvet Pearl Bow Hair Clip',
                'slug' => 'minimalist-french-velvet-pearl-bow-hair-clip',
                'sku' => 'SON-JW-104',
                'category_slug' => 'hair-accessories',
                'tags' => ['sale', 'trending'],
                'mrp' => 349.00,
                'selling_price' => 99.00,
                'sale_price' => 99.00,
                'rating' => 4.65,
                'review_count' => 88,
                'status' => 'active',
                'low_stock_threshold' => 10,
                'short_description' => 'Luxe plush black velvet oversized bow clip with freshwater drop pearl accent.',
                'description' => 'French-girl hair aesthetic at an unbeatable budget steal price. Strong alligator grip teeth.',
                'hover_image' => 'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => 'Midnight Black', 'sku' => 'SON-JW-104-BLK', 'color_name' => 'Black', 'color_hex' => '#000000', 'price' => 99.00, 'mrp' => 349.00, 'stock' => 120],
                ],
            ],

            // Scenario 5: Under ₹199 Dainty Finds
            [
                'name' => 'Waterproof Snake Bone Herringbone Chain',
                'slug' => 'waterproof-snake-bone-herringbone-chain',
                'sku' => 'SON-JW-105',
                'category_slug' => 'necklaces',
                'tags' => ['bestseller', 'waterproof', 'anti-tarnish'],
                'mrp' => 699.00,
                'selling_price' => 199.00,
                'sale_price' => 189.00,
                'rating' => 4.95,
                'review_count' => 312,
                'status' => 'active',
                'low_stock_threshold' => 10,
                'short_description' => 'Silky flat 3mm snake chain that glides seamlessly over the collarbone.',
                'description' => 'Tangle-free, liquid gold feel. Shower, swim, and workout without taking it off.',
                'hover_image' => 'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Yellow Gold (40cm + 5cm)', 'sku' => 'SON-JW-105-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 189.00, 'mrp' => 699.00, 'stock' => 150],
                    ['name' => 'Platinum Silver (40cm + 5cm)', 'sku' => 'SON-JW-105-SV', 'color_name' => 'Silver', 'color_hex' => '#C0C0C0', 'price' => 189.00, 'mrp' => 699.00, 'stock' => 75],
                ],
            ],

            // Scenario 6: Under ₹299 Daily Luxuries
            [
                'name' => 'Textured 18K Dome Statement Ring',
                'slug' => 'textured-18k-dome-statement-ring',
                'sku' => 'SON-JW-106',
                'category_slug' => 'rings',
                'tags' => ['trending', 'anti-tarnish'],
                'mrp' => 899.00,
                'selling_price' => 299.00,
                'sale_price' => 269.00,
                'rating' => 4.85,
                'review_count' => 54,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Bold organic ridged dome ring with smooth mirror-polished comfort interior.',
                'description' => 'Adjustable open-band sizing fits fingers US 6 to US 9 comfortably.',
                'hover_image' => 'https://images.unsplash.com/photo-1605100804763-247f67b3557e?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1605100804763-247f67b3557e?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Yellow Gold (Adjustable)', 'sku' => 'SON-JW-106-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 269.00, 'mrp' => 899.00, 'stock' => 60],
                ],
            ],

            // Scenario 7: Under ₹399 Signature Pieces
            [
                'name' => 'Celestial Layered Star & Moon Choker Set',
                'slug' => 'celestial-layered-star-moon-choker-set',
                'sku' => 'SON-JW-107',
                'category_slug' => 'necklaces',
                'tags' => ['exclusive', 'new-arrival'],
                'mrp' => 1199.00,
                'selling_price' => 399.00,
                'sale_price' => 349.00,
                'rating' => 4.90,
                'review_count' => 39,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Two connected delicate chains adorned with shimmering micro-pave celestial charms.',
                'description' => 'Pre-layered aesthetic that never tangles thanks to our dual-ring clasp system.',
                'hover_image' => 'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Gold', 'sku' => 'SON-JW-107-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 349.00, 'mrp' => 1199.00, 'stock' => 35],
                ],
            ],

            // Scenario 8: Under ₹499 Premium Edit
            [
                'name' => 'Imperial Emerald Cut Solitaire Tennis Necklace',
                'slug' => 'imperial-emerald-cut-solitaire-tennis-necklace',
                'sku' => 'SON-JW-108',
                'category_slug' => 'necklaces',
                'tags' => ['exclusive', 'featured'],
                'mrp' => 1499.00,
                'selling_price' => 499.00,
                'sale_price' => 449.00,
                'rating' => 4.92,
                'review_count' => 76,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'A royal centerpiece of vivid emerald-green cut stone surrounded by a diamond halo.',
                'description' => 'High-fashion runway statement piece made for festive parties and wedding receptions.',
                'hover_image' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => 'Emerald Green / 18K Gold', 'sku' => 'SON-JW-108-EM', 'color_name' => 'Emerald Gold', 'color_hex' => '#097969', 'price' => 449.00, 'mrp' => 1499.00, 'stock' => 28],
                ],
            ],

            // Scenario 9: High-End Royal Kundan Festive Set
            [
                'name' => 'Royal Heritage Kundan & Pearl Choker Set',
                'slug' => 'royal-heritage-kundan-pearl-choker-set',
                'sku' => 'SON-JW-109',
                'category_slug' => 'sets',
                'tags' => ['exclusive', 'featured'],
                'mrp' => 3499.00,
                'selling_price' => 1299.00,
                'sale_price' => 1199.00,
                'rating' => 4.98,
                'review_count' => 95,
                'status' => 'active',
                'low_stock_threshold' => 3,
                'short_description' => 'Bridal-grade micro Kundan choker accompanied by matching chandelier earrings.',
                'description' => 'Handcrafted by generational artisans with fine meenakari work on reverse side and cluster pearls.',
                'hover_image' => 'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => 'Bridal Gold & Pearl', 'sku' => 'SON-JW-109-BG', 'color_name' => 'Gold & Pearl', 'color_hex' => '#FDF4DC', 'price' => 1199.00, 'mrp' => 3499.00, 'stock' => 15],
                ],
            ],

            // Scenario 10: Waterproof Anklet
            [
                'name' => 'Waterproof Figaro Link Chain Anklet',
                'slug' => 'waterproof-figaro-link-chain-anklet',
                'sku' => 'SON-JW-110',
                'category_slug' => 'anklets',
                'tags' => ['waterproof', 'anti-tarnish'],
                'mrp' => 499.00,
                'selling_price' => 149.00,
                'sale_price' => 149.00,
                'rating' => 4.78,
                'review_count' => 48,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Italian Figaro pattern chain anklet with secure lobster clasp.',
                'description' => 'Wear to the beach, sea, or pool without worrying about tarnishing or green skin.',
                'hover_image' => 'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Yellow Gold', 'sku' => 'SON-JW-110-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 149.00, 'mrp' => 499.00, 'stock' => 80],
                ],
            ],

            // Scenario 11: Baroque Pearl Huggies
            [
                'name' => 'Baroque Freshwater Pearl Drop Huggie Earrings',
                'slug' => 'baroque-freshwater-pearl-drop-huggie-earrings',
                'sku' => 'SON-JW-111',
                'category_slug' => 'earrings',
                'tags' => ['trending', 'new-arrival'],
                'mrp' => 799.00,
                'selling_price' => 249.00,
                'sale_price' => 229.00,
                'rating' => 4.88,
                'review_count' => 61,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Genuine cultured natural baroque pearls suspended from polished 18K gold huggies.',
                'description' => 'Each pearl has a unique organic silhouette. Removable charms offer 2-in-1 styling.',
                'hover_image' => 'https://images.unsplash.com/photo-1599643477877-530eb83abc8e?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1599643477877-530eb83abc8e?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Gold / Natural Pearl', 'sku' => 'SON-JW-111-PL', 'color_name' => 'Gold Pearl', 'color_hex' => '#F8F6F0', 'price' => 229.00, 'mrp' => 799.00, 'stock' => 50],
                ],
            ],

            // Scenario 12: Eternity Ring
            [
                'name' => 'Double Band Pave Zircon Eternity Ring',
                'slug' => 'double-band-pave-zircon-eternity-ring',
                'sku' => 'SON-JW-112',
                'category_slug' => 'rings',
                'tags' => ['bestseller', 'anti-tarnish'],
                'mrp' => 599.00,
                'selling_price' => 199.00,
                'sale_price' => 179.00,
                'rating' => 4.82,
                'review_count' => 104,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Two intertwining bands of pave CZ crystals creating an illusion of effortless ring stacking.',
                'description' => 'Comfort-fit band engineered for non-snag daily wear. Won’t turn your finger green.',
                'hover_image' => 'https://images.unsplash.com/photo-1605100804763-247f67b3557e?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1605100804763-247f67b3557e?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Yellow Gold', 'sku' => 'SON-JW-112-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 179.00, 'mrp' => 599.00, 'stock' => 90],
                ],
            ],

            // Scenario 13: Sale Item
            [
                'name' => 'Gold Plated Butterfly Charm Bracelet',
                'slug' => 'gold-plated-butterfly-charm-bracelet',
                'sku' => 'SON-JW-113',
                'category_slug' => 'bracelets',
                'tags' => ['sale', 'trending'],
                'mrp' => 499.00,
                'selling_price' => 129.00,
                'sale_price' => 129.00,
                'rating' => 4.70,
                'review_count' => 33,
                'status' => 'active',
                'low_stock_threshold' => 5,
                'short_description' => 'Playful laser-cut butterfly charms dangling from an adjustable cable chain.',
                'description' => 'Special clearance deal, perfect for gifting and layering with delicate cuffs.',
                'hover_image' => 'https://images.unsplash.com/photo-1611591475870-077a7d451cb9?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1611591475870-077a7d451cb9?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Gold', 'sku' => 'SON-JW-113-YG', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 129.00, 'mrp' => 499.00, 'stock' => 40],
                ],
            ],

            // Scenario 14: Draft Status (Testing Admin vs Storefront filtering)
            [
                'name' => 'Astral Constellation Medallion Layered Necklace',
                'slug' => 'astral-constellation-medallion-layered-necklace',
                'sku' => 'SON-JW-114',
                'category_slug' => 'necklaces',
                'tags' => ['new-arrival'],
                'mrp' => 899.00,
                'selling_price' => 349.00,
                'sale_price' => 349.00,
                'rating' => 0.00,
                'review_count' => 0,
                'status' => 'draft', // DRAFT STATUS
                'low_stock_threshold' => 5,
                'short_description' => 'Unreleased prototype featuring the zodiac constellations in diamond pave.',
                'description' => 'Scheduled for official launch next month. Visible in Admin CMS, hidden from Storefront.',
                'hover_image' => 'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=600&q=80',
                'images' => [
                    'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80',
                ],
                'variants' => [
                    ['name' => '18K Gold Prototype', 'sku' => 'SON-JW-114-DRF', 'color_name' => 'Yellow Gold', 'color_hex' => '#FFD700', 'price' => 349.00, 'mrp' => 899.00, 'stock' => 10],
                ],
            ],
        ];

        foreach ($productsData as $pData) {
            $product = Product::updateOrCreate(
                ['slug' => $pData['slug']],
                [
                    'brand_id' => $brand->id,
                    'name' => $pData['name'],
                    'sku' => $pData['sku'],
                    'mrp' => $pData['mrp'],
                    'selling_price' => $pData['selling_price'],
                    'sale_price' => $pData['sale_price'],
                    'rating' => $pData['rating'],
                    'review_count' => $pData['review_count'],
                    'status' => $pData['status'],
                    'low_stock_threshold' => $pData['low_stock_threshold'],
                    'short_description' => $pData['short_description'],
                    'description' => $pData['description'],
                    'hover_image' => $pData['hover_image'],
                    'highlights' => [
                        '100% Anti-Tarnish Guaranteed',
                        '18K Real Gold PVD Coating',
                        'Waterproof, Sweatproof & Gym Safe',
                        'Nickel-Free & Hypoallergenic',
                    ],
                    'shipping' => [
                        'free_shipping' => $pData['selling_price'] >= 499,
                        'estimated_days' => '2-4 Business Days',
                    ],
                    'seo' => [
                        'meta_title' => $pData['name'] . ' | Sonaraa Anti-Tarnish Jewellery',
                        'meta_description' => $pData['short_description'],
                    ],
                ]
            );

            // Link Category
            if (isset($categoryMap[$pData['category_slug']])) {
                $product->categories()->syncWithoutDetaching([$categoryMap[$pData['category_slug']]->id]);
            }

            // Link Tags
            $tagIds = [];
            foreach ($pData['tags'] as $tSlug) {
                if (isset($tagMap[$tSlug])) {
                    $tagIds[] = $tagMap[$tSlug]->id;
                }
            }
            $product->tags()->sync($tagIds);

            // Specifications
            ProductSpecification::where('product_id', $product->id)->delete();
            $specs = [
                ['key' => 'Base Metal', 'value' => '316L Surgical Stainless Steel', 'order' => 1],
                ['key' => 'Plating', 'value' => '18K Real Gold PVD Vapor Deposition', 'order' => 2],
                ['key' => 'Finish', 'value' => 'High-Mirror Anti-Tarnish Polish', 'order' => 3],
                ['key' => 'Water Resistance', 'value' => '100% Shower, Pool & Gym Safe', 'order' => 4],
                ['key' => 'Hypoallergenic', 'value' => 'Lead-Free & Nickel-Free', 'order' => 5],
            ];
            foreach ($specs as $sp) {
                ProductSpecification::create([
                    'product_id' => $product->id,
                    'specification_key' => $sp['key'],
                    'specification_value' => $sp['value'],
                    'display_order' => $sp['order'],
                ]);
            }

            // Variants & Inventory
            foreach ($pData['variants'] as $vData) {
                $variant = ProductVariant::updateOrCreate(
                    ['sku' => $vData['sku']],
                    [
                        'product_id' => $product->id,
                        'name' => $vData['name'],
                        'color_name' => $vData['color_name'],
                        'color_hex' => $vData['color_hex'],
                        'price' => $vData['price'],
                        'mrp' => $vData['mrp'],
                        'status' => $vData['stock'] <= 0 ? 'out_of_stock' : 'in_stock',
                    ]
                );

                Inventory::updateOrCreate(
                    [
                        'product_variant_id' => $variant->id,
                        'warehouse_id' => $warehouse->id,
                    ],
                    [
                        'available_quantity' => $vData['stock'],
                        'reserved_quantity' => 0,
                        'low_stock_threshold' => $pData['low_stock_threshold'],
                    ]
                );
            }

            // Images
            ProductImage::where('product_id', $product->id)->delete();
            foreach ($pData['images'] as $idx => $imgUrl) {
                ProductImage::create([
                    'product_id' => $product->id,
                    'url' => $imgUrl,
                    'alt_text' => $product->name,
                    'display_order' => $idx + 1,
                    'is_hover' => $idx === 1,
                ]);
            }
        }
    }
}
