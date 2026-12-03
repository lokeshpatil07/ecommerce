# Sonaraa Admin CMS & Operations API Documentation

This document contains all API endpoints consumed by the Sonaraa Admin Dashboard & Management Portal.

- **Base URL (Local Development):** `http://localhost:8000/api/v1`
- **Base URL (Production Server):** `https://<YOUR_SERVER_DOMAIN_OR_IP>/api/v1`
- **Full Login URL Example:** `http://localhost:8000/api/v1/auth/admin/login`
- **Required Header:** `Authorization: Bearer <admin_access_token>`
- **Required Content Headers:** `Accept: application/json`, `Content-Type: application/json`
- **Authorization Rule:** User must have `role: admin`. If a `customer` token is supplied, the API strictly returns `403 FORBIDDEN`.

---

## Table of Contents
1. [Admin Authentication](#1-admin-authentication)
   - [Admin Login](#post-authadminlogin)
2. [Product & Category CRM](#2-product--category-crm)
   - [List All Products (Any Status)](#get-adminproducts)
   - [Create Product](#post-adminproducts)
   - [Get Product Details](#get-adminproductspublicid)
   - [Update Product](#patch-adminproductspublicid)
   - [Soft Delete Product](#delete-adminproductspublicid)
   - [Categories Management](#categories-management)
3. [Campaigns & Marketing](#3-campaigns--marketing)
   - [Campaigns CRUD](#campaigns-crud)
   - [Assign Products to Campaign](#put-admincampaignspublicidproducts)
   - [Remove Product from Campaign](#delete-admincampaignspublicidproductsproductid)
4. [Storefront CMS Management](#4-storefront-cms-management)
   - [Hero Slides CRUD](#hero-slides-crud)
   - [Announcements CRUD](#announcements-crud)
   - [Homepage Sections & Reordering](#homepage-sections--reordering)
   - [Testimonials CRUD](#testimonials-crud)
5. [Customer Reviews Moderation](#5-customer-reviews-moderation)
   - [List Reviews by Status](#get-adminreviews)
   - [Approve Review](#post-adminreviewsidapprove)
   - [Reject Review](#post-adminreviewsidreject)
   - [Delete Review](#delete-adminreviewsid)
6. [Orders & Fulfilment](#6-orders--fulfilment)
   - [List Customer Orders](#get-adminorders)
   - [Order Detail](#get-adminordersid)
   - [Update Order Status & Tracking](#patch-adminordersidstatus)
7. [Brand Settings & Promotional Coupons](#7-brand-settings--promotional-coupons)
   - [Store Settings](#store-settings)
   - [Coupons CRUD](#coupons-crud)
8. [Media Upload & Intelligence](#8-media-upload--intelligence)
   - [Media Upload](#post-adminmediaupload)
   - [Dashboard Analytics Overview](#get-adminanalyticsoverview)

---

## 1. Admin Authentication

### `POST /auth/admin/login`
Admin credentials verification. Rejects any user with `role: customer`.

**Request Payload:**
```json
{
  "email": "admin@sonaraa.com",
  "password": "your_secure_admin_password"
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "accessToken": "1|sanctum_admin_token...",
    "refreshToken": "random_opaque_admin_refresh_token_...",
    "user": {
      "id": "usr-admin-1",
      "name": "Sonaraa Admin",
      "email": "admin@sonaraa.com",
      "role": "admin"
    }
  }
}
```
**Error Response `401 Unauthorized` (Customer attempting admin login):**
```json
{
  "success": false,
  "error": {
    "code": "INVALID_CREDENTIALS",
    "message": "The supplied credentials are invalid.",
    "details": []
  }
}
```

---

## 2. Product & Category CRM

### `GET /admin/products`
Lists all products (regardless of `status: active, draft, archived`).

**Query Parameters:**
| Param | Type | Description |
|---|---|---|
| `status` | string | `active`, `draft`, `archived` |
| `search` | string | Filter by name, SKU, or description |
| `page` | number | Pagination page |
| `limit` | number | Page size (max 100) |

---

### `POST /admin/products`
Creates a complete product with variants, rich jewellery specifications, inventory allocations, images, and SEO tags inside an atomic database transaction.

**Request Payload:**
```json
{
  "name": "Sonaraa 18K Solitaire Princess Diamond Pendant",
  "slug": "sonaraa-18k-solitaire-princess-diamond-pendant",
  "sku": "SON-NC-009",
  "brand": "Sonaraa Signature",
  "categoryIds": ["cat-necklaces"],
  "tags": ["exclusive", "featured", "anti-tarnish"],
  "images": [
    "https://cdn.sonaraa.com/products/pendant-1.jpg",
    "https://cdn.sonaraa.com/products/pendant-2.jpg"
  ],
  "hoverImage": "https://cdn.sonaraa.com/products/pendant-hover.jpg",
  "shortDescription": "Timeless solitaire pendant crafted in waterproof 18K gold plating",
  "description": "Full long artisan story and diamond cut specifications...",
  "highlights": ["18K PVD gold finish", "Hand-set lab diamond", "Anti-tarnish guarantee"],
  "mrp": 2499,
  "sellingPrice": 1299,
  "salePrice": 999,
  "status": "active",
  "variants": [
    {
      "sku": "SON-NC-009-YG",
      "name": "Yellow Gold",
      "colorName": "Yellow Gold",
      "colorHex": "#D4AF37",
      "price": 999,
      "mrp": 2499,
      "stock": 40,
      "images": ["https://cdn.sonaraa.com/variants/yg.jpg"]
    },
    {
      "sku": "SON-NC-009-RG",
      "name": "Rose Gold",
      "colorName": "Rose Gold",
      "colorHex": "#B76E79",
      "price": 999,
      "mrp": 2499,
      "stock": 25,
      "images": ["https://cdn.sonaraa.com/variants/rg.jpg"]
    }
  ],
  "inventory": {
    "availableQuantity": 65,
    "trackInventory": true,
    "lowStockThreshold": 10
  },
  "specifications": {
    "jewelleryType": "Pendant",
    "baseMetal": "Surgical Grade Titanium Steel",
    "material": "18K Gold Plated",
    "plating": "18K Gold Vacuum Plating",
    "antiTarnishCoating": "PVD",
    "finish": "High Polish Mirror Finish",
    "adjustable": true,
    "hypoallergenic": true,
    "waterproof": true,
    "warranty": "6 Months",
    "careInstructions": ["Avoid chlorine", "Store in provided suede pouch"]
  },
  "shipping": {
    "weightGrams": 15,
    "shippingClass": "standard",
    "returnEligibilityDays": 7,
    "freeShippingEligible": true
  },
  "seo": {
    "metaTitle": "18K Solitaire Princess Diamond Pendant | Sonaraa",
    "metaDescription": "Everyday waterproof luxury jewellery with anti-tarnish coating.",
    "keywords": ["diamond pendant", "18k gold", "anti tarnish"]
  }
}
```

**Response `201 Created`:** `{ "success": true, "data": { /* Full Product Resource */ } }`

---

### `GET /admin/products/{publicId}`
Fetch full product detail for editing in the admin form.

---

### `PATCH /admin/products/{publicId}`
Partial update of product attributes, variants, jewellery specifications, or inventory.

---

### `DELETE /admin/products/{publicId}`
Soft-deletes the product (`deleted_at` set). Preserves historical order references and stock movements.

---

### `PATCH /admin/products/{publicId}/status`
Quick inline status toggle (`active`, `draft`, `archived`) from admin table rows.

**Request Payload:**
```json
{
  "status": "archived"
}
```
**Response `200 OK`:** Full updated `Product` resource.

---

### `PATCH /admin/products/{publicId}/stock`
Quick inline stock level adjustment. Updates inventory and logs stock audit movement.

**Request Payload:**
```json
{
  "stock": 100,
  "warehouseCode": "MAIN"
}
```
**Response `200 OK`:** Full updated `Product` resource with updated `inventory.availableQuantity`.

---

### `POST /admin/products/{publicId}/duplicate`
Clones an existing product as a draft with unique SKU (`-COPY...`) and slug for rapid catalogue expansion.

**Response `201 Created`:** Full newly created draft `Product` resource.

---

### Categories Management
- `GET /admin/categories` — List all categories including inactive ones.
- `POST /admin/categories` — Create category.
  ```json
  {
    "name": "Hair Accessories",
    "slug": "hair-accessories",
    "image": "https://cdn.sonaraa.com/categories/hair.jpg",
    "bannerImage": "https://cdn.sonaraa.com/categories/hair-banner.jpg",
    "description": "Bows, claws, clips & hairbands",
    "displayOrder": 5,
    "isActive": true,
    "featuredInNav": true,
    "subcategories": [
      { "name": "Velvet Bows", "slug": "velvet-bows" }
    ]
  }
  ```
- `PATCH /admin/categories/{publicId}` — Update category.
- `DELETE /admin/categories/{publicId}` — Delete category.

---

## 3. Campaigns & Marketing

### Campaigns CRUD
- `GET /admin/campaigns` — List all campaigns.
- `POST /admin/campaigns` — Create campaign:
  ```json
  {
    "title": "Diwali Shimmer 2026",
    "slug": "diwali-shimmer",
    "description": "Celebrate auspicious beginnings with artisanal jewellery",
    "bannerDesktop": "https://cdn.sonaraa.com/campaigns/diwali.jpg",
    "bannerMobile": "https://cdn.sonaraa.com/campaigns/diwali-m.jpg",
    "status": "active",
    "discountPercentage": 15,
    "startDate": "2026-10-15T00:00:00Z",
    "endDate": "2026-11-15T23:59:59Z",
    "displayOrder": 1
  }
  ```
- `GET /admin/campaigns/{publicId}` — Single campaign + linked products.
- `PATCH /admin/campaigns/{publicId}` — Update campaign metadata.
- `DELETE /admin/campaigns/{publicId}` — Delete campaign and detach products.

---

### `PUT /admin/campaigns/{publicId}/products`
Batch assigns products to the campaign with ordering.

**Request Payload:**
```json
{
  "productIds": ["prod-1", "prod-2", "prod-3"]
}
```
**Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "campaignId": "cmp-diwali",
    "syncedCount": 3
  }
}
```

---

### `DELETE /admin/campaigns/{publicId}/products/{productId}`
Removes a single product from the campaign.

---

## 4. Storefront CMS Management

### Hero Slides CRUD
- `GET /admin/hero-slides` — List hero slides.
- `POST /admin/hero-slides` — Create slide (supports both direct image URLs and PNG/JPG file uploads):
  ```json
  {
    "badgeText": "FESTIVE EDIT",
    "heading": "Elegance Lives Forever",
    "subheading": "18K Real Gold Plated Anti-Tarnish Jewellery",
    "ctaLabel": "Shop Now",
    "ctaDestination": "/shop",
    "imageUrl": "https://images.unsplash.com/photo-1535632066927-ab7c9ab60908?auto=format&fit=crop&w=1920&q=85",
    "displayOrder": 1,
    "isActive": true
  }
  ```
  *(Note: Accepts both UI aliases `heading`, `subheading`, `ctaLabel`, `ctaDestination`, `imageUrl` and canonical keys `title`, `subtitle`, `ctaText`, `ctaLink`, `desktopImage`)*.
- `PATCH /admin/hero-slides/{publicId}` — Update slide.
- `DELETE /admin/hero-slides/{publicId}` — Delete slide.

---

### Announcements CRUD
- `GET /admin/announcements` — List announcement banners.
- `POST /admin/announcements` — Create announcement item:
  ```json
  {
    "highlightBadge": "NEW",
    "announcementMessage": "Buy 8 pieces for ₹799 with coupon FLAT8",
    "linkLabel": "Check Offer",
    "linkUrl": "/shop",
    "displayOrder": 1,
    "isActive": true
  }
  ```
  *(Note: Accepts both UI aliases `highlightBadge`, `announcementMessage`, `linkLabel`, `linkUrl` and canonical keys `highlightText`, `text`, `linkText`, `link`)*.
- `PATCH /admin/announcements/{publicId}` — Update announcement.
- `DELETE /admin/announcements/{publicId}` — Delete announcement.

---

### Homepage Sections & Reordering
- `GET /admin/homepage/sections` — List sections configuration.
- `PATCH /admin/homepage/sections/{publicId}` — Toggle visibility or change title/filter:
  ```json
  {
    "title": "Celebrity Favorites",
    "productCount": 6,
    "isEnabled": true
  }
  ```
- `PUT /admin/homepage/sections/reorder` — Transactional drag-and-drop reordering:
  ```json
  {
    "sectionIds": ["sec-trending", "sec-bestsellers", "sec-new-arrivals"]
  }
  ```

---

### Testimonials CRUD
- `GET /admin/testimonials` — List customer testimonials.
- `POST /admin/testimonials` — Create testimonial:
  ```json
  {
    "authorName": "Meera Patel",
    "location": "Mumbai, India",
    "rating": 5,
    "content": "The polish and weight feel like solid 18K gold. Absolutely loved it!",
    "authorImage": "https://cdn.sonaraa.com/reviews/meera.jpg",
    "displayOrder": 1,
    "isActive": true
  }
  ```
- `PATCH /admin/testimonials/{publicId}` — Update testimonial.
- `DELETE /admin/testimonials/{publicId}` — Delete testimonial.

---

## 5. Customer Reviews Moderation

### `GET /admin/reviews`
List reviews with status filtering.

**Query Parameters:** `status=pending|approved|rejected`, `page`, `limit`  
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
      "title": "Pure Luxury!",
      "comment": "Wore it in the ocean, still sparkling.",
      "status": "pending",
      "isApproved": false,
      "verifiedPurchase": true
    }
  ],
  "meta": { "page": 1, "limit": 20, "total": 12, "totalPages": 1 }
}
```

---

### `POST /admin/reviews/{id}/approve`
Approves review and automatically re-indexes product rating and review count.

**Response `200 OK`:** `{ "success": true, "data": { "id": "rev-1", "isApproved": true } }`

---

### `POST /admin/reviews/{id}/reject`
Rejects review and excludes it from public view.

---

### `DELETE /admin/reviews/{id}`
Deletes spam review.

---

## 6. Orders & Fulfilment

### `GET /admin/orders`
Browse customer orders with search and status filtering.

**Query Parameters:**
- `status`: `placed`, `confirmed`, `processing`, `shipped`, `delivered`, `cancelled`
- `search`: Order number (e.g., `SON-884921`), customer name, customer email, or phone.
- `page`, `limit`

**Response `200 OK`:**
```json
{
  "success": true,
  "data": [
    {
      "id": "ord-98213",
      "orderNumber": "SON-884921",
      "createdAt": "2026-11-14T10:00:00.000000Z",
      "items": [ /* OrderItem[] */ ],
      "subtotal": 289,
      "discountTotal": 28.9,
      "shippingFee": 0,
      "grandTotal": 359.1,
      "shippingAddress": {
        "fullName": "Pooja Verma",
        "phone": "+91 98200 12345",
        "city": "Mumbai",
        "state": "Maharashtra"
      },
      "paymentMethod": "upi",
      "paymentStatus": "paid",
      "orderStatus": "confirmed",
      "trackingNumber": null
    }
  ],
  "meta": { "page": 1, "limit": 20, "total": 150, "totalPages": 8 }
}
```

---

### `GET /admin/orders/{id}`
Full order audit details, payment snapshot, and customer shipping breakdown.

---

### `PATCH /admin/orders/{id}/status`
Updates order status, logistics tracking number, and payment status.

**Request Payload:**
```json
{
  "orderStatus": "shipped",
  "trackingNumber": "DTDC-99214488",
  "paymentStatus": "paid"
}
```
**Response `200 OK`:** Returns updated order object.

---

## 7. Brand Settings & Promotional Coupons

### Store Settings
- `GET /admin/settings` — Get current store parameters.
- `PATCH /admin/settings` — Update branding and checkout rules:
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

### Coupons CRUD
- `GET /admin/coupons` — List coupons.
- `POST /admin/coupons` — Create coupon:
  ```json
  {
    "code": "SPARKLE50",
    "description": "Flat ₹50 OFF on orders above ₹599",
    "discountType": "flat",
    "discountValue": 50,
    "minOrderValue": 599,
    "maxDiscount": null,
    "usageLimit": 500,
    "isActive": true
  }
  ```
- `PATCH /admin/coupons/{code}` — Update coupon rule.
- `DELETE /admin/coupons/{code}` — Delete coupon.

---

## 8. Media Upload & Intelligence

### `POST /admin/media/upload`
Uploads product photos, banner artwork, or hero images.

**Headers:** `Content-Type: multipart/form-data`  
**Form Data:**
- `file`: image file (`jpeg, png, jpg, webp, svg`, max 5MB)
- `folder`: optional (`products`, `heroes`, `categories`)

**Response `201 Created`:**
```json
{
  "success": true,
  "data": {
    "url": "http://localhost:8000/storage/media/products/3c81928a-791b-4171-8bc1-12792019281a.jpg",
    "width": 1200,
    "height": 1500,
    "mimeType": "image/jpeg"
  }
}
```

---

### `GET /admin/analytics/overview`
Dashboard analytics for quick business intelligence.

**Query Parameters:**
`from=2026-01-01&to=2026-02-01` (optional date window)

**Response `200 OK`:**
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
      { "day": "Mon", "revenue": 14200, "orders": 18 },
      { "day": "Tue", "revenue": 19400, "orders": 24 },
      { "day": "Wed", "revenue": 15800, "orders": 20 },
      { "day": "Thu", "revenue": 22100, "orders": 28 },
      { "day": "Fri", "revenue": 31200, "orders": 39 },
      { "day": "Sat", "revenue": 45000, "orders": 55 },
      { "day": "Sun", "revenue": 38200, "orders": 47 }
    ],
    "topProducts": [
      {
        "productId": "prod-1",
        "name": "Classic 18K Gold Solitaire Clover Necklace",
        "unitsSold": 86,
        "revenue": 24854
      }
    ]
  }
}
```

