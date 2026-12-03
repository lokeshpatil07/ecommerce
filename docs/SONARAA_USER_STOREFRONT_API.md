# Sonaraa Storefront API Documentation (User & Customer)

This document contains all API endpoints consumed by the Sonaraa customer storefront (Web, Mobile App, PWA).

- **Base URL (Local Development):** `http://localhost:8000/api/v1`
- **Base URL (Production Server):** `https://<YOUR_SERVER_DOMAIN_OR_IP>/api/v1`
- **Protected Header:** `Authorization: Bearer <access_token>`
- **Response Format:** JSON

---

## Table of Contents
1. [Conventions & Response Envelope](#conventions--response-envelope)
2. [Public Catalogue & Browsing (No Login Required)](#1-public-catalogue--browsing-no-login-required)
   - [Get All Products (Filter & Search)](#get-products)
   - [Get Product by Slug (PDP)](#get-productsslug)
   - [Get Related Products](#get-productspublicidrelated)
   - [Get Categories](#get-categories)
   - [Get Category by Slug](#get-categoriesslug)
   - [Get Campaigns](#get-campaigns)
   - [Get Campaign by Slug](#get-campaignsslug)
3. [Storefront Content & Homepage (No Login Required)](#2-storefront-content--homepage-no-login-required)
   - [Consolidated Homepage (First Paint)](#get-homepage)
   - [Hero Slides](#get-hero-slides)
   - [Announcements Bar](#get-announcements)
   - [Homepage Sections](#get-homepagesections)
   - [Testimonials](#get-testimonials)
   - [Public Brand Settings](#get-settings)
4. [Customer Engagement & Reviews](#3-customer-engagement--reviews)
   - [Get Product Reviews](#get-productsproductidreviews)
   - [Submit Review for Moderation](#post-productsproductidreviews)
   - [Newsletter Subscribe](#post-newslettersubscribe)
5. [Promotions, Shipping & Checkout](#4-promotions-shipping--checkout)
   - [Validate Coupon](#post-couponsvalidate)
   - [Estimate Shipping Fee & Delivery](#get-shippingestimate)
   - [Place Order (Checkout)](#post-orders)
   - [Confirm Payment (Prepaid)](#post-ordersorderidconfirm-payment)
   - [Track Order](#get-ordersorderid)
6. [Customer Account & Authentication](#5-customer-account--authentication)
   - [Register Customer](#post-authregister)
   - [Login Customer](#post-authlogin)
   - [Rotate Refresh Token](#post-authrefresh)
   - [Logout](#post-authlogout)
   - [Get My Profile](#get-authme)
   - [My Orders History](#get-accountorders)
   - [Cart Cloud Sync](#getput-cart)
   - [Wishlist Cloud Sync](#getput-wishlist)

---

## Conventions & Response Envelope

### Standard Success Envelope
```json
{
  "success": true,
  "data": {},
  "meta": {
    "page": 1,
    "limit": 20,
    "total": 100,
    "totalPages": 5
  }
}
```
*(Note: `meta` is only present on paginated list endpoints).*

### Standard Error Envelope
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Human readable error message",
    "details": [
      { "field": "email", "message": "The email field must be a valid email address." }
    ]
  }
}
```

---

## 1. Public Catalogue & Browsing (No Login Required)

### `GET /products`
Browse, search, and filter jewellery products. Only active products are returned.

**Query Parameters:**
| Param | Type | Description | Example |
|---|---|---|---|
| `categorySlug` | string | Filter by category slug | `necklaces`, `earrings`, `rings` |
| `tag` | string | Filter by curated tag | `bestseller`, `anti-tarnish`, `exclusive`, `new-arrival`, `trending`, `sale` |
| `campaignSlug` | string | Filter products belonging to a campaign | `under-199`, `diwali-shimmer` |
| `search` | string | Search keyword across name, sku, description | `clover`, `kundan`, `gold` |
| `minPrice` | number | Minimum price in INR | `299` |
| `maxPrice` | number | Maximum price in INR | `4999` |
| `sortBy` | string | Sort order | `recommended` (default), `price-asc`, `price-desc`, `rating`, `newest` |
| `page` | number | Page number | `1` |
| `limit` | number | Products per page (max 100) | `20` |

**Response `200 OK`:**
```json
{
  "success": true,
  "data": [
    {
      "id": "prod-1",
      "name": "Classic 18K Gold Solitaire Clover Necklace",
      "slug": "classic-18k-gold-solitaire-clover-necklace",
      "sku": "SON-NC-001",
      "brand": "Sonaraa.",
      "categoryIds": ["cat-necklaces"],
      "tags": ["bestseller", "anti-tarnish"],
      "images": ["https://cdn.sonaraa.com/products/1.jpg"],
      "hoverImage": "https://cdn.sonaraa.com/products/1-hover.jpg",
      "shortDescription": "Everyday clover charm necklace in waterproof 18K gold finish",
      "mrp": 799,
      "sellingPrice": 389,
      "salePrice": 289,
      "discountPercentage": 64,
      "rating": 4.8,
      "reviewCount": 214,
      "inventory": {
        "availableQuantity": 120,
        "trackInventory": true,
        "lowStockThreshold": 15,
        "stockStatus": "in_stock"
      },
      "status": "active",
      "createdAt": "2026-01-10T10:00:00.000000Z",
      "updatedAt": "2026-02-01T10:00:00.000000Z"
    }
  ],
  "meta": { "page": 1, "limit": 20, "total": 48, "totalPages": 3 }
}
```

---

### `GET /products/{slug}`
Fetches full details for a single active product, including variants, jewellery specifications, shipping parameters, and SEO tags.

**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "id": "prod-1",
    "name": "Classic 18K Gold Solitaire Clover Necklace",
    "slug": "classic-18k-gold-solitaire-clover-necklace",
    "sku": "SON-NC-001",
    "brand": "Sonaraa.",
    "shortDescription": "Everyday clover charm necklace",
    "description": "Full handcrafted product story and styling advice...",
    "highlights": ["18K PVD gold", "Shower safe", "6-month warranty"],
    "mrp": 799,
    "sellingPrice": 389,
    "salePrice": 289,
    "rating": 4.8,
    "reviewCount": 214,
    "variants": [
      {
        "id": "var-1",
        "sku": "SON-NC-001-YG",
        "name": "Yellow Gold",
        "colorName": "Yellow Gold",
        "colorHex": "#D4AF37",
        "price": 289,
        "mrp": 799,
        "stock": 80,
        "images": ["https://cdn.sonaraa.com/variants/yg.jpg"],
        "status": "in_stock"
      }
    ],
    "specifications": {
      "jewelleryType": "Necklace",
      "baseMetal": "Surgical Titanium Steel",
      "material": "18K Gold Plated",
      "plating": "18K Gold Plated",
      "antiTarnishCoating": "PVD Vacuum",
      "finish": "High Polish",
      "adjustable": true,
      "hypoallergenic": true,
      "waterproof": true,
      "warranty": "6 Months",
      "careInstructions": ["Avoid harsh perfumes", "Wipe with soft microfiber cloth"]
    },
    "shipping": {
      "weightGrams": 18,
      "shippingClass": "standard",
      "returnEligibilityDays": 7,
      "freeShippingEligible": true
    },
    "seo": {
      "metaTitle": "Classic 18K Gold Solitaire Clover Necklace | Sonaraa",
      "metaDescription": "Discover anti-tarnish waterproof jewellery designed for daily wear.",
      "keywords": ["clover necklace", "anti tarnish", "waterproof jewellery"]
    },
    "status": "active"
  }
}
```
*Note: Returns `404 Not Found` if the product does not exist or has `status: draft / archived`.*

---

### `GET /products/{publicId}/related`
Returns up to 20 related active products based on shared categories.

**Query Parameters:** `limit=4` (default 4, max 20)  
**Response `200 OK`:** `{ "success": true, "data": [ /* Product[] */ ] }`

---

### `GET /categories`
Lists top-level categories and subcategories for header navigation and category pills.

**Response `200 OK`:**
```json
{
  "success": true,
  "data": [
    {
      "id": "cat-necklaces",
      "name": "Necklaces",
      "slug": "necklaces",
      "image": "https://cdn.sonaraa.com/categories/necklaces.jpg",
      "bannerImage": "https://cdn.sonaraa.com/categories/necklaces-banner.jpg",
      "description": "Chokers, pendants, layering chains",
      "displayOrder": 1,
      "isActive": true,
      "featuredInNav": true,
      "subcategories": [
        { "id": "sub-chokers", "name": "Chokers", "slug": "chokers" }
      ]
    }
  ]
}
```

---

### `GET /categories/{slug}`
Returns category detail and its active products.

---

### `GET /campaigns`
Lists active promotional campaigns (e.g., *Under ₹199*, *Festive Steals*).

**Response `200 OK`:**
```json
{
  "success": true,
  "data": [
    {
      "id": "cmp-199",
      "title": "Under ₹199",
      "slug": "under-199",
      "description": "Artisanal pieces under 199",
      "bannerDesktop": "https://cdn.sonaraa.com/campaigns/under-199.jpg",
      "bannerMobile": "https://cdn.sonaraa.com/campaigns/under-199-m.jpg",
      "status": "active",
      "discountPercentage": 20,
      "displayOrder": 1
    }
  ]
}
```

---

### `GET /campaigns/{slug}`
Returns campaign information and its active assigned products.

---

## 2. Storefront Content & Homepage (No Login Required)

### `GET /homepage`
**Aggregated first-paint payload.** Returns all components needed to render the storefront homepage in a single HTTP roundtrip.

**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "settings": {
      "brandName": "Sonaraa.",
      "tagline": "India’s Favourite 18K Anti-Tarnish Everyday Luxury Jewellery",
      "supportEmail": "care@sonaraa.com",
      "supportPhone": "+91 98765 43210",
      "freeShippingThreshold": 499,
      "currencySymbol": "₹",
      "instagramHandle": "@sonaraa.jewels",
      "codAvailable": true,
      "giftBoxPrice": 99
    },
    "announcements": [
      {
        "id": "ann-1",
        "text": "BUY 8 JEWELS @ JUST ₹799 — CODE: FLAT8 🎁 + FREE GIFT INSIDE EVERY ORDER",
        "link": "/shop",
        "linkText": "Claim Offer",
        "linkUrl": "/shop",
        "highlightText": "FREE GIFT",
        "isActive": true
      },
      {
        "id": "ann-2",
        "text": "FREE EXPRESS SHIPPING ON ALL ORDERS ₹499+ 🚚 | 100% WATERPROOF & GYM SAFE",
        "link": "/collections/anti-tarnish",
        "linkText": "Claim Offer",
        "linkUrl": "/collections/anti-tarnish",
        "highlightText": "FREE GIFT",
        "isActive": true
      }
    ],
    "heroSlides": [
      {
        "id": "hsl-1",
        "title": "NO TARNISH. Just Sparkle.",
        "heading": "NO TARNISH. Just Sparkle.",
        "subtitle": "100% WATERPROOF & GYM SAFE — Engineered with 18K Real Gold PVD Vapor Coating over medical-grade 316L stainless steel.",
        "subheading": "100% WATERPROOF & GYM SAFE — Engineered with 18K Real Gold PVD Vapor Coating over medical-grade 316L stainless steel.",
        "badgeText": "SONARAA FESTIVE STEAL",
        "promotionalText": "Free gift today with coupon: FLAT8",
        "desktopImage": "https://cdn.sonaraa.com/hero/anti-tarnish.jpg",
        "mobileImage": "https://cdn.sonaraa.com/hero/anti-tarnish-m.jpg",
        "ctaText": "Explore Anti-Tarnish",
        "ctaLabel": "Explore Anti-Tarnish",
        "ctaLink": "/collections/anti-tarnish",
        "ctaDestination": "/collections/anti-tarnish",
        "displayOrder": 1,
        "isActive": true
      }
    ],
    "sections": [
      {
        "id": "sec-exclusive",
        "key": "exclusive",
        "sectionKey": "exclusive",
        "title": "Fresh Off The Lathe",
        "subtitle": "Sonaraa Exclusive Collection — Hand-finished 18K solid gold plated heirlooms in limited micro-batches",
        "productCount": 8,
        "displayOrder": 1,
        "isEnabled": true,
        "products": [ /* Product[] */ ]
      },
      {
        "id": "sec-trending",
        "key": "trending",
        "sectionKey": "trending",
        "title": "Trending Accessories",
        "subtitle": "Curated Viral Edits — What the jewellery editors and celebrities are wearing this week",
        "productCount": 8,
        "displayOrder": 2,
        "isEnabled": true,
        "products": [ /* Product[] */ ]
      },
      {
        "id": "sec-bestsellers",
        "key": "bestsellers",
        "sectionKey": "bestsellers",
        "title": "Everyone's Favorites",
        "subtitle": "Rated 4.9/5 by 25,000+ Indian Women — Everyday anti-tarnish staples our community loves",
        "productCount": 8,
        "displayOrder": 3,
        "isEnabled": true,
        "products": [ /* Product[] */ ]
      },
      {
        "id": "sec-anti-tarnish",
        "key": "anti-tarnish",
        "sectionKey": "anti-tarnish",
        "title": "Lifetime Polish Guarantee",
        "subtitle": "Anti-Tarnish Collection — 100% Shower, Pool & Gym Safe with 18K Real Gold PVD Coating",
        "productCount": 8,
        "displayOrder": 4,
        "isEnabled": true,
        "products": [ /* Product[] */ ]
      },
      {
        "id": "sec-hair-accessories",
        "key": "hair-accessories",
        "sectionKey": "hair-accessories",
        "title": "French Girl Aesthetic",
        "subtitle": "Velvet bows, crystal claw clips, and pearl barrettes for effortless hairstyle glamour",
        "productCount": 8,
        "displayOrder": 5,
        "isEnabled": true,
        "products": [ /* Product[] */ ]
      }
    ],
    "featuredProductsBySection": {
      "exclusive": [ /* Product[] */ ],
      "trending": [ /* Product[] */ ],
      "bestsellers": [ /* Product[] */ ],
      "anti_tarnish": [ /* Product[] */ ],
      "anti-tarnish": [ /* Product[] */ ],
      "hair_accessories": [ /* Product[] */ ],
      "hair-accessories": [ /* Product[] */ ]
    },
    "moodboards": [
      {
        "id": "vibe-workwear",
        "vibe": "WORKWEAR",
        "title": "BOSS BABE",
        "tagline": "Sharp 9-to-5 elegance",
        "link": "/collections/anti-tarnish"
      },
      {
        "id": "vibe-sparkle",
        "vibe": "SPARKLE",
        "title": "GLAM GIRL",
        "tagline": "Cocktail & party dazzle",
        "link": "/collections/earrings"
      },
      {
        "id": "vibe-bestseller",
        "vibe": "BESTSELLER",
        "title": "EVERYDAY SLAY",
        "tagline": "Shower-safe daily staples",
        "link": "/sale/under-199"
      },
      {
        "id": "vibe-traditional",
        "vibe": "TRADITIONAL",
        "title": "DESI GIRL",
        "tagline": "Festive & wedding glow",
        "link": "/collections/necklaces"
      },
      {
        "id": "vibe-viral",
        "vibe": "VIRAL",
        "title": "BOLD EDIT",
        "tagline": "Chunky statement pieces",
        "link": "/collections/rings"
      }
    ],
    "valueProps": [
      {
        "title": "100% Anti-Tarnish",
        "subtitle": "18K Real Gold PVD Vapor Coating that never fades.",
        "icon": "sparkle"
      },
      {
        "title": "100% Shower & Gym Safe",
        "subtitle": "Water, pool, workout & sweat resistant.",
        "icon": "waterproof"
      },
      {
        "title": "Zero Green Skin (Hypoallergenic)",
        "subtitle": "Medical-grade 316L titanium steel core. Lead & nickel free.",
        "icon": "shield"
      },
      {
        "title": "6-Month Warranty",
        "subtitle": "Hassle-free replacement guarantee on polish.",
        "icon": "award"
      },
      {
        "title": "Special Perk: Free Mystery Jewel 🎁",
        "subtitle": "Complimentary surprise jewel with coupon FLAT8.",
        "icon": "gift"
      }
    ],
    "brandStory": {
      "heading": "OUR STORY & PHILOSOPHY",
      "title": "A Legacy of Grace, Purity & Craftsmanship",
      "description": "At Sonaraa, we believe high-end jewellery should be an everyday joy, not kept locked in safe lockers for special occasions. We combine surgical-grade titanium steel cores with 18-karat real gold vacuum sputtering to give you genuine luxury shine that survives showers, workouts, and real life.",
      "link": "/collections/anti-tarnish",
      "stats": {
        "rating": 4.9,
        "ratingMax": 5.0,
        "reviewCount": "25,000+ Indian Women",
        "verifiedOrders": "8,420+ delivered orders",
        "communitySize": "50,000+ Queens"
      }
    },
    "budgetStores": [
      { "title": "Under ₹99 Steal Store", "budgetLimit": 99, "link": "/sale/under-99" },
      { "title": "Under ₹199 Dainty Finds", "budgetLimit": 199, "link": "/sale/under-199" },
      { "title": "Under ₹299 Daily Luxuries", "budgetLimit": 299, "link": "/sale/under-299" },
      { "title": "Under ₹399 Signature Pieces", "budgetLimit": 399, "link": "/sale/under-399" },
      { "title": "Under ₹499 Premium Edit", "budgetLimit": 499, "link": "/sale/under-499" },
      { "title": "Under ₹599 Solitaire Luxe", "budgetLimit": 599, "link": "/sale/under-599" }
    ],
    "testimonials": [
      {
        "id": "tst-1",
        "authorName": "Ayesha Khan",
        "location": "Mumbai, Maharashtra",
        "rating": 5,
        "content": "I literally took a shower and went swimming with the clover necklace and snake chain — ZERO tarnishing! It looks like real 18K solid gold.",
        "authorImage": null,
        "verifiedPurchase": true
      },
      {
        "id": "tst-2",
        "authorName": "Riya Sharma",
        "location": "Bengaluru, Karnataka",
        "rating": 5,
        "content": "The quality for ₹199–₹299 is UNREAL. You would easily pay ₹2,500+ in retail malls for this exact same finish. Packaging was gorgeous too!",
        "authorImage": null,
        "verifiedPurchase": true
      },
      {
        "id": "tst-3",
        "authorName": "Sneha Patel",
        "location": "Ahmedabad, Gujarat",
        "rating": 5,
        "content": "Got the Buy 8 for ₹799 box with my bridesmaids! Each piece was pristine and came with anti-tarnish pouches. Will definitely order again.",
        "authorImage": null,
        "verifiedPurchase": true
      }
    ]
  }
}
```

### Standalone Endpoints (Alternative to `/homepage`):
- `GET /hero-slides` — Active hero slides.
- `GET /announcements` — Active announcements.
- `GET /homepage/sections` — Enabled layout sections.
- `GET /testimonials` — Customer testimonials.
- `GET /settings` — Public brand contact and shipping threshold info.

---

## 3. Customer Engagement & Reviews

### `GET /products/{productId}/reviews`
Fetch approved reviews for a given product.

**Query Parameters:**
- `page` (default 1)
- `limit` (default 10)
- `approvedOnly=true` (default true)

**Response `200 OK`:**
```json
{
  "success": true,
  "data": [
    {
      "id": "rev-1",
      "productId": "prod-1",
      "productName": "Classic 18K Gold Solitaire Clover Necklace",
      "customerName": "Ananya S.",
      "rating": 5,
      "title": "Pure Luxury! Never taking this off.",
      "comment": "Looks expensive and never tarnishes in the shower.",
      "date": "2026-01-20",
      "verifiedPurchase": true,
      "images": ["https://cdn.sonaraa.com/reviews/1.jpg"],
      "helpfulCount": 12,
      "isApproved": true
    }
  ],
  "meta": { "page": 1, "limit": 10, "total": 42, "totalPages": 5 }
}
```

---

### `POST /products/{productId}/reviews`
Submit a customer review for admin moderation.

**Request Payload:**
```json
{
  "rating": 5,
  "title": "Stunning quality",
  "comment": "Wore it to a wedding, received compliments all night!",
  "customerName": "Pooja Verma",
  "images": ["https://cdn.sonaraa.com/reviews/cust-upload.jpg"]
}
```
**Response `201 Created`:**
```json
{
  "success": true,
  "data": {
    "id": "rev-99",
    "isApproved": false,
    "message": "Review submitted for moderation"
  }
}
```

---

### `POST /newsletter/subscribe`
Subscribe email to customer newsletter.

**Request Payload:**
```json
{
  "email": "queen@sonaraa.com"
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "subscribed": true,
    "message": "Welcome to the Sonaraa Inner Circle! Check your inbox for your 15% code."
  }
}
```

---

## 4. Promotions, Shipping & Checkout

### `POST /coupons/validate`
Validates promo code and checks order thresholds.

**Request Payload:**
```json
{
  "code": "WELCOME10",
  "subtotal": 1299
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "code": "WELCOME10",
    "description": "10% off on your first purchase",
    "discountType": "percentage",
    "discountValue": 10,
    "discountAmount": 129.9,
    "minOrderValue": 999,
    "maxDiscount": 500,
    "finalSubtotal": 1169.1,
    "isActive": true
  }
}
```
**Error Response `422 Unprocessable` (Minimum order not met):**
```json
{
  "success": false,
  "error": {
    "code": "COUPON_INVALID",
    "message": "Minimum order value of 999 is required for this coupon.",
    "details": []
  }
}
```

---

### `GET /shipping/estimate`
Calculates pincode serviceability, shipping fee, and delivery window.

**Query Parameters:**
`pincode=400053&subtotal=527`

**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "pincode": "400053",
    "city": "Mumbai",
    "state": "Maharashtra",
    "serviceable": true,
    "shippingFee": 0,
    "estimatedDays": { "min": 2, "max": 5 },
    "freeShippingThreshold": 499
  }
}
```

---

### `POST /orders`
Places a new customer order. Supports guest checkout or logged-in users.
> **Security Rule:** Subtotals, discounts, gift box fees, and shipping fees are always calculated server-side from database prices. Client price inputs are never trusted.

**Headers:**
- `Idempotency-Key: <unique-uuid>` *(Recommended to prevent duplicate orders on double-click)*
- `Authorization: Bearer <token>` *(Optional)*

**Request Payload:**
```json
{
  "items": [
    {
      "productId": "prod-1",
      "variantId": "var-1",
      "quantity": 1
    }
  ],
  "couponCode": "WELCOME10",
  "shippingAddress": {
    "fullName": "Pooja Verma",
    "phone": "+91 98200 12345",
    "email": "pooja.verma@example.com",
    "addressLine1": "B-402, Lotus Grandeur, Veera Desai Road",
    "addressLine2": "Andheri West",
    "pincode": "400053",
    "city": "Mumbai",
    "state": "Maharashtra"
  },
  "paymentMethod": "upi",
  "upiApp": "gpay",
  "giftBox": true
}
```

**Response `201 Created`:**
```json
{
  "success": true,
  "data": {
    "id": "ord-98213",
    "orderNumber": "SON-884921",
    "createdAt": "2026-11-14T10:00:00.000000Z",
    "items": [
      {
        "productId": "prod-1",
        "variantId": "var-1",
        "productName": "Classic 18K Gold Solitaire Clover Necklace (Yellow Gold)",
        "productImage": "https://cdn.sonaraa.com/products/1.jpg",
        "price": 289,
        "quantity": 1,
        "total": 289
      }
    ],
    "subtotal": 289,
    "discountTotal": 28.9,
    "shippingFee": 0,
    "grandTotal": 359.1,
    "couponApplied": "WELCOME10",
    "shippingAddress": { ... },
    "paymentMethod": "upi",
    "paymentStatus": "pending",
    "orderStatus": "placed",
    "payment": {
      "provider": "razorpay",
      "razorpayOrderId": "order_Kz8271nQ",
      "amountPaise": 35910,
      "currency": "INR"
    }
  }
}
```
*(For `paymentMethod: cod`, `orderStatus` is automatically `confirmed`, and `payment` is omitted).*

---

### `POST /orders/{orderId}/confirm-payment`
Confirms Razorpay transaction signature and moves order to `confirmed` and `paid`.

**Request Payload:**
```json
{
  "razorpayPaymentId": "pay_Oqz82371",
  "razorpayOrderId": "order_Kz8271nQ",
  "razorpaySignature": "92183abcdeff..."
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "id": "ord-98213",
    "orderNumber": "SON-884921",
    "paymentStatus": "paid",
    "orderStatus": "confirmed",
    "trackingNumber": null
  }
}
```

---

### `GET /orders/{orderId}`
Fetch order status, items, tracking details, and summary receipt.

---

## 5. Customer Account & Authentication

### `POST /auth/register`
**Request Payload:**
```json
{
  "name": "Sonaraa Queen",
  "email": "queen@sonaraa.com",
  "password": "secretpassword123",
  "phone": "+91 98765 43210"
}
```
**Response `201 Created`:**
```json
{
  "success": true,
  "data": {
    "accessToken": "1|sanctum_token...",
    "refreshToken": "random_opaque_refresh_token_...",
    "user": {
      "id": "usr-1",
      "name": "Sonaraa Queen",
      "email": "queen@sonaraa.com",
      "role": "customer"
    }
  }
}
```

---

### `POST /auth/login`
Customer storefront login. Returns identical `{accessToken, refreshToken, user}` response.

---

### `POST /auth/refresh`
Rotates the session. Revokes the supplied refresh token and issues a fresh pair.

**Request Payload:**
```json
{
  "refreshToken": "random_opaque_refresh_token_..."
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "accessToken": "2|new_sanctum_token...",
    "refreshToken": "new_random_opaque_refresh_token_...",
    "user": { ... }
  }
}
```

---

### `POST /auth/logout`
**Headers:** `Authorization: Bearer <accessToken>`  
**Response `200 OK`:** `{ "success": true, "data": { "loggedOut": true } }`

---

### `GET /auth/me`
**Headers:** `Authorization: Bearer <accessToken>`  
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "id": "usr-1",
    "name": "Sonaraa Queen",
    "email": "queen@sonaraa.com",
    "role": "customer"
  }
}
```

---

### `GET /account/orders`
**Headers:** `Authorization: Bearer <accessToken>`  
Returns customer's order history with items and statuses.

---

### `GET /cart` & `PUT /cart`
Remote server-priced cart synchronisation.

**`PUT /cart` Request Payload:**
```json
{
  "items": [
    { "productId": "prod-1", "variantId": "var-1", "quantity": 2 }
  ],
  "couponCode": "WELCOME10"
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "productId": "prod-1",
        "variantId": "var-1",
        "name": "Classic 18K Gold Solitaire Clover Necklace",
        "price": 289,
        "quantity": 2,
        "lineTotal": 578
      }
    ],
    "subtotal": 578,
    "discountTotal": 57.8,
    "shippingFee": 0,
    "grandTotal": 520.2,
    "couponApplied": "WELCOME10",
    "freeShippingThreshold": 499
  }
}
```

---

### `GET /wishlist` & `PUT /wishlist`
Remote wishlist product IDs sync.

**`PUT /wishlist` Request Payload:**
```json
{
  "productIds": ["prod-1", "prod-2"]
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "productIds": ["prod-1", "prod-2"]
  }
}
```

