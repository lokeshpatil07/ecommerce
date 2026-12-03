<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\StoreSetting;
use App\Services\Shipping\ShiprocketService;
use App\Support\ApiResponse;
use App\Support\PincodeHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DropdownController extends Controller
{
    // ====================================================
    // 1. Catalog & Product Form Dropdowns
    // ====================================================

    /**
     * Categories dropdown (hierarchical & flat).
     * Route: GET /v1/categories/dropdown
     */
    public function categories(): JsonResponse
    {
        $categories = Category::query()
            ->whereNull('parent_id')
            ->with(['children' => fn($q) => $q->orderBy('display_order')])
            ->orderBy('display_order')
            ->get();

        $data = $categories->map(function ($cat) {
            return [
                'id' => $cat->public_id,
                'value' => $cat->public_id,
                'label' => $cat->name,
                'slug' => $cat->slug,
                'parentId' => null,
                'subcategories' => $cat->children->map(fn($sub) => [
                    'id' => $sub->public_id,
                    'value' => $sub->public_id,
                    'label' => $sub->name,
                    'slug' => $sub->slug,
                    'parentId' => $cat->public_id,
                    'parentName' => $cat->name,
                ])->values(),
            ];
        })->values();

        return ApiResponse::success($data);
    }

    /**
     * Product statuses.
     * Route: GET /v1/products/options/statuses
     */
    public function productStatuses(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Active (Published)', 'value' => 'active'],
            ['label' => 'Draft (Unpublished)', 'value' => 'draft'],
            ['label' => 'Archived', 'value' => 'archived'],
        ]);
    }

    /**
     * Base metals for jewellery.
     * Route: GET /v1/products/options/base-metals
     */
    public function baseMetals(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => '316L Surgical Stainless Steel', 'value' => '316L Surgical Stainless Steel'],
            ['label' => '925 Sterling Silver', 'value' => '925 Sterling Silver'],
            ['label' => 'Brass (Jewellery Grade)', 'value' => 'Brass'],
            ['label' => 'Copper', 'value' => 'Copper'],
            ['label' => 'Hypoallergenic Alloy', 'value' => 'Hypoallergenic Alloy'],
        ]);
    }

    /**
     * Plating options for jewellery.
     * Route: GET /v1/products/options/platings
     */
    public function platings(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => '18K Real Gold PVD Coating', 'value' => '18K Real Gold PVD Vapor Deposition'],
            ['label' => '18K Gold Plated', 'value' => '18K Gold Plated'],
            ['label' => '18K Rose Gold Plated', 'value' => '18K Rose Gold Plated'],
            ['label' => 'Rhodium / White Gold Plated', 'value' => 'Rhodium Plated'],
            ['label' => 'Anti-Tarnish High-Mirror Polish', 'value' => 'Anti-Tarnish High-Mirror Polish'],
        ]);
    }

    /**
     * Stone / gem types.
     * Route: GET /v1/products/options/stone-types
     */
    public function stoneTypes(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Cubic Zirconia (AAA+ CZ)', 'value' => 'Cubic Zirconia (CZ)'],
            ['label' => 'Freshwater Cultured Pearl', 'value' => 'Freshwater Pearl'],
            ['label' => 'Genuine Mother of Pearl', 'value' => 'Mother of Pearl'],
            ['label' => 'Emerald Green Cut Glass / Stone', 'value' => 'Emerald Stone'],
            ['label' => 'Natural Iridescent Opal', 'value' => 'Opal Stone'],
            ['label' => 'Plain / No Stone', 'value' => 'Plain / No Stone'],
        ]);
    }

    /**
     * Jewellery categories / types.
     * Route: GET /v1/products/options/jewellery-types
     */
    public function jewelleryTypes(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Necklaces & Pendants', 'value' => 'necklaces'],
            ['label' => 'Earrings (Studs, Hoops, Drops)', 'value' => 'earrings'],
            ['label' => 'Bracelets & Bangles', 'value' => 'bracelets'],
            ['label' => 'Rings', 'value' => 'rings'],
            ['label' => 'Hair Accessories (Clips, Bows, Bands)', 'value' => 'hair-accessories'],
            ['label' => 'Anklets', 'value' => 'anklets'],
            ['label' => 'Jewellery Gift Sets', 'value' => 'gift-sets'],
        ]);
    }

    /**
     * Product badge options.
     * Route: GET /v1/products/options/badges
     */
    public function badges(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Best Seller', 'value' => 'best-seller'],
            ['label' => 'Trending Edit', 'value' => 'trending'],
            ['label' => 'New Arrival', 'value' => 'new-arrival'],
            ['label' => 'Celebrity Favorite', 'value' => 'celebrity-favorite'],
            ['label' => 'Limited Micro-Batch', 'value' => 'limited-edition'],
            ['label' => 'Anti-Tarnish Guarantee', 'value' => 'anti-tarnish'],
            ['label' => 'No Badge', 'value' => null],
        ]);
    }

    /**
     * Product stock status options.
     * Route: GET /v1/products/options/stock-statuses
     */
    public function stockStatuses(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'In Stock', 'value' => 'in_stock'],
            ['label' => 'Low Stock', 'value' => 'low_stock'],
            ['label' => 'Out of Stock', 'value' => 'out_of_stock'],
            ['label' => 'Pre-Order Available', 'value' => 'pre_order'],
        ]);
    }

    /**
     * Shipping classes for products.
     * Route: GET /v1/products/options/shipping-classes
     */
    public function shippingClasses(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Standard Lightweight (Jewellery Under 250g)', 'value' => 'standard'],
            ['label' => 'Express Air Eligible', 'value' => 'express'],
            ['label' => 'Fragile Velvet Gift Box Packaging', 'value' => 'fragile'],
            ['label' => 'Heavy / Bulk Shipment', 'value' => 'heavy'],
        ]);
    }

    // ====================================================
    // 2. Storefront Navigation & Sorting
    // ====================================================

    /**
     * Catalogue sort options.
     * Route: GET /v1/catalog/sort-options
     */
    public function sortOptions(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Recommended / Featured', 'value' => 'recommended', 'field' => 'display_order', 'order' => 'asc'],
            ['label' => 'Newest Arrivals', 'value' => 'newest', 'field' => 'created_at', 'order' => 'desc'],
            ['label' => 'Price: Low to High', 'value' => 'price_asc', 'field' => 'selling_price', 'order' => 'asc'],
            ['label' => 'Price: High to Low', 'value' => 'price_desc', 'field' => 'selling_price', 'order' => 'desc'],
            ['label' => 'Best Selling', 'value' => 'bestseller', 'field' => 'sales_count', 'order' => 'desc'],
            ['label' => 'Customer Rating', 'value' => 'rating', 'field' => 'rating', 'order' => 'desc'],
        ]);
    }

    /**
     * Catalog pagination page size options.
     * Route: GET /v1/catalog/page-sizes
     */
    public function pageSizes(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => '12 items per page', 'value' => 12],
            ['label' => '24 items per page', 'value' => 24],
            ['label' => '48 items per page', 'value' => 48],
            ['label' => '96 items per page', 'value' => 96],
        ]);
    }

    /**
     * Active campaigns dropdown.
     * Route: GET /v1/campaigns/dropdown
     */
    public function campaigns(): JsonResponse
    {
        $campaigns = Campaign::where('is_active', true)->get();

        $data = $campaigns->map(fn($c) => [
            'id' => $c->public_id,
            'value' => $c->slug,
            'slug' => $c->slug,
            'label' => $c->name,
            'discountPercentage' => $c->discount_percentage,
            'bannerImage' => $c->banner_image,
        ])->values();

        return ApiResponse::success($data);
    }

    // ====================================================
    // 3. Checkout & Locations
    // ====================================================

    /**
     * Indian states & UTs list.
     * Route: GET /v1/locations/states
     */
    public function states(): JsonResponse
    {
        $states = [
            ['label' => 'Andhra Pradesh', 'value' => 'Andhra Pradesh', 'code' => 'AP'],
            ['label' => 'Arunachal Pradesh', 'value' => 'Arunachal Pradesh', 'code' => 'AR'],
            ['label' => 'Assam', 'value' => 'Assam', 'code' => 'AS'],
            ['label' => 'Bihar', 'value' => 'Bihar', 'code' => 'BR'],
            ['label' => 'Chhattisgarh', 'value' => 'Chhattisgarh', 'code' => 'CG'],
            ['label' => 'Goa', 'value' => 'Goa', 'code' => 'GA'],
            ['label' => 'Gujarat', 'value' => 'Gujarat', 'code' => 'GJ'],
            ['label' => 'Haryana', 'value' => 'Haryana', 'code' => 'HR'],
            ['label' => 'Himachal Pradesh', 'value' => 'Himachal Pradesh', 'code' => 'HP'],
            ['label' => 'Jharkhand', 'value' => 'Jharkhand', 'code' => 'JH'],
            ['label' => 'Karnataka', 'value' => 'Karnataka', 'code' => 'KA'],
            ['label' => 'Kerala', 'value' => 'Kerala', 'code' => 'KL'],
            ['label' => 'Madhya Pradesh', 'value' => 'Madhya Pradesh', 'code' => 'MP'],
            ['label' => 'Maharashtra', 'value' => 'Maharashtra', 'code' => 'MH'],
            ['label' => 'Manipur', 'value' => 'Manipur', 'code' => 'MN'],
            ['label' => 'Meghalaya', 'value' => 'Meghalaya', 'code' => 'ML'],
            ['label' => 'Mizoram', 'value' => 'Mizoram', 'code' => 'MZ'],
            ['label' => 'Nagaland', 'value' => 'Nagaland', 'code' => 'NL'],
            ['label' => 'Odisha', 'value' => 'Odisha', 'code' => 'OD'],
            ['label' => 'Punjab', 'value' => 'Punjab', 'code' => 'PB'],
            ['label' => 'Rajasthan', 'value' => 'Rajasthan', 'code' => 'RJ'],
            ['label' => 'Sikkim', 'value' => 'Sikkim', 'code' => 'SK'],
            ['label' => 'Tamil Nadu', 'value' => 'Tamil Nadu', 'code' => 'TN'],
            ['label' => 'Telangana', 'value' => 'Telangana', 'code' => 'TS'],
            ['label' => 'Tripura', 'value' => 'Tripura', 'code' => 'TR'],
            ['label' => 'Uttar Pradesh', 'value' => 'Uttar Pradesh', 'code' => 'UP'],
            ['label' => 'Uttarakhand', 'value' => 'Uttarakhand', 'code' => 'UK'],
            ['label' => 'West Bengal', 'value' => 'West Bengal', 'code' => 'WB'],
            ['label' => 'Andaman and Nicobar Islands', 'value' => 'Andaman and Nicobar Islands', 'code' => 'AN'],
            ['label' => 'Chandigarh', 'value' => 'Chandigarh', 'code' => 'CH'],
            ['label' => 'Dadra and Nagar Haveli and Daman and Diu', 'value' => 'Dadra and Nagar Haveli and Daman and Diu', 'code' => 'DN'],
            ['label' => 'Delhi (NCT)', 'value' => 'Delhi', 'code' => 'DL'],
            ['label' => 'Jammu and Kashmir', 'value' => 'Jammu and Kashmir', 'code' => 'JK'],
            ['label' => 'Ladakh', 'value' => 'Ladakh', 'code' => 'LA'],
            ['label' => 'Lakshadweep', 'value' => 'Lakshadweep', 'code' => 'LD'],
            ['label' => 'Puducherry', 'value' => 'Puducherry', 'code' => 'PY'],
        ];

        return ApiResponse::success($states);
    }

    /**
     * Major cities for a given state code/name.
     * Route: GET /v1/locations/cities?state={stateCode}
     */
    public function cities(Request $request): JsonResponse
    {
        $state = strtoupper(trim($request->input('state', '')));

        $citiesByState = [
            'MH' => ['Mumbai', 'Pune', 'Nagpur', 'Thane', 'Nashik', 'Jalgaon', 'Navi Mumbai', 'Chhatrapati Sambhajinagar', 'Solapur', 'Kolhapur', 'Dhule'],
            'MAHARASHTRA' => ['Mumbai', 'Pune', 'Nagpur', 'Thane', 'Nashik', 'Jalgaon', 'Navi Mumbai', 'Chhatrapati Sambhajinagar', 'Solapur', 'Kolhapur', 'Dhule'],
            'DL' => ['New Delhi', 'Central Delhi', 'South Delhi', 'West Delhi', 'North Delhi', 'East Delhi'],
            'DELHI' => ['New Delhi', 'Central Delhi', 'South Delhi', 'West Delhi', 'North Delhi', 'East Delhi'],
            'KA' => ['Bengaluru', 'Mysuru', 'Mangaluru', 'Hubballi', 'Belagavi', 'Shivamogga', 'Davanagere'],
            'KARNATAKA' => ['Bengaluru', 'Mysuru', 'Mangaluru', 'Hubballi', 'Belagavi', 'Shivamogga', 'Davanagere'],
            'GJ' => ['Ahmedabad', 'Surat', 'Vadodara', 'Rajkot', 'Bhavnagar', 'Jamnagar', 'Gandhinagar'],
            'GUJARAT' => ['Ahmedabad', 'Surat', 'Vadodara', 'Rajkot', 'Bhavnagar', 'Jamnagar', 'Gandhinagar'],
            'TN' => ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tiruppur', 'Erode'],
            'TAMIL NADU' => ['Chennai', 'Coimbatore', 'Madurai', 'Tiruchirappalli', 'Salem', 'Tiruppur', 'Erode'],
            'UP' => ['Lucknow', 'Kanpur', 'Noida', 'Greater Noida', 'Ghaziabad', 'Varanasi', 'Agra', 'Prayagraj'],
            'UTTAR PRADESH' => ['Lucknow', 'Kanpur', 'Noida', 'Greater Noida', 'Ghaziabad', 'Varanasi', 'Agra', 'Prayagraj'],
            'RJ' => ['Jaipur', 'Jodhpur', 'Udaipur', 'Kota', 'Ajmer', 'Bikaner'],
            'RAJASTHAN' => ['Jaipur', 'Jodhpur', 'Udaipur', 'Kota', 'Ajmer', 'Bikaner'],
            'WB' => ['Kolkata', 'Howrah', 'Siliguri', 'Durgapur', 'Asansol'],
            'WEST BENGAL' => ['Kolkata', 'Howrah', 'Siliguri', 'Durgapur', 'Asansol'],
            'TS' => ['Hyderabad', 'Secunderabad', 'Warangal', 'Nizamabad', 'Karimnagar'],
            'TELANGANA' => ['Hyderabad', 'Secunderabad', 'Warangal', 'Nizamabad', 'Karimnagar'],
            'HR' => ['Gurugram', 'Faridabad', 'Panipat', 'Ambala', 'Karnal', 'Panchkula'],
            'HARYANA' => ['Gurugram', 'Faridabad', 'Panipat', 'Ambala', 'Karnal', 'Panchkula'],
            'PB' => ['Ludhiana', 'Amritsar', 'Jalandhar', 'Patiala', 'Bathinda', 'Mohali'],
            'PUNJAB' => ['Ludhiana', 'Amritsar', 'Jalandhar', 'Patiala', 'Bathinda', 'Mohali'],
            'KL' => ['Kochi', 'Thiruvananthapuram', 'Kozhikode', 'Thrissur', 'Kollam'],
            'KERALA' => ['Kochi', 'Thiruvananthapuram', 'Kozhikode', 'Thrissur', 'Kollam'],
        ];

        $matchedCities = $citiesByState[$state] ?? [
            'Mumbai', 'Delhi', 'Bengaluru', 'Hyderabad', 'Ahmedabad', 'Chennai', 'Kolkata', 'Surat', 'Pune', 'Jaipur'
        ];

        $data = array_map(fn($c) => ['label' => $c, 'value' => $c], $matchedCities);

        return ApiResponse::success($data);
    }

    /**
     * Check Pincode serviceability & rates.
     * Route: POST /v1/shipping/check-pincode
     */
    public function checkPincode(Request $request, ShiprocketService $shiprocket): JsonResponse
    {
        $validated = $request->validate([
            'pincode' => 'required|string|regex:/^[1-9][0-9]{5}$/',
            'subtotal' => 'nullable|numeric|min:0',
            'isCod' => 'nullable|boolean',
        ]);

        $settings = StoreSetting::getPublicSettings();
        $freeThreshold = (float)($settings['freeShippingThreshold'] ?? 499);
        $subtotal = (float)($validated['subtotal'] ?? 0);
        $isCod = (bool)($validated['isCod'] ?? false);
        $shippingFee = ($subtotal >= $freeThreshold) ? 0 : 49;

        $pincode = $validated['pincode'];
        
        // Use live Shiprocket API if configured, with resilient local PincodeHelper fallback
        $srLocation = $shiprocket->isConfigured() ? $shiprocket->getPostcodeDetails($pincode) : null;
        $location = $srLocation ?: PincodeHelper::lookup($pincode);
        $city = $location['city'];
        $state = $location['state'];

        $minDays = 2;
        $maxDays = 5;
        $serviceable = true;
        $couriers = [];

        if ($shiprocket->isConfigured()) {
            try {
                $srResult = $shiprocket->checkServiceability($pincode, 0.2, $isCod);
                if (!empty($srResult['available_courier_companies'])) {
                    $serviceable = true;
                    foreach ($srResult['available_courier_companies'] as $c) {
                        $couriers[] = [
                            'courierName' => $c['courier_name'] ?? 'Standard Surface',
                            'rate' => (float)($c['rate'] ?? $shippingFee),
                            'etd' => $c['etd'] ?? '3-5 days',
                            'codAvailable' => (bool)($c['cod'] ?? true),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                // Graceful fallback to default estimation
            }
        }

        return ApiResponse::success([
            'pincode' => $pincode,
            'city' => $city,
            'state' => $state,
            'isServiceable' => $serviceable,
            'codAvailable' => true,
            'shippingFee' => $shippingFee,
            'freeShippingThreshold' => $freeThreshold,
            'isFreeShipping' => ($subtotal >= $freeThreshold),
            'estimatedDeliveryMinDays' => $minDays,
            'estimatedDeliveryMaxDays' => $maxDays,
            'couriers' => $couriers,
        ]);
    }

    /**
     * Checkout payment methods.
     * Route: GET /v1/checkout/payment-methods
     */
    public function paymentMethods(): JsonResponse
    {
        return ApiResponse::success([
            [
                'label' => 'Online Payment (UPI, Cards, NetBanking)',
                'value' => 'razorpay',
                'description' => 'Fast & secure prepaid checkout via Razorpay',
                'isEnabled' => true,
                'isPrepaid' => true,
                'discountNotice' => 'Extra 5% off on prepaid orders',
            ],
            [
                'label' => 'Direct UPI (GPay, PhonePe, Paytm)',
                'value' => 'upi',
                'description' => 'Instant UPI intent payment',
                'isEnabled' => true,
                'isPrepaid' => true,
            ],
            [
                'label' => 'Cash on Delivery (COD)',
                'value' => 'cod',
                'description' => 'Pay cash upon delivery at your doorstep',
                'isEnabled' => true,
                'isPrepaid' => false,
            ],
        ]);
    }

    // ====================================================
    // 4. Orders & Fulfillment (Admin)
    // ====================================================

    /**
     * Order operational statuses.
     * Route: GET /v1/orders/statuses
     */
    public function orderStatuses(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Placed', 'value' => 'placed', 'color' => 'blue', 'badge' => 'info'],
            ['label' => 'Confirmed', 'value' => 'confirmed', 'color' => 'cyan', 'badge' => 'primary'],
            ['label' => 'Processing (Packing)', 'value' => 'processing', 'color' => 'orange', 'badge' => 'warning'],
            ['label' => 'Shipped (In Transit)', 'value' => 'shipped', 'color' => 'purple', 'badge' => 'indigo'],
            ['label' => 'Delivered', 'value' => 'delivered', 'color' => 'green', 'badge' => 'success'],
            ['label' => 'Cancelled', 'value' => 'cancelled', 'color' => 'red', 'badge' => 'danger'],
        ]);
    }

    /**
     * Order payment statuses.
     * Route: GET /v1/orders/payment-statuses
     */
    public function paymentStatuses(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Pending', 'value' => 'pending', 'color' => 'yellow'],
            ['label' => 'Paid', 'value' => 'paid', 'color' => 'green'],
            ['label' => 'Failed', 'value' => 'failed', 'color' => 'red'],
            ['label' => 'Refunded', 'value' => 'refunded', 'color' => 'gray'],
        ]);
    }

    /**
     * Shipping courier partner options.
     * Route: GET /v1/shipping/couriers
     */
    public function shippingCouriers(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Shiprocket (Smart Courier Allocation)', 'value' => 'shiprocket', 'isIntegrated' => true],
            ['label' => 'Delhivery Express Surface & Air', 'value' => 'delhivery', 'isIntegrated' => true],
            ['label' => 'Blue Dart Air Express', 'value' => 'bluedart', 'isIntegrated' => true],
            ['label' => 'DTDC Express Limited', 'value' => 'dtdc', 'isIntegrated' => true],
            ['label' => 'Shadowfax Express', 'value' => 'shadowfax', 'isIntegrated' => true],
            ['label' => 'Ekart Logistics', 'value' => 'ekart', 'isIntegrated' => true],
        ]);
    }

    // ====================================================
    // 5. Marketing, Coupons & CMS (Admin)
    // ====================================================

    /**
     * Coupon discount types.
     * Route: GET /v1/coupons/discount-types
     */
    public function couponDiscountTypes(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Percentage Discount (%)', 'value' => 'percentage', 'symbol' => '%'],
            ['label' => 'Fixed Amount Off (₹)', 'value' => 'fixed', 'symbol' => '₹'],
            ['label' => 'Flat Amount Off (₹)', 'value' => 'flat', 'symbol' => '₹'],
        ]);
    }

    /**
     * Campaign status options.
     * Route: GET /v1/campaigns/statuses
     */
    public function campaignStatuses(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Active', 'value' => 'active', 'color' => 'green'],
            ['label' => 'Scheduled', 'value' => 'scheduled', 'color' => 'blue'],
            ['label' => 'Paused', 'value' => 'paused', 'color' => 'orange'],
            ['label' => 'Expired / Ended', 'value' => 'expired', 'color' => 'gray'],
        ]);
    }

    /**
     * Homepage section layout types.
     * Route: GET /v1/homepage/section-types
     */
    public function homepageSectionTypes(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Product Grid (4 columns)', 'value' => 'product_grid'],
            ['label' => 'Product Carousel / Slider', 'value' => 'product_slider'],
            ['label' => 'Editorial Category Spotlight Banner', 'value' => 'category_banner'],
            ['label' => 'Hero Banner Showcase', 'value' => 'hero_showcase'],
            ['label' => 'Customer Reviews & Social Proof', 'value' => 'social_proof'],
        ]);
    }

    /**
     * Homepage section filter types.
     * Route: GET /v1/homepage/filter-types
     */
    public function homepageFilterTypes(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'By Product Tag (e.g. best-seller, trending, exclusive)', 'value' => 'tag'],
            ['label' => 'By Category (e.g. necklaces, earrings, bracelets)', 'value' => 'category'],
            ['label' => 'By Marketing Campaign (e.g. festive-sale, valentine)', 'value' => 'campaign'],
        ]);
    }

    /**
     * Banner CTA click target types.
     * Route: GET /v1/banners/target-types
     */
    public function bannerTargetTypes(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Category Page', 'value' => 'category', 'prefix' => '/category/'],
            ['label' => 'Campaign / Sale Page', 'value' => 'campaign', 'prefix' => '/campaigns/'],
            ['label' => 'Specific Product Detail Page', 'value' => 'product', 'prefix' => '/product/'],
            ['label' => 'Custom Internal Link', 'value' => 'internal_url', 'prefix' => '/'],
            ['label' => 'External Website Link', 'value' => 'external_url', 'prefix' => 'https://'],
        ]);
    }

    // ====================================================
    // 6. Reviews & Ratings (Admin)
    // ====================================================

    /**
     * Review rating star options.
     * Route: GET /v1/reviews/rating-options
     */
    public function reviewRatingOptions(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => '5 Stars - Outstanding / Highly Recommended', 'value' => 5],
            ['label' => '4 Stars - Very Good Quality', 'value' => 4],
            ['label' => '3 Stars - Average / Met Expectations', 'value' => 3],
            ['label' => '2 Stars - Below Average', 'value' => 2],
            ['label' => '1 Star - Disappointed / Defective', 'value' => 1],
        ]);
    }

    /**
     * Review moderation statuses.
     * Route: GET /v1/reviews/statuses
     */
    public function reviewStatuses(): JsonResponse
    {
        return ApiResponse::success([
            ['label' => 'Pending Moderation', 'value' => 'pending', 'color' => 'yellow'],
            ['label' => 'Approved & Live on Website', 'value' => 'approved', 'color' => 'green'],
            ['label' => 'Rejected / Spam', 'value' => 'rejected', 'color' => 'red'],
        ]);
    }
}
