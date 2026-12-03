<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\CampaignController;
use App\Http\Controllers\Api\V1\CmsController;
use App\Http\Controllers\Api\V1\CouponController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\NewsletterController;
use App\Http\Controllers\Api\V1\ShippingController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\CartController;
use App\Http\Controllers\Api\V1\WishlistController;
use App\Http\Controllers\Api\V1\AddressController;
use App\Http\Controllers\Api\V1\OrderReturnController;
use App\Http\Controllers\Api\V1\DropdownController;

// Admin Controllers
use App\Http\Controllers\Api\V1\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Api\V1\Admin\CategoryController as AdminCategoryController;
use App\Http\Controllers\Api\V1\Admin\CampaignController as AdminCampaignController;
use App\Http\Controllers\Api\V1\Admin\HeroSlideController as AdminHeroSlideController;
use App\Http\Controllers\Api\V1\Admin\AnnouncementController as AdminAnnouncementController;
use App\Http\Controllers\Api\V1\Admin\HomepageSectionController as AdminHomepageSectionController;
use App\Http\Controllers\Api\V1\Admin\TestimonialController as AdminTestimonialController;
use App\Http\Controllers\Api\V1\Admin\SettingController as AdminSettingController;
use App\Http\Controllers\Api\V1\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Api\V1\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Api\V1\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\V1\Admin\OrderReturnController as AdminOrderReturnController;
use App\Http\Controllers\Api\V1\Admin\MediaController as AdminMediaController;
use App\Http\Controllers\Api\V1\Admin\AnalyticsController as AdminAnalyticsController;
use App\Http\Controllers\Api\V1\Admin\ShippingController as AdminShippingController;
use App\Http\Controllers\Api\V1\WebhookController;

Route::prefix('v1')->group(function () {
    // ----------------------------------------------------
    // 1. Authentication
    // ----------------------------------------------------
    Route::prefix('auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
        Route::post('/admin/login', [AuthController::class, 'adminLogin'])->middleware('throttle:5,1');
        Route::post('/refresh', [AuthController::class, 'refresh'])->middleware('throttle:20,1');

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
        });
    });

    // ----------------------------------------------------
    // Dedicated Dropdown & Option Endpoints
    // ----------------------------------------------------
    // 1. Catalog & Product Form
    Route::get('/categories/dropdown', [DropdownController::class, 'categories']);
    Route::get('/products/options/statuses', [DropdownController::class, 'productStatuses']);
    Route::get('/products/options/base-metals', [DropdownController::class, 'baseMetals']);
    Route::get('/products/options/platings', [DropdownController::class, 'platings']);
    Route::get('/products/options/stone-types', [DropdownController::class, 'stoneTypes']);
    Route::get('/products/options/jewellery-types', [DropdownController::class, 'jewelleryTypes']);
    Route::get('/products/options/badges', [DropdownController::class, 'badges']);
    Route::get('/products/options/stock-statuses', [DropdownController::class, 'stockStatuses']);
    Route::get('/products/options/shipping-classes', [DropdownController::class, 'shippingClasses']);

    // 2. Storefront Navigation & Sorting
    Route::get('/catalog/sort-options', [DropdownController::class, 'sortOptions']);
    Route::get('/catalog/page-sizes', [DropdownController::class, 'pageSizes']);
    Route::get('/campaigns/dropdown', [DropdownController::class, 'campaigns']);

    // 3. Checkout & Locations
    Route::get('/locations/states', [DropdownController::class, 'states']);
    Route::get('/locations/cities', [DropdownController::class, 'cities']);
    Route::post('/shipping/check-pincode', [DropdownController::class, 'checkPincode'])->middleware('throttle:60,1');
    Route::get('/checkout/payment-methods', [DropdownController::class, 'paymentMethods']);

    // 4. Orders & Fulfillment (Admin)
    Route::get('/orders/statuses', [DropdownController::class, 'orderStatuses']);
    Route::get('/orders/payment-statuses', [DropdownController::class, 'paymentStatuses']);
    Route::get('/shipping/couriers', [DropdownController::class, 'shippingCouriers']);

    // 5. Marketing, Coupons & CMS (Admin)
    Route::get('/coupons/discount-types', [DropdownController::class, 'couponDiscountTypes']);
    Route::get('/campaigns/statuses', [DropdownController::class, 'campaignStatuses']);
    Route::get('/homepage/section-types', [DropdownController::class, 'homepageSectionTypes']);
    Route::get('/homepage/filter-types', [DropdownController::class, 'homepageFilterTypes']);
    Route::get('/banners/target-types', [DropdownController::class, 'bannerTargetTypes']);

    // 6. Reviews & Ratings (Admin)
    Route::get('/reviews/rating-options', [DropdownController::class, 'reviewRatingOptions']);
    Route::get('/reviews/statuses', [DropdownController::class, 'reviewStatuses']);

    // ----------------------------------------------------
    // 2. Public Catalogue & Reviews
    // ----------------------------------------------------
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('/products', [ProductController::class, 'index']);
        Route::get('/products/{slug}', [ProductController::class, 'show'])->where('slug', '(?![^/]+/related)[^/]+');
        Route::get('/products/{publicId}/related', [ProductController::class, 'related']);
    });

    Route::get('/products/{productId}/reviews', [ReviewController::class, 'index']);
    Route::post('/products/{productId}/reviews', [ReviewController::class, 'store'])->middleware('throttle:10,1');

    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/categories/{slug}', [CategoryController::class, 'show']);

    Route::get('/campaigns', [CampaignController::class, 'index']);
    Route::get('/campaigns/{slug}', [CampaignController::class, 'show']);

    // ----------------------------------------------------
    // 3. Public CMS, Homepage & Store Settings
    // ----------------------------------------------------
    Route::get('/homepage', [CmsController::class, 'homepage']);
    Route::get('/hero-slides', [CmsController::class, 'heroSlides']);
    Route::get('/announcements', [CmsController::class, 'announcements']);
    Route::get('/homepage/sections', [CmsController::class, 'sections']);
    Route::get('/testimonials', [CmsController::class, 'testimonials']);
    Route::get('/settings', [CmsController::class, 'settings']);
    Route::post('/newsletter/subscribe', [NewsletterController::class, 'subscribe'])->middleware('throttle:10,1');

    // ----------------------------------------------------
    // 4. Promotions, Shipping & Orders
    // ----------------------------------------------------
    Route::post('/coupons/validate', [CouponController::class, 'validateCoupon'])->middleware('throttle:30,1');
    Route::get('/shipping/estimate', [ShippingController::class, 'estimate'])->middleware('throttle:60,1');

    Route::post('/orders', [OrderController::class, 'store'])->middleware('throttle:20,1');
    Route::match(['get', 'post'], '/orders/razorpay/callback', [OrderController::class, 'handleRazorpayCallback'])->middleware('throttle:30,1');
    Route::post('/orders/{orderId}/confirm-payment', [OrderController::class, 'confirmPayment'])->middleware('throttle:30,1');
    Route::get('/orders/{orderId}', [OrderController::class, 'show'])->middleware('throttle:60,1');
    Route::post('/orders/{orderId}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:20,1');
    Route::post('/orders/{orderId}/return', [OrderReturnController::class, 'store'])->middleware('throttle:15,1');
    Route::get('/orders/{orderId}/return', [OrderReturnController::class, 'show'])->middleware('throttle:30,1');
    Route::get('/orders/{orderId}/track', [ShippingController::class, 'trackOrder'])->middleware('throttle:60,1');

    // Authenticated Customer Routes
    Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
        Route::get('/account/orders', [OrderController::class, 'accountOrders']);
        Route::post('/account/orders/{orderId}/cancel', [OrderController::class, 'cancelAccountOrder']);
        Route::post('/account/orders/{orderId}/return', [OrderReturnController::class, 'store']);
        Route::get('/account/orders/{orderId}/return', [OrderReturnController::class, 'show']);

        // Customer Saved Address Book
        Route::get('/account/addresses', [AddressController::class, 'index']);
        Route::post('/account/addresses', [AddressController::class, 'store']);
        Route::get('/account/addresses/{id}', [AddressController::class, 'show']);
        Route::put('/account/addresses/{id}', [AddressController::class, 'update']);
        Route::delete('/account/addresses/{id}', [AddressController::class, 'destroy']);
        Route::patch('/account/addresses/{id}/default', [AddressController::class, 'setDefault']);

        // Optional Cart & Wishlist Sync
        Route::get('/cart', [CartController::class, 'getCart']);
        Route::put('/cart', [CartController::class, 'updateCart']);
        Route::get('/wishlist', [WishlistController::class, 'getWishlist']);
        Route::put('/wishlist', [WishlistController::class, 'updateWishlist']);
    });

    // ----------------------------------------------------
    // 5. Admin Protected Routes (Role: Staff/Admin + Granular Permissions)
    // ----------------------------------------------------
    Route::prefix('admin')->middleware(['auth:sanctum', 'can:admin', 'throttle:120,1'])->group(function () {
        // Catalogue - Products & Categories
        Route::middleware('can:manage-catalog')->group(function () {
            Route::patch('/products/{publicId}/status', [AdminProductController::class, 'updateStatus']);
            Route::patch('/products/{publicId}/stock', [AdminProductController::class, 'updateStock']);
            Route::post('/products/{publicId}/duplicate', [AdminProductController::class, 'duplicate']);
            Route::post('/products/bulk', [AdminProductController::class, 'bulkStore']);
            Route::get('/products/import-template', [AdminProductController::class, 'downloadTemplate']);
            Route::post('/products/import-csv', [AdminProductController::class, 'importCsv']);
            Route::post('/products/{publicId}', [AdminProductController::class, 'update']);
            Route::apiResource('products', AdminProductController::class)->parameters(['products' => 'publicId']);

            Route::put('/categories/reorder', [AdminCategoryController::class, 'reorder']);
            Route::post('/categories/{publicId}', [AdminCategoryController::class, 'update']);
            Route::apiResource('categories', AdminCategoryController::class)->parameters(['categories' => 'publicId']);

            Route::put('/campaigns/{publicId}/products', [AdminCampaignController::class, 'syncProducts']);
            Route::delete('/campaigns/{publicId}/products/{productId}', [AdminCampaignController::class, 'removeProduct']);
            Route::post('/campaigns/{publicId}', [AdminCampaignController::class, 'update']);
            Route::apiResource('campaigns', AdminCampaignController::class)->parameters(['campaigns' => 'publicId']);

            Route::post('/hero-slides/{publicId}', [AdminHeroSlideController::class, 'update']);
            Route::apiResource('hero-slides', AdminHeroSlideController::class)->except(['show'])->parameters(['hero-slides' => 'publicId']);

            Route::post('/announcements/{publicId}', [AdminAnnouncementController::class, 'update']);
            Route::apiResource('announcements', AdminAnnouncementController::class)->except(['show'])->parameters(['announcements' => 'publicId']);

            Route::put('/homepage/sections/reorder', [AdminHomepageSectionController::class, 'reorder']);
            Route::get('/homepage/sections', [AdminHomepageSectionController::class, 'index']);
            Route::post('/homepage/sections', [AdminHomepageSectionController::class, 'store']);
            Route::match(['patch', 'put'], '/homepage/sections/{publicId}', [AdminHomepageSectionController::class, 'update']);
            Route::delete('/homepage/sections/{publicId}', [AdminHomepageSectionController::class, 'destroy']);
        });

        // Reviews Moderation
        Route::middleware('can:manage-reviews')->group(function () {
            Route::post('/reviews/{id}/approve', [AdminReviewController::class, 'approve']);
            Route::post('/reviews/{id}/reject', [AdminReviewController::class, 'reject']);
            Route::apiResource('reviews', AdminReviewController::class)->only(['index', 'destroy'])->parameters(['reviews' => 'id']);
        });

        // Orders & Returns Management
        Route::middleware('can:manage-orders')->group(function () {
            Route::patch('/orders/{id}/status', [AdminOrderController::class, 'updateStatus']);
            Route::post('/orders/{id}/cancel', [AdminOrderController::class, 'cancel']);
            Route::apiResource('orders', AdminOrderController::class)->only(['index', 'show'])->parameters(['orders' => 'id']);

            Route::get('/returns', [AdminOrderReturnController::class, 'index']);
            Route::get('/returns/{id}', [AdminOrderReturnController::class, 'show']);
            Route::post('/returns/{id}/approve', [AdminOrderReturnController::class, 'approve']);
            Route::post('/returns/{id}/reject', [AdminOrderReturnController::class, 'reject']);
            Route::post('/returns/{id}/qc', [AdminOrderReturnController::class, 'recordQc']);
        });

        Route::post('/returns/{id}/refund', [AdminOrderReturnController::class, 'processRefund'])
            ->middleware('can:manage-refunds');

        // Brand Settings
        Route::middleware('can:manage-settings')->group(function () {
            Route::get('/settings', [AdminSettingController::class, 'index']);
            Route::patch('/settings', [AdminSettingController::class, 'update']);
        });

        // Coupons
        Route::apiResource('coupons', AdminCouponController::class)
            ->parameters(['coupons' => 'code'])
            ->middleware('can:manage-coupons');

        // Media & Analytics
        Route::post('/media/upload', [AdminMediaController::class, 'upload'])
            ->middleware('can:manage-media');
        Route::get('/analytics/overview', [AdminAnalyticsController::class, 'overview'])
            ->middleware('can:view-analytics');

        // Shiprocket Shipping & Fulfilment
        Route::middleware('can:manage-shipping')->group(function () {
            Route::get('/shipping/wallet', [AdminShippingController::class, 'getWallet']);
            Route::post('/shipping/clear-cache', [AdminShippingController::class, 'clearCache']);
            Route::post('/shipping/sync-tracking', [AdminShippingController::class, 'syncAllTracking']);
            Route::get('/shipping/serviceability', [AdminShippingController::class, 'checkServiceability']);
            Route::post('/orders/{id}/shipment', [AdminShippingController::class, 'createShipment']);
            Route::post('/orders/{id}/shipment/awb', [AdminShippingController::class, 'generateAwb']);
            Route::post('/orders/{id}/shipment/pickup', [AdminShippingController::class, 'requestPickup']);
            Route::get('/orders/{id}/shipment/label', [AdminShippingController::class, 'getLabel']);
            Route::get('/orders/{id}/shipment/invoice', [AdminShippingController::class, 'getInvoice']);
            Route::post('/orders/{id}/shipment/manifest', [AdminShippingController::class, 'generateManifest']);
            Route::get('/orders/{id}/shipment/track', [AdminShippingController::class, 'trackShipment']);
            Route::post('/orders/{id}/shipment/sync', [AdminShippingController::class, 'syncShipment']);
            Route::post('/orders/{id}/shipment/cancel', [AdminShippingController::class, 'cancelShipment']);
        });
    });

    // ----------------------------------------------------
    // 6. External Carrier & Payment Webhooks
    // ----------------------------------------------------
    Route::prefix('webhooks')->group(function () {
        Route::post('/delivery-status', [WebhookController::class, 'handleDeliveryStatus'])->middleware('throttle:120,1');
        Route::post('/razorpay', [WebhookController::class, 'handleRazorpay'])->middleware('throttle:120,1');
    });
});
