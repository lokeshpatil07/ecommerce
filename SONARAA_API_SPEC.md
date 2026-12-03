# Sonaraa API — Required Endpoints, Payloads, Responses & Flows

Base URL: `https://api.sonaraa.com/v1`  
Auth header (protected routes): `Authorization: Bearer <access_token>`  
This document lists every backend endpoint the Sonaraa storefront + admin CMS need, mapped from the current app features (products, cart, checkout, CMS, reviews, orders, settings).

---

## Conventions

### Standard success envelope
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
`meta` is only present on list endpoints.

### Standard error envelope
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Human readable message",
    "details": [{ "field": "email", "message": "Invalid email" }]
  }
}
```

### Common enums
| Field | Values |
|---|---|
| `ProductStatus` | `active`, `draft`, `archived` |
| `StockStatus` | `in_stock`, `low_stock`, `out_of_stock` |
| `CampaignStatus` | `draft`, `scheduled`, `active`, `paused`, `expired` |
| `PaymentMethod` | `razorpay`, `cod`, `upi` |
| `PaymentStatus` | `pending`, `paid`, `failed` |
| `OrderStatus` | `placed`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled` |
| `UserRole` | `admin`, `customer` |

---

## 1. Auth

### `POST /auth/login`
Customer or admin login.
**Payload**
```json
{
  "email": "queen@sonaraa.com",
  "password": "secret123"
}
```
**Response `200`**
```json
{
  "success": true,
  "data": {
    "accessToken": "eyJhbGciOi...",
    "refreshToken": "eyJhbGciOi...",
    "user": {
      "id": "usr-cust-1",
      "name": "Sonaraa Queen",
      "email": "queen@sonaraa.com",
      "role": "customer"
    }
  }
}
```

---

### `POST /auth/register`
**Payload**
```json
{
  "name": "Sonaraa Queen",
  "email": "queen@sonaraa.com",
  "password": "secret123",
  "phone": "+91 98765 43210"
}
```
**Response `201`** — same shape as login.

---

### `POST /auth/admin/login`
**Payload**
```json
{
  "email": "admin@sonaraa.com",
  "password": "admin-secret"
}
```
**Response `200`**
```json
{
  "success": true,
  "data": {
    "accessToken": "...",
    "refreshToken": "...",
    "user": {
      "id": "usr-admin-1",
      "name": "Sonaraa Admin",
      "email": "admin@sonaraa.com",
      "role": "admin"
    }
  }
}
```

---

### `POST /auth/logout`
Headers: Bearer token  
Payload: none (or `{ "refreshToken": "..." }`)  
Response `200`: `{ "success": true, "data": { "loggedOut": true } }`

---

### `GET /auth/me`
Headers: Bearer token  
**Response `200`**
```json
{
  "success": true,
  "data": {
    "id": "usr-cust-1",
    "name": "Sonaraa Queen",
    "email": "queen@sonaraa.com",
    "role": "customer"
  }
}
```

---

## 2. Storefront — Catalog (Public)

### `GET /products`
List / filter / search products.  
**Query params**
| Param | Type | Example |
|---|---|---|
| `categorySlug` | string | `earrings` |
| `tag` | string | `exclusive`, `bestseller`, `new-arrival`, `anti-tarnish`, `trending`, `sale`, `featured` |
| `search` | string | `hoop` |
| `minPrice` | number | `99` |
| `maxPrice` | number | `499` |
| `sortBy` | string | `recommended`, `price-asc`, `price-desc`, `rating`, `newest` |
| `page` | number | `1` |
| `limit` | number | `20` |
| `campaignSlug` | string | `under-199` |

**Response `200`**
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
      "images": ["https://cdn.sonaraa.com/.../1.jpg"],
      "hoverImage": "https://cdn.sonaraa.com/.../1-hover.jpg",
      "shortDescription": "Everyday clover charm necklace",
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
      "createdAt": "2025-01-10T10:00:00Z",
      "updatedAt": "2025-02-01T10:00:00Z"
    }
  ],
  "meta": { "page": 1, "limit": 20, "total": 48, "totalPages": 3 }
}
```

---

### `GET /products/:slug`
Product detail (includes variants, specs, SEO, shipping).  
**Response `200`**
```json
{
  "success": true,
  "data": {
    "id": "prod-1",
    "name": "Classic 18K Gold Solitaire Clover Necklace",
    "slug": "classic-18k-gold-solitaire-clover-necklace",
    "sku": "SON-NC-001",
    "brand": "Sonaraa.",
    "description": "Full long description...",
    "highlights": ["18K PVD gold", "Shower safe", "6-month warranty"],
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
        "images": ["https://cdn.sonaraa.com/.../yg.jpg"],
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
      "careInstructions": ["Avoid harsh chemicals", "Wipe with soft cloth"]
    },
    "shipping": {
      "weightGrams": 18,
      "shippingClass": "standard",
      "returnEligibilityDays": 7,
      "freeShippingEligible": true
    },
    "seo": {
      "metaTitle": "Classic 18K Gold Solitaire Clover Necklace | Sonaraa",
      "metaDescription": "...",
      "keywords": ["clover necklace", "anti tarnish"]
    },
    "status": "active"
  }
}
```
Response `404` if slug not found / not active.

---

### `GET /products/:id/related`
Query: `limit=4`  
Response `200`: `{ "success": true, "data": [ /* Product[] */ ] }`

---

### `GET /categories`
**Response `200`**
```json
{
  "success": true,
  "data": [
    {
      "id": "cat-earrings",
      "name": "Earrings",
      "slug": "earrings",
      "image": "https://cdn.sonaraa.com/categories/earrings.jpg",
      "bannerImage": "https://cdn.sonaraa.com/categories/earrings-banner.jpg",
      "description": "Hoops, studs, drops & more",
      "displayOrder": 1,
      "isActive": true,
      "featuredInNav": true,
      "subcategories": [
        { "id": "sub-hoops", "name": "Hoops", "slug": "hoops" }
      ]
    }
  ]
}
```

---

### `GET /categories/:slug`
Single category + optional product preview.

---

### `GET /campaigns`
Active sale campaigns (budget thresholds, flat discount, etc.).  
Query: `status=active` (optional)  
**Response `200`**
```json
{
  "success": true,
  "data": [
    {
      "id": "camp-199",
      "name": "Under ₹199",
      "slug": "under-199",
      "description": "Steal deals under 199",
      "type": "budget_threshold",
      "budgetLimit": 199,
      "assignedProductIds": ["prod-2", "prod-3"],
      "banner": "https://cdn.sonaraa.com/campaigns/under-199.jpg",
      "badgeText": "HOT DEAL",
      "startDate": "2025-01-01T00:00:00Z",
      "endDate": "2025-12-31T23:59:59Z",
      "status": "active",
      "displayOrder": 1
    }
  ]
}
```

---

### `GET /campaigns/:slug`
Campaign detail + assigned products (or call `GET /products?campaignSlug=`).

---

### `GET /homepage`
Aggregated homepage payload (preferred for first paint).  
**Response `200`**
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
        "text": "BUY 8 JEWELS @ JUST ₹799 — CODE: FLAT8",
        "linkText": "Claim Offer",
        "linkUrl": "/sale/under-199",
        "highlightText": "BUY 8 @ ₹799",
        "isActive": true
      }
    ],
    "heroSlides": [
      {
        "id": "hero-1",
        "desktopImage": "https://cdn.sonaraa.com/hero/1.jpg",
        "mobileImage": "https://cdn.sonaraa.com/hero/1-m.jpg",
        "badgeText": "SONARAA FESTIVE STEAL",
        "heading": "Anti-Tarnish Everyday Luxury",
        "subheading": "FLAT 60% OFF WITH VOUCHER CODE: FLAT8",
        "ctaLabel": "Shop Now",
        "ctaDestination": "/shop",
        "displayOrder": 1,
        "isActive": true
      }
    ],
    "sections": [
      {
        "id": "sec-excl",
        "sectionKey": "exclusive",
        "title": "Sonaraa Exclusive / Featured Collection",
        "isEnabled": true,
        "displayOrder": 4,
        "productCount": 4
      }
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
      }
    ],
    "moodboards": [
      { "id": "vibe-workwear", "vibe": "WORKWEAR", "title": "BOSS BABE", "tagline": "Sharp 9-to-5 elegance", "link": "/collections/anti-tarnish" },
      { "id": "vibe-sparkle", "vibe": "SPARKLE", "title": "GLAM GIRL", "tagline": "Cocktail & party dazzle", "link": "/collections/earrings" },
      { "id": "vibe-bestseller", "vibe": "BESTSELLER", "title": "EVERYDAY SLAY", "tagline": "Shower-safe daily staples", "link": "/sale/under-199" },
      { "id": "vibe-traditional", "vibe": "TRADITIONAL", "title": "DESI GIRL", "tagline": "Festive & wedding glow", "link": "/collections/necklaces" },
      { "id": "vibe-viral", "vibe": "VIRAL", "title": "BOLD EDIT", "tagline": "Chunky statement pieces", "link": "/collections/rings" }
    ],
    "valueProps": [
      { "title": "100% Anti-Tarnish", "subtitle": "18K Real Gold PVD Vapor Coating that never fades.", "icon": "sparkle" },
      { "title": "100% Shower & Gym Safe", "subtitle": "Water, pool, workout & sweat resistant.", "icon": "waterproof" },
      { "title": "Zero Green Skin (Hypoallergenic)", "subtitle": "Medical-grade 316L titanium steel core. Lead & nickel free.", "icon": "shield" },
      { "title": "6-Month Warranty", "subtitle": "Hassle-free replacement guarantee on polish.", "icon": "award" },
      { "title": "Special Perk: Free Mystery Jewel 🎁", "subtitle": "Complimentary surprise jewel with coupon FLAT8.", "icon": "gift" }
    ],
    "brandStory": {
      "heading": "OUR STORY & PHILOSOPHY",
      "title": "A Legacy of Grace, Purity & Craftsmanship",
      "description": "At Sonaraa, we believe high-end jewellery should be an everyday joy, not kept locked in safe lockers for special occasions.",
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
    "featuredProductsBySection": {
      "exclusive": [],
      "bestsellers": [],
      "new_arrivals": [],
      "anti_tarnish": [],
      "hair_accessories": []
    }
  }
}
```

Individual public reads (if not using aggregate):  
- `GET /announcements`  
- `GET /hero-slides`  
- `GET /homepage/sections`  
- `GET /testimonials`  
- `GET /settings` (public brand settings only)

---

### `GET /products/:productId/reviews`
Query: `page`, `limit`, `approvedOnly=true`  
**Response `200`**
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
      "comment": "Looks expensive and never tarnishes.",
      "date": "2025-01-20",
      "verifiedPurchase": true,
      "images": [],
      "helpfulCount": 12,
      "isApproved": true
    }
  ],
  "meta": { "page": 1, "limit": 10, "total": 214, "totalPages": 22 }
}
```

---

### `POST /products/:productId/reviews`
Customer submits a review (auth optional / recommended).  
**Payload**
```json
{
  "rating": 5,
  "title": "Amazing shine",
  "comment": "Wore it in the shower, still perfect.",
  "customerName": "Ananya S.",
  "images": ["https://cdn.sonaraa.com/reviews/1.jpg"]
}
```
**Response `201`**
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
**Payload**
```json
{
  "email": "queen@sonaraa.com"
}
```
**Response `200`**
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

## 3. Coupons, Cart Helpers & Checkout

### `POST /coupons/validate`
**Payload**
```json
{
  "code": "FLAT8",
  "subtotal": 899
}
```
**Response `200`**
```json
{
  "success": true,
  "data": {
    "valid": true,
    "coupon": {
      "code": "FLAT8",
      "description": "Get any 8 pieces for ₹799 + Free Gift",
      "discountType": "percentage",
      "discountValue": 40,
      "minOrderValue": 799,
      "maxDiscount": null,
      "isActive": true
    },
    "discountAmount": 359.6
  }
}
```
**Response `400`** (invalid / min order not met)
```json
{
  "success": false,
  "error": {
    "code": "COUPON_INVALID",
    "message": "Minimum order value of ₹799 required for coupon FLAT8"
  }
}
```

---

### `GET /shipping/estimate`
Query: `pincode=400053&subtotal=527`  
**Response `200`**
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
Place order (checkout).  
**Payload**
```json
{
  "items": [
    {
      "productId": "prod-1",
      "variantId": "var-1",
      "quantity": 1
    },
    {
      "productId": "prod-2",
      "variantId": "var-3",
      "quantity": 2
    }
  ],
  "couponCode": "PINK10",
  "shippingAddress": {
    "fullName": "Pooja Verma",
    "phone": "+91 98200 12345",
    "email": "pooja.verma@example.com",
    "addressLine1": "B-402, Lotus Grandeur, Veera Desai Road, Andheri West",
    "addressLine2": "",
    "pincode": "400053",
    "city": "Mumbai",
    "state": "Maharashtra"
  },
  "paymentMethod": "upi",
  "upiApp": "gpay",
  "giftBox": false
}
```
**Response `201`**
```json
{
  "success": true,
  "data": {
    "id": "ord-1739000000",
    "orderNumber": "SON-884921",
    "createdAt": "2025-02-01T14:32:00Z",
    "items": [
      {
        "productId": "prod-1",
        "variantId": "var-1",
        "productName": "Classic 18K Gold Solitaire Clover Necklace",
        "productImage": "https://cdn.sonaraa.com/.../1.jpg",
        "price": 289,
        "quantity": 1,
        "total": 289
      }
    ],
    "subtotal": 667,
    "discountTotal": 66.7,
    "shippingFee": 0,
    "grandTotal": 600.3,
    "couponApplied": "PINK10",
    "shippingAddress": {
      "fullName": "Pooja Verma",
      "phone": "+91 98200 12345",
      "email": "pooja.verma@example.com",
      "addressLine1": "B-402, Lotus Grandeur, Veera Desai Road, Andheri West",
      "addressLine2": "",
      "pincode": "400053",
      "city": "Mumbai",
      "state": "Maharashtra"
    },
    "paymentMethod": "upi",
    "paymentStatus": "pending",
    "orderStatus": "placed",
    "payment": {
      "provider": "razorpay",
      "razorpayOrderId": "order_MxY...",
      "amountPaise": 60030,
      "currency": "INR"
    }
  }
}
```

---

### `POST /orders/:orderId/confirm-payment`
**Payload**
```json
{
  "razorpayPaymentId": "pay_MxY...",
  "razorpayOrderId": "order_MxY...",
  "razorpaySignature": "abc123..."
}
```
**Response `200`**
```json
{
  "success": true,
  "data": {
    "id": "ord-1739000000",
    "orderNumber": "SON-884921",
    "paymentStatus": "paid",
    "orderStatus": "confirmed",
    "trackingNumber": null
  }
}
```

---

### `GET /orders/:orderId`
Order confirmation / tracking page.  
Response `200`: full `Order` object (same as create response `data`).

---

### `GET /account/orders`
Customer order history (auth required).  
Response `200`: `{ "success": true, "data": [ /* Order[] */ ], "meta": {...} }`

---

## 4. Optional Cart / Wishlist Sync (Authenticated)

### `GET /cart` / `PUT /cart`
**PUT payload**
```json
{
  "items": [
    { "productId": "prod-1", "variantId": "var-1", "quantity": 2 }
  ],
  "couponCode": "PINK10"
}
```
Response `200`: server-priced cart with line totals, discount, shipping, grand total.

---

### `GET /wishlist` / `PUT /wishlist`
**PUT payload**
```json
{
  "productIds": ["prod-1", "prod-4"]
}
```
Response `200`: `{ "success": true, "data": { "productIds": ["prod-1", "prod-4"] } }`

---

## 5. Admin CMS (Admin Auth Required)

All routes below require `role: admin`.

### Products
| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/admin/products` | List all (any status), filters: `status`, `search`, `page` |
| `GET` | `/admin/products/:id` | Get one |
| `POST` | `/admin/products` | Create |
| `PATCH` | `/admin/products/:id` | Update |
| `DELETE` | `/admin/products/:id` | Delete |

**Create / Update payload (core fields)**
```json
{
  "name": "Sonaraa 18K Solitaire Princess Diamond Pendant",
  "slug": "sonaraa-18k-solitaire-princess-diamond-pendant",
  "sku": "SON-NC-009",
  "brand": "Sonaraa.",
  "categoryIds": ["cat-necklaces"],
  "tags": ["exclusive", "featured"],
  "images": ["https://cdn.sonaraa.com/.../a.jpg"],
  "hoverImage": "https://cdn.sonaraa.com/.../a-hover.jpg",
  "shortDescription": "...",
  "description": "...",
  "highlights": ["..."],
  "mrp": 2499,
  "sellingPrice": 1299,
  "salePrice": 999,
  "variants": [],
  "inventory": {
    "availableQuantity": 40,
    "trackInventory": true,
    "lowStockThreshold": 15
  },
  "specifications": { "...": "..." },
  "shipping": { "...": "..." },
  "seo": { "...": "..." },
  "status": "active"
}
```
Response `201/200`: `{ "success": true, "data": { /* Product */ } }`

---

### Categories
| Method | Endpoint |
|---|---|
| `GET` | `/admin/categories` |
| `POST` | `/admin/categories` |
| `PATCH` | `/admin/categories/:id` |
| `DELETE` | `/admin/categories/:id` |

**Payload**
```json
{
  "name": "Hair Accessories",
  "slug": "hair-accessories",
  "image": "https://cdn.sonaraa.com/categories/hair.jpg",
  "bannerImage": "https://cdn.sonaraa.com/categories/hair-banner.jpg",
  "description": "Bows, claws & clips",
  "displayOrder": 6,
  "isActive": true,
  "featuredInNav": true,
  "subcategories": [
    { "name": "Velvet Bows", "slug": "velvet-bows" }
  ]
}
```

---

### Sales campaigns
| Method | Endpoint |
|---|---|
| `GET` | `/admin/campaigns` |
| `POST` | `/admin/campaigns` |
| `PATCH` | `/admin/campaigns/:id` |
| `DELETE` | `/admin/campaigns/:id` |
| `PUT` | `/admin/campaigns/:id/products` |
| `DELETE` | `/admin/campaigns/:id/products/:productId` |

**Assign products payload**
```json
{
  "productIds": ["prod-2", "prod-3", "prod-5"]
}
```

---

### Hero slides & announcements
| Method | Endpoint |
|---|---|
| `GET/POST` | `/admin/hero-slides` |
| `PATCH/DELETE` | `/admin/hero-slides/:id` |
| `GET/POST` | `/admin/announcements` |
| `PATCH/DELETE` | `/admin/announcements/:id` |

**Hero slide payload**
```json
{
  "desktopImage": "https://cdn.sonaraa.com/hero/2.jpg",
  "mobileImage": "https://cdn.sonaraa.com/hero/2-m.jpg",
  "badgeText": "SONARAA EDITORIAL COLLECTION",
  "heading": "No Tarnish. Just Sparkle.",
  "subheading": "Waterproof 18K everyday jewellery",
  "promotionalText": "Free gift today",
  "ctaLabel": "Shop Anti-Tarnish",
  "ctaDestination": "/collections/anti-tarnish",
  "displayOrder": 2,
  "isActive": true
}
```

**Announcement payload**
```json
{
  "text": "FREE EXPRESS SHIPPING on all prepaid orders above ₹499",
  "linkText": "Shop All",
  "linkUrl": "/shop",
  "highlightText": "FREE SHIPPING",
  "isActive": true
}
```

---

### Homepage sections
| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/admin/homepage/sections` | List section config |
| `PATCH` | `/admin/homepage/sections/:id` | Toggle / edit one |
| `PUT` | `/admin/homepage/sections/reorder` | Reorder |

**Toggle payload**
```json
{ "isEnabled": false, "productCount": 4, "title": "Sonaraa Exclusive" }
```

**Reorder payload**
```json
{
  "orderedIds": ["sec-ann", "sec-hero", "sec-cat", "sec-excl"]
}
```

---

### Reviews moderation
| Method | Endpoint |
|---|---|
| `GET` | `/admin/reviews?status=pending|approved|rejected` |
| `POST` | `/admin/reviews/:id/approve` |
| `POST` | `/admin/reviews/:id/reject` |
| `DELETE` | `/admin/reviews/:id` |

**Approve/Reject response**
```json
{
  "success": true,
  "data": { "id": "rev-1", "isApproved": true }
}
```

---

### Orders (admin)
| Method | Endpoint |
|---|---|
| `GET` | `/admin/orders` |
| `GET` | `/admin/orders/:id` |
| `PATCH` | `/admin/orders/:id/status` |

**Status update payload**
```json
{
  "orderStatus": "shipped",
  "trackingNumber": "DTDC-99214488",
  "paymentStatus": "paid"
}
```
Response `200`: updated `Order`.

---

### Brand settings
- `GET /admin/settings`
- `PATCH /admin/settings`

**Payload**
```json
{
  "brandName": "Sonaraa.",
  "tagline": "India’s Favourite 18K Anti-Tarnish Everyday Luxury Jewellery",
  "supportEmail": "care@sonaraa.com",
  "supportPhone": "+91 98765 43210",
  "freeShippingThreshold": 499,
  "currencySymbol": "₹",
  "instagramHandle": "@sonaraa.jewels",
  "codAvailable": true,
  "giftBoxPrice": 99
}
```

---

### Coupons (admin)
| Method | Endpoint |
|---|---|
| `GET/POST` | `/admin/coupons` |
| `PATCH/DELETE` | `/admin/coupons/:code` |

**Payload**
```json
{
  "code": "SPARKLE50",
  "description": "Flat ₹50 OFF on orders above ₹599",
  "discountType": "fixed",
  "discountValue": 50,
  "minOrderValue": 599,
  "maxDiscount": null,
  "isActive": true
}
```

---

### Media upload
`POST /admin/media/upload`  
`multipart/form-data` with `file` (+ optional `folder=products|heroes|categories`).  
**Response `201`**
```json
{
  "success": true,
  "data": {
    "url": "https://cdn.sonaraa.com/products/abc123.jpg",
    "width": 1200,
    "height": 1500,
    "mimeType": "image/jpeg"
  }
}
```

---

### Dashboard analytics
`GET /admin/analytics/overview`  
Query: `from=2025-01-01&to=2025-02-01`  
**Response `200`**
```json
{
  "success": true,
  "data": {
    "totalRevenue": 218400,
    "totalOrders": 282,
    "totalProducts": 48,
    "activeProducts": 42,
    "activeCampaigns": 6,
    "lowStockCount": 5,
    "pendingReviews": 3,
    "revenueByDay": [
      { "day": "Mon", "revenue": 14200, "orders": 18 }
    ],
    "topProducts": [
      { "productId": "prod-1", "name": "...", "unitsSold": 86, "revenue": 24854 }
    ]
  }
}
```
