<?php

namespace Database\Seeders;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Newsletter;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WishlistItem;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SonaraaOrderAndInteractionSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->info('Seeding Sonaraa orders & interactions...');

        // 1. Ensure Customer Users Exist (Self-Healing)
        $priya = $this->ensureUser('priya@example.com', 'Priya Patel', '+919812345678');
        $ananya = $this->ensureUser('ananya@example.com', 'Ananya Roy', '+919823456789');
        $sneha = $this->ensureUser('sneha@example.com', 'Sneha Kapoor', '+919834567890');
        $rohan = $this->ensureUser('rohan@example.com', 'Rohan Verma', '+919845678901');

        // 2. Ensure Key Demo Products Exist (Self-Healing)
        $clover = $this->ensureProduct(
            'clover-mother-of-pearl-pendant-necklace',
            'SON-JW-101',
            'Clover Mother of Pearl Pendant Necklace',
            999.00,
            279.00,
            'necklaces',
            'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80'
        );

        $croissant = $this->ensureProduct(
            'chunky-twisted-croissant-hoop-earrings',
            'SON-JW-102',
            'Chunky Twisted Croissant Hoop Earrings',
            699.00,
            199.00,
            'earrings',
            'https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=800&q=80'
        );

        $snake = $this->ensureProduct(
            'waterproof-snake-bone-herringbone-chain',
            'SON-JW-105',
            'Waterproof Snake Bone Herringbone Chain',
            699.00,
            189.00,
            'necklaces',
            'https://images.unsplash.com/photo-1599643478518-a784e5dc4c8f?auto=format&fit=crop&w=800&q=80'
        );

        $dome = $this->ensureProduct(
            'textured-18k-dome-statement-ring',
            'SON-JW-106',
            'Textured 18K Dome Statement Ring',
            899.00,
            269.00,
            'rings',
            'https://images.unsplash.com/photo-1605100804763-247f67b3557e?auto=format&fit=crop&w=800&q=80'
        );

        $tennis = $this->ensureProduct(
            'dainty-baguette-solitaire-tennis-bracelet',
            'SON-JW-103',
            'Dainty Baguette Solitaire Tennis Bracelet',
            1299.00,
            399.00,
            'bracelets',
            'https://images.unsplash.com/photo-1611591475870-077a7d451cb9?auto=format&fit=crop&w=800&q=80'
        );

        $velvet = $this->ensureProduct(
            'minimalist-french-velvet-pearl-bow-hair-clip',
            'SON-JW-104',
            'Minimalist French Velvet Pearl Bow Hair Clip',
            349.00,
            99.00,
            'hair-accessories',
            'https://images.unsplash.com/photo-1588850561407-ed78c282e89b?auto=format&fit=crop&w=800&q=80'
        );

        $emerald = $this->ensureProduct(
            'imperial-emerald-cut-solitaire-tennis-necklace',
            'SON-JW-108',
            'Imperial Emerald Cut Solitaire Tennis Necklace',
            1499.00,
            449.00,
            'necklaces',
            'https://images.unsplash.com/photo-1515562141207-7a88fb7ce338?auto=format&fit=crop&w=800&q=80'
        );

        $butterfly = $this->ensureProduct(
            'gold-plated-butterfly-charm-bracelet',
            'SON-JW-113',
            'Gold Plated Butterfly Charm Bracelet',
            499.00,
            129.00,
            'bracelets',
            'https://images.unsplash.com/photo-1611591475870-077a7d451cb9?auto=format&fit=crop&w=800&q=80'
        );

        // 3. Orders Covering All 5 Major Status Scenarios
        $this->command?->info('Seeding orders...');

        // Order 1: Delivered & Paid (Razorpay)
        $order1 = Order::updateOrCreate(
            ['order_number' => 'SON-849102'],
            [
                'user_id' => $priya->id,
                'subtotal' => 478.00,
                'discount_total' => 71.70, // FLAT15
                'shipping_fee' => 0.00,
                'gift_box_fee' => 0.00,
                'grand_total' => 406.30,
                'coupon_applied' => 'FLAT15',
                'shipping_address' => [
                    'name' => 'Priya Patel',
                    'phone' => '+919812345678',
                    'address_line_1' => 'Flat 402, Sea Green Heights, Worli Sea Face',
                    'address_line_2' => 'Near Nehru Planetarium',
                    'city' => 'Mumbai',
                    'state' => 'Maharashtra',
                    'pincode' => '400018',
                ],
                'payment_method' => 'razorpay',
                'payment_status' => 'paid',
                'order_status' => 'delivered',
                'tracking_number' => 'DELHIVERY84910298',
                'payment_details' => [
                    'gateway' => 'razorpay',
                    'payment_id' => 'pay_RzpDem849102',
                    'paid_at' => now()->subDays(5)->toIso8601String(),
                ],
                'created_at' => now()->subDays(6),
            ]
        );
        $this->syncOrderItem($order1, $clover, 279.00, 1);
        $this->syncOrderItem($order1, $croissant, 199.00, 1);
        $this->command?->info('  [OK] Order SON-849102 (Delivered & Paid)');

        // Order 2: Shipped & In-Transit (UPI)
        $order2 = Order::updateOrCreate(
            ['order_number' => 'SON-620194'],
            [
                'user_id' => $ananya->id,
                'subtotal' => 458.00,
                'discount_total' => 0.00,
                'shipping_fee' => 49.00,
                'gift_box_fee' => 0.00,
                'grand_total' => 507.00,
                'coupon_applied' => null,
                'shipping_address' => [
                    'name' => 'Ananya Roy',
                    'phone' => '+919823456789',
                    'address_line_1' => 'Plot 12, Indiranagar 100ft Road',
                    'address_line_2' => 'Opposite Toit Brewpub',
                    'city' => 'Bengaluru',
                    'state' => 'Karnataka',
                    'pincode' => '560038',
                ],
                'payment_method' => 'upi',
                'payment_status' => 'paid',
                'order_status' => 'shipped',
                'tracking_number' => 'BLUEDART62019432',
                'payment_details' => [
                    'gateway' => 'upi',
                    'vpa' => 'ananya@oksbi',
                    'transaction_id' => 'UPI620194002',
                ],
                'created_at' => now()->subDays(2),
            ]
        );
        $this->syncOrderItem($order2, $snake, 189.00, 1);
        $this->syncOrderItem($order2, $dome, 269.00, 1);
        $this->command?->info('  [OK] Order SON-620194 (Shipped)');

        // Order 3: Processing & Paid (Card)
        $order3 = Order::updateOrCreate(
            ['order_number' => 'SON-319582'],
            [
                'user_id' => $sneha->id,
                'subtotal' => 647.00,
                'discount_total' => 0.00,
                'shipping_fee' => 0.00,
                'gift_box_fee' => 99.00,
                'grand_total' => 746.00,
                'coupon_applied' => null,
                'shipping_address' => [
                    'name' => 'Sneha Kapoor',
                    'phone' => '+919834567890',
                    'address_line_1' => 'Villa 7, Greater Kailash Part 1',
                    'address_line_2' => 'M Block Market',
                    'city' => 'New Delhi',
                    'state' => 'Delhi',
                    'pincode' => '110048',
                ],
                'payment_method' => 'card',
                'payment_status' => 'paid',
                'order_status' => 'processing',
                'tracking_number' => null,
                'payment_details' => [
                    'card_brand' => 'Mastercard',
                    'last4' => '4421',
                ],
                'created_at' => now()->subHours(6),
            ]
        );
        $this->syncOrderItem($order3, $emerald, 449.00, 1);
        $this->syncOrderItem($order3, $velvet, 99.00, 2);
        $this->command?->info('  [OK] Order SON-319582 (Processing)');

        // Order 4: Pending Cash On Delivery (COD)
        $order4 = Order::updateOrCreate(
            ['order_number' => 'SON-192847'],
            [
                'user_id' => $rohan->id,
                'subtotal' => 129.00,
                'discount_total' => 0.00,
                'shipping_fee' => 49.00,
                'gift_box_fee' => 0.00,
                'grand_total' => 178.00,
                'coupon_applied' => null,
                'shipping_address' => [
                    'name' => 'Rohan Verma',
                    'phone' => '+919845678901',
                    'address_line_1' => 'A-301, Iscon Elegance, SG Highway',
                    'address_line_2' => 'Prahlad Nagar',
                    'city' => 'Ahmedabad',
                    'state' => 'Gujarat',
                    'pincode' => '380015',
                ],
                'payment_method' => 'cod',
                'payment_status' => 'pending',
                'order_status' => 'placed',
                'tracking_number' => null,
                'created_at' => now()->subHour(),
            ]
        );
        $this->syncOrderItem($order4, $butterfly, 129.00, 1);
        $this->command?->info('  [OK] Order SON-192847 (Placed COD)');

        // Order 5: Cancelled & Refunded
        $order5 = Order::updateOrCreate(
            ['order_number' => 'SON-501832'],
            [
                'user_id' => $priya->id,
                'subtotal' => 399.00,
                'discount_total' => 0.00,
                'shipping_fee' => 49.00,
                'gift_box_fee' => 0.00,
                'grand_total' => 448.00,
                'coupon_applied' => null,
                'shipping_address' => [
                    'name' => 'Priya Patel',
                    'phone' => '+919812345678',
                    'address_line_1' => 'Flat 402, Worli Sea Face',
                    'city' => 'Mumbai',
                    'state' => 'Maharashtra',
                    'pincode' => '400018',
                ],
                'payment_method' => 'razorpay',
                'payment_status' => 'refunded',
                'order_status' => 'cancelled',
                'tracking_number' => null,
                'payment_details' => [
                    'refund_id' => 'rfnd_Dem501832',
                    'refunded_at' => now()->subDays(3)->toIso8601String(),
                ],
                'created_at' => now()->subDays(4),
            ]
        );
        $this->syncOrderItem($order5, $tennis, 399.00, 1);
        $this->command?->info('  [OK] Order SON-501832 (Cancelled & Refunded)');

        // 4. Customer Reviews (Approved Verified + Pending Moderation)
        $this->command?->info('Seeding reviews...');

        Review::updateOrCreate(
            ['product_id' => $clover->id, 'user_id' => $priya->id],
            [
                'customer_name' => 'Priya Patel',
                'rating' => 5,
                'title' => 'Absolute perfection! Zero tarnishing in shower',
                'comment' => 'I have worn this daily for over 2 months. Showered with it, sprayed perfume, went swimming — zero green neck or fading. It shines like pure gold.',
                'date' => now()->subDays(10)->toDateString(),
                'verified_purchase' => true,
                'helpful_count' => 19,
                'is_approved' => true,
                'status' => 'approved',
            ]
        );

        Review::updateOrCreate(
            ['product_id' => $snake->id, 'user_id' => $ananya->id],
            [
                'customer_name' => 'Ananya Roy',
                'rating' => 5,
                'title' => 'Liquid gold drape on the collarbone',
                'comment' => 'So silky smooth! Does not catch hair at all. The 18K yellow gold tone is subtle and rich, not yellowy or cheap. Must-have staple!',
                'date' => now()->subDays(8)->toDateString(),
                'verified_purchase' => true,
                'helpful_count' => 14,
                'is_approved' => true,
                'status' => 'approved',
            ]
        );

        Review::updateOrCreate(
            ['product_id' => $croissant->id, 'user_id' => $sneha->id],
            [
                'customer_name' => 'Sneha Kapoor',
                'rating' => 4,
                'title' => 'Love the aesthetic, super lightweight',
                'comment' => 'Looks very classy with blazers and turtlenecks. Wish the clasp clicked slightly tighter, but otherwise 10/10 quality.',
                'date' => now()->subDays(4)->toDateString(),
                'verified_purchase' => true,
                'helpful_count' => 6,
                'is_approved' => true,
                'status' => 'approved',
            ]
        );

        // Pending Moderation Review
        Review::updateOrCreate(
            ['product_id' => $dome->id, 'user_id' => $rohan->id],
            [
                'customer_name' => 'Rohan Verma',
                'rating' => 5,
                'title' => 'Gifted to my sister, she loved it!',
                'comment' => 'Packaging in the pink pouch made it feel like a luxury designer piece. The adjustable sizing was super convenient.',
                'date' => now()->toDateString(),
                'verified_purchase' => true,
                'helpful_count' => 0,
                'is_approved' => false, // PENDING MODERATION
                'status' => 'pending',
            ]
        );
        $this->command?->info('  [OK] 4 Reviews seeded (3 Approved, 1 Pending)');

        // 5. Active Cart Items
        $this->command?->info('Seeding cart items...');
        CartItem::where('user_id', $priya->id)->delete();
        CartItem::create([
            'user_id' => $priya->id,
            'product_id' => $emerald->id,
            'product_variant_id' => $emerald->variants()->first()?->id,
            'quantity' => 1,
            'coupon_code' => 'FLAT15',
        ]);
        CartItem::create([
            'user_id' => $priya->id,
            'product_id' => $velvet->id,
            'product_variant_id' => $velvet->variants()->first()?->id,
            'quantity' => 2,
            'coupon_code' => 'FLAT15',
        ]);
        $this->command?->info('  [OK] Cart populated for Priya Patel');

        // 6. Active Wishlists
        $this->command?->info('Seeding wishlists...');
        WishlistItem::where('user_id', $priya->id)->delete();
        WishlistItem::create(['user_id' => $priya->id, 'product_id' => $dome->id]);
        WishlistItem::create(['user_id' => $priya->id, 'product_id' => $butterfly->id]);

        WishlistItem::where('user_id', $ananya->id)->delete();
        WishlistItem::create(['user_id' => $ananya->id, 'product_id' => $clover->id]);
        $this->command?->info('  [OK] Wishlists populated for Priya & Ananya');

        // 7. Newsletter Subscribers
        $this->command?->info('Seeding newsletter subscribers...');
        $subscribers = [
            ['email' => 'priya.jewel@gmail.com', 'is_subscribed' => true],
            ['email' => 'fashionblogger@mumbaistyle.in', 'is_subscribed' => true],
            ['email' => 'ananya.roy1998@outlook.com', 'is_subscribed' => true],
            ['email' => 'unsubscribed.user@example.com', 'is_subscribed' => false],
        ];

        foreach ($subscribers as $s) {
            Newsletter::updateOrCreate(
                ['email' => $s['email']],
                [
                    'is_subscribed' => $s['is_subscribed'],
                    'subscribed_at' => $s['is_subscribed'] ? now()->subDays(random_int(1, 30)) : null,
                ]
            );
            $status = $s['is_subscribed'] ? 'subscribed' : 'unsubscribed';
            $this->command?->info("  [OK] {$s['email']} ({$status})");
        }

        $this->command?->info('Sonaraa orders & interactions seeding complete.');
    }

    private function ensureUser(string $email, string $name, string $phone): User
    {
        return User::firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'phone' => $phone,
                'password' => Hash::make('Customer@123456'),
                'role' => 'customer',
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );
    }

    private function ensureProduct(
        string $slug,
        string $sku,
        string $name,
        float $mrp,
        float $price,
        string $categorySlug,
        string $imgUrl
    ): Product {
        $product = Product::where('slug', $slug)->first();

        if (!$product) {
            $category = Category::firstOrCreate(
                ['slug' => $categorySlug],
                [
                    'name' => ucfirst(str_replace('-', ' ', $categorySlug)),
                    'is_active' => true,
                    'featured_in_nav' => true,
                ]
            );

            $product = Product::create([
                'name' => $name,
                'slug' => $slug,
                'sku' => $sku,
                'mrp' => $mrp,
                'selling_price' => $price,
                'sale_price' => $price,
                'rating' => 4.90,
                'review_count' => 35,
                'status' => 'active',
                'short_description' => $name,
                'description' => "18K Gold Plated anti-tarnish everyday luxury jewellery. 100% waterproof and gym-safe.",
                'hover_image' => $imgUrl,
                'highlights' => ['18K Real Gold PVD', '100% Anti-Tarnish', 'Waterproof & Gym Safe'],
                'shipping' => ['free_shipping' => $price >= 499, 'estimated_days' => '2-4 Days'],
            ]);

            $product->categories()->syncWithoutDetaching([$category->id]);
        }

        // Ensure at least one variant exists
        $variant = $product->variants()->first();
        if (!$variant) {
            $variant = ProductVariant::create([
                'product_id' => $product->id,
                'name' => '18K Yellow Gold',
                'sku' => $sku . '-YG',
                'color_name' => 'Yellow Gold',
                'color_hex' => '#FFD700',
                'price' => $price,
                'mrp' => $mrp,
                'status' => 'in_stock',
            ]);
        }

        // Ensure inventory exists
        $warehouse = Warehouse::firstOrCreate(
            ['code' => 'MAIN'],
            ['name' => 'Sonaraa Central Warehouse', 'is_default' => true, 'is_active' => true]
        );

        Inventory::firstOrCreate(
            ['product_variant_id' => $variant->id, 'warehouse_id' => $warehouse->id],
            ['available_quantity' => 50, 'reserved_quantity' => 0, 'low_stock_threshold' => 5]
        );

        // Ensure image exists
        if ($product->images()->count() === 0) {
            ProductImage::create([
                'product_id' => $product->id,
                'url' => $imgUrl,
                'alt_text' => $name,
                'display_order' => 1,
            ]);
        }

        return $product;
    }

    private function syncOrderItem(Order $order, Product $product, float $price, int $quantity): void
    {
        OrderItem::updateOrCreate(
            ['order_id' => $order->id, 'product_id' => $product->id],
            [
                'product_variant_id' => $product->variants()->first()?->id,
                'product_name' => $product->name,
                'product_image' => $product->images()->first()?->url ?? $product->hover_image,
                'price' => $price,
                'quantity' => $quantity,
                'total' => round($price * $quantity, 2),
            ]
        );
    }
}
