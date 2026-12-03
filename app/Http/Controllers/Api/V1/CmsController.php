<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Announcement;
use App\Models\HeroSlide;
use App\Models\HomepageSection;
use App\Models\Product;
use App\Models\StoreSetting;
use App\Models\Testimonial;
use App\Support\ApiResponse;
use App\Support\MediaHelper;
use Illuminate\Http\Request;

class CmsController extends Controller
{
    public function homepage()
    {
        $settings = StoreSetting::getPublicSettings();

        $announcements = Announcement::active()->get()->map(fn($a) => [
            'id' => $a->public_id,
            'text' => $a->text,
            'message' => $a->text,
            'link' => $a->link,
            'linkText' => $a->link_text ?: 'Claim Offer',
            'linkLabel' => $a->link_text ?: 'Claim Offer',
            'linkUrl' => $a->link ?: '/shop',
            'highlightText' => $a->highlight_text ?: 'FREE GIFT',
            'highlightBadge' => $a->highlight_text ?: 'FREE GIFT',
            'isActive' => (bool)$a->is_active,
        ])->values();

        $heroSlides = HeroSlide::active()->get()->map(fn($h) => [
            'id' => $h->public_id,
            'title' => $h->title,
            'heading' => $h->title,
            'subtitle' => $h->subtitle,
            'subheading' => $h->subtitle,
            'badgeText' => $h->badge_text ?: 'SONARAA FESTIVE STEAL',
            'promotionalText' => 'Free gift today with coupon: FLAT8',
            'desktopImage' => MediaHelper::publicUrl($h->desktop_image),
            'mobileImage' => MediaHelper::publicUrl($h->mobile_image ?: $h->desktop_image),
            'ctaText' => $h->cta_text ?: 'Shop Now',
            'ctaLabel' => $h->cta_text ?: 'Shop Now',
            'ctaLink' => $h->cta_link ?: '/shop',
            'ctaDestination' => $h->cta_link ?: '/shop',
            'displayOrder' => $h->display_order,
            'isActive' => (bool)$h->is_active,
        ])->values();

        $featuredProductsBySection = [
            'exclusive' => [],
            'bestsellers' => [],
            'new_arrivals' => [],
            'anti_tarnish' => [],
            'hair_accessories' => [],
            'trending' => [],
        ];

        $sections = HomepageSection::enabled()->get()->map(function ($sec) use (&$featuredProductsBySection) {
            $query = Product::where('status', 'active')
                ->with(['brand', 'categories', 'tags', 'images', 'variants.inventories']);

            if ($sec->filter_type === 'tag' && $sec->filter_value) {
                $query->whereHas('tags', fn($q) => $q->where('slug', $sec->filter_value));
            } elseif ($sec->filter_type === 'category' && $sec->filter_value) {
                $query->whereHas('categories', fn($q) => $q->where('slug', $sec->filter_value));
            } elseif ($sec->filter_type === 'campaign' && $sec->filter_value) {
                $query->whereHas('campaigns', fn($q) => $q->where('slug', $sec->filter_value));
            }

            $products = $query->limit($sec->product_count)->get();
            $resolvedProducts = ProductResource::collection($products)->resolve();

            $keyNormalized = str_replace('-', '_', $sec->key);
            $featuredProductsBySection[$keyNormalized] = $resolvedProducts;
            $featuredProductsBySection[$sec->key] = $resolvedProducts;

            return [
                'id' => $sec->public_id,
                'key' => $sec->key,
                'sectionKey' => $sec->key,
                'title' => $sec->title,
                'subtitle' => $sec->subtitle,
                'productCount' => $sec->product_count,
                'displayOrder' => $sec->display_order,
                'isEnabled' => (bool)$sec->is_enabled,
                'products' => $resolvedProducts,
            ];
        })->values();

        $testimonials = Testimonial::active()->get()->map(fn($t) => [
            'id' => $t->public_id,
            'authorName' => $t->author_name,
            'location' => $t->location,
            'rating' => $t->rating,
            'content' => $t->content,
            'authorImage' => MediaHelper::publicUrl($t->author_image),
            'verifiedPurchase' => true,
        ])->values();

        $moodboards = [
            [
                'id' => 'vibe-workwear',
                'vibe' => 'WORKWEAR',
                'title' => 'BOSS BABE',
                'tagline' => 'Sharp 9-to-5 elegance',
                'link' => '/collections/anti-tarnish',
            ],
            [
                'id' => 'vibe-sparkle',
                'vibe' => 'SPARKLE',
                'title' => 'GLAM GIRL',
                'tagline' => 'Cocktail & party dazzle',
                'link' => '/collections/earrings',
            ],
            [
                'id' => 'vibe-bestseller',
                'vibe' => 'BESTSELLER',
                'title' => 'EVERYDAY SLAY',
                'tagline' => 'Shower-safe daily staples',
                'link' => '/sale/under-199',
            ],
            [
                'id' => 'vibe-traditional',
                'vibe' => 'TRADITIONAL',
                'title' => 'DESI GIRL',
                'tagline' => 'Festive & wedding glow',
                'link' => '/collections/necklaces',
            ],
            [
                'id' => 'vibe-viral',
                'vibe' => 'VIRAL',
                'title' => 'BOLD EDIT',
                'tagline' => 'Chunky statement pieces',
                'link' => '/collections/rings',
            ],
        ];

        $valueProps = [
            [
                'title' => '100% Anti-Tarnish',
                'subtitle' => '18K Real Gold PVD Vapor Coating that never fades.',
                'icon' => 'sparkle',
            ],
            [
                'title' => '100% Shower & Gym Safe',
                'subtitle' => 'Water, pool, workout & sweat resistant.',
                'icon' => 'waterproof',
            ],
            [
                'title' => 'Zero Green Skin (Hypoallergenic)',
                'subtitle' => 'Medical-grade 316L titanium steel core. Lead & nickel free.',
                'icon' => 'shield',
            ],
            [
                'title' => '6-Month Warranty',
                'subtitle' => 'Hassle-free replacement guarantee on polish.',
                'icon' => 'award',
            ],
            [
                'title' => 'Special Perk: Free Mystery Jewel 🎁',
                'subtitle' => 'Complimentary surprise jewel with coupon FLAT8.',
                'icon' => 'gift',
            ],
        ];

        $brandStory = [
            'heading' => 'OUR STORY & PHILOSOPHY',
            'title' => 'A Legacy of Grace, Purity & Craftsmanship',
            'description' => 'At Sonaraa, we believe high-end jewellery should be an everyday joy, not kept locked in safe lockers for special occasions. We combine surgical-grade titanium steel cores with 18-karat real gold vacuum sputtering to give you genuine luxury shine that survives showers, workouts, and real life.',
            'link' => '/collections/anti-tarnish',
            'stats' => [
                'rating' => 4.9,
                'ratingMax' => 5.0,
                'reviewCount' => '25,000+ Indian Women',
                'verifiedOrders' => '8,420+ delivered orders',
                'communitySize' => '50,000+ Queens',
            ],
        ];

        $budgetStores = [
            ['title' => 'Under ₹99 Steal Store', 'budgetLimit' => 99, 'link' => '/sale/under-99'],
            ['title' => 'Under ₹199 Dainty Finds', 'budgetLimit' => 199, 'link' => '/sale/under-199'],
            ['title' => 'Under ₹299 Daily Luxuries', 'budgetLimit' => 299, 'link' => '/sale/under-299'],
            ['title' => 'Under ₹399 Signature Pieces', 'budgetLimit' => 399, 'link' => '/sale/under-399'],
            ['title' => 'Under ₹499 Premium Edit', 'budgetLimit' => 499, 'link' => '/sale/under-499'],
            ['title' => 'Under ₹599 Solitaire Luxe', 'budgetLimit' => 599, 'link' => '/sale/under-599'],
        ];

        return ApiResponse::success([
            'settings' => $settings,
            'announcements' => $announcements,
            'heroSlides' => $heroSlides,
            'sections' => $sections,
            'featuredProductsBySection' => $featuredProductsBySection,
            'moodboards' => $moodboards,
            'valueProps' => $valueProps,
            'brandStory' => $brandStory,
            'budgetStores' => $budgetStores,
            'testimonials' => $testimonials,
        ]);
    }

    public function heroSlides()
    {
        $slides = HeroSlide::active()->get()->map(fn($h) => [
            'id' => $h->public_id,
            'title' => $h->title,
            'subtitle' => $h->subtitle,
            'desktopImage' => MediaHelper::publicUrl($h->desktop_image),
            'mobileImage' => MediaHelper::publicUrl($h->mobile_image),
            'ctaText' => $h->cta_text,
            'ctaLink' => $h->cta_link,
            'displayOrder' => $h->display_order,
        ])->values();

        return ApiResponse::success($slides);
    }

    public function announcements()
    {
        $items = Announcement::active()->get()->map(fn($a) => [
            'id' => $a->public_id,
            'text' => $a->text,
            'link' => $a->link,
            'displayOrder' => $a->display_order,
        ])->values();

        return ApiResponse::success($items);
    }

    public function sections()
    {
        $sections = HomepageSection::enabled()->get()->map(fn($s) => [
            'id' => $s->public_id,
            'key' => $s->key,
            'title' => $s->title,
            'subtitle' => $s->subtitle,
            'productCount' => $s->product_count,
            'displayOrder' => $s->display_order,
        ])->values();

        return ApiResponse::success($sections);
    }

    public function testimonials()
    {
        $testimonials = Testimonial::active()->get()->map(fn($t) => [
            'id' => $t->public_id,
            'authorName' => $t->author_name,
            'location' => $t->location,
            'rating' => $t->rating,
            'content' => $t->content,
            'authorImage' => MediaHelper::publicUrl($t->author_image),
            'displayOrder' => $t->display_order,
        ])->values();

        return ApiResponse::success($testimonials);
    }

    public function settings()
    {
        return ApiResponse::success(StoreSetting::getPublicSettings());
    }
}

