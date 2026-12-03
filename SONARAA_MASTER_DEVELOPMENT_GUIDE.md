# SONARAA --- Master Laravel Backend Development Guide

**Purpose:** Build the Sonaraa single-vendor jewellery e-commerce
backend as a Laravel API consumed by a separate storefront and admin
frontend.

**Status:** Implementation blueprint. It is not a claim that the backend
has been completed, deployed, or security-tested.

------------------------------------------------------------------------

## 1. Product decisions and source-of-truth rules

### Confirmed project decisions

  -----------------------------------------------------------------------
  Area                                Decision
  ----------------------------------- -----------------------------------
  Business model                      Single-vendor jewellery store

  Backend                             Laravel REST API

  Frontend                            Separate application(s),
                                      communicating through JSON API

  Payments                            Razorpay

  Authentication                      Laravel Sanctum with a secure
                                      refresh-token mechanism

  Public identifiers                  Prefixed UUIDs such as
                                      `prod-<uuid>`, `cat-<uuid>`,
                                      `ord-<uuid>`

  Internal database keys              Numeric primary keys are acceptable

  API compatibility                   Preserve the existing Sonaraa API
                                      contract

  Additional business modules         Inventory, Product CRM, Customer
                                      CRM, GST invoices, shipping
                                      integration, Excel import/export,
                                      supplier management, WhatsApp
                                      notifications
  -----------------------------------------------------------------------

### Source-of-truth priority

1.  The supplied **Sonaraa API --- Required Endpoints, Payloads,
    Responses & Flows** document is authoritative for existing endpoint
    paths, field names, response envelopes, sample payloads, and enums.
2.  This guide adds Laravel implementation recommendations where the API
    document does not define internals.
3.  Additional modules (supplier management, GST invoice lifecycle,
    Excel jobs, WhatsApp provider, detailed CRM, refresh-token endpoint)
    are extensions. Their exact API contracts must be agreed with the
    frontend/business owner before implementation.
4.  Do not silently rename API fields, change enum values, or change
    endpoint paths. If a change is required, document it as a versioned
    API change.

**API base URL in the supplied specification:**
`https://api.sonaraa.com/v1`

**Protected request header:** `Authorization: Bearer <access_token>`

------------------------------------------------------------------------

## 2. Required API conventions

### Success response

All successful responses use this envelope:

``` json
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

`meta` is present on list endpoints. Do not add it to ordinary
single-resource responses unless the contract is deliberately revised.

### Error response

``` json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Human readable message",
    "details": [
      { "field": "email", "message": "Invalid email" }
    ]
  }
}
```

Implement a central API exception renderer so validation,
authentication, authorization, not-found, conflict, and unexpected
errors retain this shape.

### JSON naming

-   Keep API request/response fields in the supplied camelCase format
    (`sellingPrice`, `availableQuantity`, `orderStatus`).
-   Database columns may use Laravel-standard snake_case
    (`selling_price`, `available_quantity`, `order_status`).
-   Use explicit Resource classes or DTO/transformer classes to map
    database names to API names.
-   Return absolute media URLs, as required by the supplied contract.

### Enumerations from the API specification

  -----------------------------------------------------------------------
  Enum                                Allowed values
  ----------------------------------- -----------------------------------
  `ProductStatus`                     `active`, `draft`, `archived`

  `StockStatus`                       `in_stock`, `low_stock`,
                                      `out_of_stock`

  `CampaignStatus`                    `draft`, `scheduled`, `active`,
                                      `paused`, `expired`

  `PaymentMethod`                     `razorpay`, `cod`, `upi`

  `PaymentStatus`                     `pending`, `paid`, `failed`

  `OrderStatus`                       `placed`, `confirmed`,
                                      `processing`, `shipped`,
                                      `delivered`, `cancelled`

  `UserRole`                          `admin`, `customer`
  -----------------------------------------------------------------------

Do not introduce extra values into these enums without an API contract
update. Internal states can exist separately if they are not exposed as
these public enum values.

------------------------------------------------------------------------

## 3. Recommended Laravel architecture

Use a modular monolith first. It is simpler to deploy and maintain than
microservices for a single-vendor store, while keeping domain boundaries
clear.

### Suggested directory structure

``` text
app/
  Actions/
    Auth/
    Catalog/
    Checkout/
    Inventory/
    Payments/
    Orders/
  Enums/
  Events/
  Exceptions/
  Http/
    Controllers/
      Api/V1/
        Auth/
        Storefront/
        Customer/
        Admin/
    Middleware/
    Requests/
      Api/V1/
    Resources/
      Api/V1/
  Jobs/
  Listeners/
  Models/
  Notifications/
  Policies/
  Services/
    Payments/
    Shipping/
    Gst/
    WhatsApp/
    Imports/
  Support/
    ApiResponse.php
    PublicId.php
    Money.php
database/
  factories/
  migrations/
  seeders/
routes/
  api.php
tests/
  Feature/Api/V1/
  Unit/
```

### Design rules

-   Controllers should be thin: validate input, call an action/service,
    return a Resource/response.
-   Put business logic in Actions or domain services.
-   Use Form Request classes for validation.
-   Use Policies and middleware for authorization.
-   Use database transactions for order creation, payment confirmation,
    and stock changes.
-   Use queued jobs for email, WhatsApp, Excel imports/exports, invoice
    rendering, and other slow work.
-   Use Laravel API Resources to preserve the frontend contract.
-   Keep provider-specific logic behind interfaces so
    Razorpay/shipping/WhatsApp providers can be changed without
    rewriting order logic.

### Suggested route registration

Use an explicit version prefix:

``` php
Route::prefix('v1')->group(function () {
    // Public, customer and admin routes
});
```

The external base URL is `/v1`; verify the hosting/reverse-proxy
configuration so `/api/v1` is not accidentally exposed if the frontend
expects `/v1`.

------------------------------------------------------------------------

## 4. Database design and relationships

The API specification describes response objects, not a complete SQL
schema. The following is a recommended relational design to support
those contracts and the agreed extensions. Final column choices should
be reviewed against the actual frontend product form and business rules
before migrations are frozen.

### Identity and access

  --------------------------------------------------------------------------
  Table                      Purpose                 Important columns /
                                                     constraints
  -------------------------- ----------------------- -----------------------
  `users`                    Customers and admins    `id`, `public_id`,
                                                     `name`, `email`,
                                                     `phone`, `password`,
                                                     `role`, timestamps;
                                                     unique email

  `personal_access_tokens`   Sanctum access tokens   Sanctum migration

  `refresh_tokens`           Rotating refresh        user, token hash,
                             credentials             expiry, revoked
                                                     timestamp, device
                                                     metadata; store only
                                                     token hash

  `addresses`                Saved customer          user, name, phone,
                             addresses               address lines, pincode,
                                                     city, state, country,
                                                     default flag
  --------------------------------------------------------------------------

Use `UserRole` values `admin` and `customer` in the API. Create the
first admin through a controlled seeder or CLI command, not public
registration. Never allow a client to set its own role.

### Catalogue and Product CRM

  -----------------------------------------------------------------------
  Table                               Purpose
  ----------------------------------- -----------------------------------
  `products`                          Main product details, slug, SKU,
                                      brand, descriptions, prices,
                                      status, inventory settings

  `categories`                        Categories and optional parent
                                      category

  `category_product`                  Many-to-many product/category
                                      relation

  `tags`                              Reusable product tags

  `product_tag`                       Many-to-many product/tag relation

  `product_variants`                  SKU, name, colour, price, MRP,
                                      stock and status per variant

  `product_images`                    Product and variant images, sort
                                      order, hover image marker

  `product_specifications`            Jewellery specifications, or JSON
                                      if the fields are intentionally
                                      flexible

  `product_seo`                       Meta title, description and
                                      keywords

  `campaigns`                         Campaign dates, type, budget limit,
                                      banner and status

  `campaign_product`                  Campaign-to-product assignment
  -----------------------------------------------------------------------

Important product fields from the API contract include `name`, `slug`,
`sku`, `brand`, `shortDescription`, `description`, `highlights`, `mrp`,
`sellingPrice`, `salePrice`, `variants`, `inventory`, `specifications`,
`shipping`, `seo`, and `status`.

Jewellery specification keys shown in the supplied sample include
`jewelleryType`, `baseMetal`, `material`, `plating`,
`antiTarnishCoating`, `finish`, `adjustable`, `hypoallergenic`,
`waterproof`, `warranty`, and `careInstructions`.

**Recommended constraints** - Unique product slug. - Unique SKU where
the business requires it; decide whether SKU uniqueness is global or
variant-level. - Non-negative prices and stock. - `salePrice` must not
exceed the relevant reference price unless the business explicitly
allows it. - Public catalogue queries return active products only. -
Draft and archived products are visible only to authorized admin
endpoints.

### Inventory

Recommended tables:

  -----------------------------------------------------------------------
  Table                               Purpose
  ----------------------------------- -----------------------------------
  `inventory_locations`               Physical stock locations, if more
                                      than one location is needed

  `inventory_levels`                  On-hand, reserved and available
                                      quantities by
                                      product/variant/location

  `inventory_movements`               Immutable stock movement ledger

  `stock_reservations`                Temporary checkout reservation, if
                                      reservation is used

  `stock_adjustments`                 Admin adjustments with reason and
                                      actor
  -----------------------------------------------------------------------

A practical quantity model:

-   `on_hand`: physical quantity currently held.
-   `reserved`: quantity committed to unpaid/processing orders, if
    reservation is enabled.
-   `available`: quantity eligible to sell, derived or maintained
    transactionally.
-   `low_stock_threshold`: product/variant alert threshold.

The API sample exposes `availableQuantity`, `trackInventory`,
`lowStockThreshold`, and `stockStatus`. Calculate `stockStatus`
consistently: - `out_of_stock` when available quantity is zero or
less. - `low_stock` when quantity is positive and at/below threshold. -
`in_stock` otherwise.

If `trackInventory=false`, define and document how stock status should
be represented; do not guess a public value without frontend agreement.

### Orders, payments and fulfilment

  ------------------------------------------------------------------------
  Table                               Purpose
  ----------------------------------- ------------------------------------
  `orders`                            Order header, public ID, order
                                      number, customer, totals, statuses,
                                      address snapshot

  `order_items`                       Product/variant snapshot,
                                      SKU/name/image/price/quantity/line
                                      total

  `payments`                          Provider, Razorpay order/payment
                                      IDs, amount, currency, status,
                                      signature verification metadata

  `payment_webhook_events`            Idempotent record of provider
                                      webhook event IDs and processing
                                      result

  `shipments`                         Carrier, tracking number, status and
                                      shipment timestamps

  `order_status_histories`            Audit trail of status transitions

  `invoices`                          Invoice number, GST breakdown, PDF
                                      path, issue date and status
  ------------------------------------------------------------------------

Store a snapshot of the product name, SKU, image and unit price in
`order_items`. Historical orders must not change when a product is
renamed or repriced.

The supplied order response includes `orderNumber` in the `SON-######`
format, `subtotal`, `discountTotal`, `shippingFee`, `grandTotal`,
`couponApplied`, `paymentMethod`, `paymentStatus`, `orderStatus`, and
payment details including Razorpay order ID, amount in paise and INR
currency.

### Promotions and CMS

  -----------------------------------------------------------------------
  Table                               Purpose
  ----------------------------------- -----------------------------------
  `coupons`                           Code, discount type/value, minimum
                                      order, max discount, active flag

  `coupon_redemptions`                Usage tracking and limits

  `hero_slides`                       Desktop/mobile image, text, CTA,
                                      order and active flag

  `announcements`                     Announcement text and link

  `homepage_sections`                 Section key, title, enabled flag,
                                      display order, product count

  `testimonials`                      Homepage testimonial content

  `store_settings`                    Brand settings and
                                      shipping/gift/COD settings

  `media_assets`                      Uploaded asset metadata and storage
                                      location
  -----------------------------------------------------------------------

The API sample uses coupon fields `code`, `description`, `discountType`,
`discountValue`, `minOrderValue`, `maxDiscount`, `isActive`; store
settings include `brandName`, `tagline`, `supportEmail`, `supportPhone`,
`freeShippingThreshold`, `currencySymbol`, `instagramHandle`,
`codAvailable`, and `giftBoxPrice`.

### Customer engagement

  -----------------------------------------------------------------------
  Table                               Purpose
  ----------------------------------- -----------------------------------
  `product_reviews`                   Rating, title, comment, customer,
                                      approval status

  `review_images`                     Review image references

  `newsletter_subscribers`            Email subscription and consent
                                      evidence

  `wishlists` / `wishlist_items`      Optional server-side wishlist

  `carts` / `cart_items`              Optional server-side cart
  -----------------------------------------------------------------------

The API specification says guest carts/wishlists may remain client-side
and authenticated users may sync them through `/cart` and `/wishlist`.

### Additional agreed extensions

These are not fully specified by the original endpoint contract. Treat
them as separate modules and agree their detailed workflows before
implementation.

  -----------------------------------------------------------------------
  Module                              Recommended tables / records
  ----------------------------------- -----------------------------------
  Supplier management                 `suppliers`, `supplier_contacts`,
                                      `purchase_orders`,
                                      `purchase_order_items`,
                                      `goods_receipts`

  Customer CRM                        `customer_notes`,
                                      `customer_segments`,
                                      `customer_tags`,
                                      `customer_activity_events`,
                                      consent/preferences

  GST                                 `invoices`, `invoice_items`,
                                      `invoice_tax_lines`, credit notes,
                                      tax configuration

  Shipping integration                `shipping_carriers`,
                                      `shipping_serviceability_cache`,
                                      `shipments`,
                                      `shipping_webhook_events`

  Excel import/export                 `import_batches`, `import_rows`,
                                      `export_jobs`, file metadata and
                                      row-level errors

  WhatsApp                            `notification_templates`,
                                      `notification_logs`, provider
                                      message IDs, delivery status
  -----------------------------------------------------------------------

Do not put payment card data, full Razorpay secrets, WhatsApp
credentials, or raw refresh tokens in these tables.

------------------------------------------------------------------------

## 5. Public IDs and model strategy

The project decision is to expose prefixed UUID identifiers while
retaining numeric internal primary keys.

Example formats: - `prod-<uuid>` - `cat-<uuid>` - `var-<uuid>` -
`ord-<uuid>` - `usr-<uuid>` - `camp-<uuid>`

Recommended implementation: - Keep `id` as an internal auto-incrementing
integer. - Add a unique `public_id` column. - Generate the public ID on
the server. - Resolve API route model binding using `public_id` or
explicit query scopes. - Never accept a client-supplied public ID during
normal create operations. - Keep order number (`SON-######`) distinct
from order public ID.

Example migration fragment:

``` php
$table->id();
$table->string('public_id', 50)->unique();
```

Example model approach:

``` php
public function getRouteKeyName(): string
{
    return 'public_id';
}
```

If route parameters have different semantics (for example product detail
uses slug but related-products uses product ID), implement separate
explicit lookups rather than assuming every route uses the same key.

------------------------------------------------------------------------

## 6. Authentication and authorization

### Contract endpoints

  Method   Endpoint              Access
  -------- --------------------- -----------------------------------------
  POST     `/auth/login`         Public
  POST     `/auth/register`      Public
  POST     `/auth/admin/login`   Public endpoint, admin credentials only
  POST     `/auth/logout`        Authenticated
  GET      `/auth/me`            Authenticated

Login response must preserve:

``` json
{
  "success": true,
  "data": {
    "accessToken": "token",
    "refreshToken": "refresh-token",
    "user": {
      "id": "usr-cust-1",
      "name": "Sonaraa Queen",
      "email": "queen@sonaraa.com",
      "role": "customer"
    }
  }
}
```

### Sanctum and refresh-token recommendation

Sanctum provides personal access tokens; a separate refresh-token
lifecycle is an additional implementation requirement. The original API
sample returns `refreshToken`, but does not define a refresh endpoint or
rotation protocol. Confirm the refresh endpoint contract with the
frontend before implementing it.

Recommended secure design: 1. Generate a high-entropy random refresh
token. 2. Return it once to the client. 3. Store only a cryptographic
hash in `refresh_tokens`. 4. Set an explicit expiry and device/session
metadata. 5. Rotate on refresh; revoke the previous token. 6. Detect
reuse of a revoked token and revoke the related token family/session. 7.
Logout revokes the current access token and relevant refresh token. 8.
Never log bearer or refresh tokens.

For browser clients, consider secure, HttpOnly, SameSite cookies for
refresh credentials if the deployment and frontend architecture support
them. For mobile clients, use platform secure storage. Agree the
transport with the frontend team.

### Authorization

-   Customer routes must enforce ownership: a customer can only access
    their own account orders, cart, wishlist and addresses.
-   Admin routes must require both authentication and `role=admin`.
-   Public registration always creates a customer.
-   Admin creation must be controlled and audited.
-   Add rate limits to login, registration, coupon validation,
    newsletter and review submission.

Use Laravel Policies for resource ownership and an admin middleware or
Gate for admin-only routes.

------------------------------------------------------------------------

## 7. Endpoint implementation checklist

The paths below follow the supplied Sonaraa API specification. Use the
exact response envelope and camelCase fields.

### 7.1 Authentication

-   [ ] `POST /auth/login`
-   [ ] `POST /auth/register`
-   [ ] `POST /auth/admin/login`
-   [ ] `POST /auth/logout`
-   [ ] `GET /auth/me`

Validation recommendations: - Email required, valid and normalized. -
Password required; use a strong minimum length and Laravel Hash. -
Registration email unique. - Phone normalized consistently. - Never
return password/hash. - Generic login failure message to avoid account
enumeration. - Admin login must reject customer accounts.

### 7.2 Public catalogue

-   [ ] `GET /products`
-   [ ] `GET /products/{slug}`
-   [ ] `GET /products/{id}/related?limit=4`
-   [ ] `GET /categories`
-   [ ] `GET /categories/{slug}`
-   [ ] `GET /campaigns`
-   [ ] `GET /campaigns/{slug}`

`GET /products` filters defined by the contract: - `categorySlug` -
`tag` - `search` - `minPrice` - `maxPrice` - `sortBy`: `recommended`,
`price-asc`, `price-desc`, `rating`, `newest` - `page` - `limit` -
`campaignSlug`

Validation: - Clamp `limit` to a safe maximum. - Validate `page >= 1`. -
Validate numeric price bounds and `minPrice <= maxPrice`. - Whitelist
sort fields; never pass arbitrary request values into SQL `orderBy`. -
Search only intended indexed fields. - Public product detail must not
expose draft or archived products.

### 7.3 Homepage and public content

-   [ ] `GET /homepage`
-   [ ] `GET /announcements`
-   [ ] `GET /hero-slides`
-   [ ] `GET /homepage/sections`
-   [ ] `GET /testimonials`
-   [ ] `GET /settings`

Prefer `/homepage` for first paint. It returns settings, announcements,
hero slides, sections, testimonials and featured products grouped by
section.

`GET /settings` must expose public brand settings only. Do not return
secrets or private operational settings.

### 7.4 Reviews and newsletter

-   [ ]
    `GET /products/{productId}/reviews?page=&limit=&approvedOnly=true`
-   [ ] `POST /products/{productId}/reviews`
-   [ ] `POST /newsletter/subscribe`

Reviews should be created pending moderation (`isApproved=false`) and
only approved reviews should appear publicly when requested. Validate
rating range, text length and image URLs/uploads. Recommended: require
authentication and verify purchase for a verified-purchase badge; the
supplied contract permits optional authentication, so confirm the
desired rule with the business.

Newsletter: validate and normalize email, prevent duplicate
subscriptions, and record consent source/time. The sample response
includes a welcome message; only promise a discount code if the
promotion is actually configured and delivered.

### 7.5 Coupons and shipping estimate

-   [ ] `POST /coupons/validate`
-   [ ] `GET /shipping/estimate?pincode=...&subtotal=...`

Coupon validation should check: - Active status and validity dates (if
configured). - Minimum order value. - Discount type and amount. -
Maximum discount. - Usage limits and customer eligibility. - Whether the
coupon can combine with other offers.

The client-provided subtotal is useful for a preliminary estimate only.
Recalculate the actual eligible subtotal from database prices during
order creation.

Shipping estimate should validate pincode and return serviceability,
fee, estimated delivery window and free-shipping threshold. The sample
contract shows `pincode`, `city`, `state`, `serviceable`, `shippingFee`,
`estimatedDays`, and `freeShippingThreshold`.

### 7.6 Checkout and orders

-   [ ] `POST /orders`
-   [ ] `POST /orders/{orderId}/confirm-payment`
-   [ ] `GET /orders/{orderId}`
-   [ ] `GET /account/orders`

Order create payload uses: - `items`: `productId`, `variantId`,
`quantity` - `couponCode` - `shippingAddress` - `paymentMethod`:
`razorpay`, `cod`, or `upi` - `upiApp` (when applicable) - `giftBox`

Never trust client-supplied prices or totals. Resolve product and
variant records from the database and calculate: - line item price -
subtotal - coupon discount - gift box price - shipping fee - grand
total - tax components, once GST rules are confirmed

Use a DB transaction and lock inventory rows while checking/decrementing
stock. Validate product active status, variant ownership, quantity,
stock, coupon, COD availability and pincode serviceability.

The supplied example order response includes `id`, `orderNumber`,
`createdAt`, `items`, `subtotal`, `discountTotal`, `shippingFee`,
`grandTotal`, `couponApplied`, `shippingAddress`, `paymentMethod`,
`paymentStatus`, `orderStatus`, and optional `payment`.

### 7.7 Optional customer cart and wishlist

-   [ ] `GET /cart`
-   [ ] `PUT /cart`
-   [ ] `GET /wishlist`
-   [ ] `PUT /wishlist`

These are authenticated sync endpoints. Return server-priced cart
totals; do not treat client prices as authoritative.

### 7.8 Admin product and category management

-   [ ] `GET /admin/products`
-   [ ] `GET /admin/products/{id}`
-   [ ] `POST /admin/products`
-   [ ] `PATCH /admin/products/{id}`
-   [ ] `DELETE /admin/products/{id}`
-   [ ] `GET /admin/categories`
-   [ ] `POST /admin/categories`
-   [ ] `PATCH /admin/categories/{id}`
-   [ ] `DELETE /admin/categories/{id}`

Product CRUD must support the contract's core product fields, variants,
inventory, specifications, shipping and SEO. Use nested validation and
database transactions when updating related records.

Prefer soft delete or archive for products referenced by historical
orders. Do not hard-delete order history or stock ledger records.

### 7.9 Admin campaigns, CMS and reviews

-   [ ] CRUD `/admin/campaigns`
-   [ ] `PUT /admin/campaigns/{id}/products`
-   [ ] `DELETE /admin/campaigns/{id}/products/{productId}`
-   [ ] `GET/POST /admin/hero-slides`
-   [ ] `PATCH/DELETE /admin/hero-slides/{id}`
-   [ ] `GET/POST /admin/announcements`
-   [ ] `PATCH/DELETE /admin/announcements/{id}`
-   [ ] `GET /admin/homepage/sections`
-   [ ] `PATCH /admin/homepage/sections/{id}`
-   [ ] `PUT /admin/homepage/sections/reorder`
-   [ ] `GET /admin/reviews?status=pending|approved|rejected`
-   [ ] `POST /admin/reviews/{id}/approve`
-   [ ] `POST /admin/reviews/{id}/reject`
-   [ ] `DELETE /admin/reviews/{id}`

For reorder operations, validate that submitted IDs belong to the
section set and that each appears only once. Use a transaction.

### 7.10 Admin orders, settings, coupons, media and analytics

-   [ ] `GET /admin/orders`
-   [ ] `GET /admin/orders/{id}`
-   [ ] `PATCH /admin/orders/{id}/status`
-   [ ] `GET /admin/settings`
-   [ ] `PATCH /admin/settings`
-   [ ] `GET/POST /admin/coupons`
-   [ ] `PATCH/DELETE /admin/coupons/{code}`
-   [ ] `POST /admin/media/upload`
-   [ ] `GET /admin/analytics/overview?from=&to=`

Admin order status payload in the supplied contract:

``` json
{
  "orderStatus": "shipped",
  "trackingNumber": "DTDC-99214488",
  "paymentStatus": "paid"
}
```

Validate allowed transitions. For example, do not allow a delivered
order to silently revert to placed. Define cancellation/refund behavior
before enabling cancellation from admin.

Media upload uses `multipart/form-data` with `file` and optional folder
`products|heroes|categories`. Validate file size, MIME type and image
dimensions; generate safe names; store on configured object storage/CDN;
return absolute URL, width, height and MIME type.

Analytics response fields in the supplied sample include total
revenue/orders/products, active products/campaigns, low stock count,
pending reviews, revenue by day and top products. Define revenue
semantics (paid orders only? net of refunds? tax inclusive?) with the
business before reporting.

------------------------------------------------------------------------

## 8. Razorpay payment integration

Razorpay is the selected gateway. The supplied API contract uses
Razorpay order creation and client-side confirmation.

### Recommended payment sequence

1.  Customer submits checkout.
2.  Backend recalculates the order total.
3.  Backend creates a local order with pending payment.
4.  Backend creates a Razorpay Order using server-side credentials and
    the calculated amount in paise.
5.  Backend stores the Razorpay order ID and amount against the local
    order.
6.  Backend returns the Razorpay order ID, amount in paise and currency
    to the frontend.
7.  Frontend opens Razorpay Checkout.
8.  Frontend receives payment ID and signature.
9.  Frontend calls `POST /orders/{orderId}/confirm-payment`.
10. Backend verifies the signature using the Razorpay secret and stored
    Razorpay order ID.
11. Backend marks payment paid only after successful verification.
12. Backend updates order state and inventory exactly once.

### Important security rules

-   Razorpay Key Secret must exist only on the server.
-   Never accept a client-reported `paymentStatus=paid` as proof.
-   Verify signature server-side using the official Razorpay
    verification method.
-   Validate the payment belongs to the expected Razorpay order and
    exact amount/currency.
-   Use webhooks as an additional source of payment truth and reconcile
    delayed/duplicate callbacks.
-   Verify webhook signatures using the raw request body and configured
    webhook secret.
-   Store webhook event IDs and process each event idempotently.
-   Never log secrets or full sensitive payment payloads.
-   Do not fulfill the same order twice.

### Idempotency

Use a unique constraint for provider payment IDs and webhook event IDs.
Make confirm-payment safe to retry: a repeated valid confirmation must
return the existing paid state without decrementing stock or creating a
second invoice.

The original specification provides the confirmation payload:

``` json
{
  "razorpayPaymentId": "pay_MxY...",
  "razorpayOrderId": "order_MxY...",
  "razorpaySignature": "abc123..."
}
```

### COD

For COD: - No Razorpay order object is required. - Validate COD is
enabled and serviceable for the destination. - Keep payment status
`pending`. - Confirm the order according to the business's COD
acceptance process. - Collect payment status at delivery/settlement
through an auditable admin or carrier update.

------------------------------------------------------------------------

## 9. Inventory integrity and order cancellation

The supplied implementation notes require stock decrement on confirmed
paid/COD-accepted orders and restoration on cancellation. The exact
reservation policy is not specified.

### Recommended transaction pattern

``` php
DB::transaction(function () use ($items) {
    // Load and lock each inventory row with lockForUpdate().
    // Verify requested quantity against available stock.
    // Create order and immutable order item snapshots.
    // Record stock movements with a unique source reference.
    // Update available/on-hand quantities consistently.
});
```

For multiple items, lock rows in a deterministic order (for example
ascending inventory row ID) to reduce deadlock risk.

### Stock movement types

Recommended internal movement types: - `opening` - `purchase_received` -
`sale` - `sale_cancelled` - `customer_return` - `damage` -
`manual_adjustment` - `transfer_in` - `transfer_out`

These are internal ledger types, not additions to the public
`StockStatus` enum.

### Cancellation rules to decide

-   Can a customer cancel before shipment?
-   Does cancellation require admin approval?
-   What happens if payment is already captured?
-   Is a refund automatic or manual?
-   When is stock released: at payment, COD acceptance, shipment, or
    cancellation?
-   What happens to a partial shipment or partial cancellation?

Do not restore stock just because a client sends a cancellation request.
Perform a permitted state transition and create one compensating stock
movement.

------------------------------------------------------------------------

## 10. GST invoices --- extension module

The original API document does not define GST fields, invoice endpoints,
tax rates, or invoice numbering. Confirm these with the
accountant/business owner before implementation.

Recommended design: - Store seller GSTIN and registered address in
protected store settings. - Capture buyer billing address and GSTIN only
where applicable. - Store tax snapshots on order items/invoice lines so
historic invoices remain stable. - Support intra-state and inter-state
tax treatment according to applicable tax advice. - Define whether
prices are tax-inclusive or tax-exclusive. - Define discount allocation
across line items before calculating tax. - Generate invoice numbers
using a concurrency-safe sequence. - Preserve invoice PDFs and audit
revisions/credit notes. - Do not infer tax rates from jewellery category
or material; obtain approved tax mapping.

Potential fields: - invoice number/date - seller and buyer legal
details - place of supply - HSN/SAC - taxable value - discount - tax
type and rate - CGST/SGST/IGST amounts - total invoice value - order
reference - PDF storage URL/path

Suggested future endpoints (proposed, not in the supplied contract): -
`GET /account/orders/{orderId}/invoice` -
`GET /admin/orders/{orderId}/invoice` -
`POST /admin/orders/{orderId}/invoice/regenerate` (restricted and
audited)

------------------------------------------------------------------------

## 11. Shipping integration --- extension module

The supplied API defines a shipping estimate endpoint and order tracking
number field, but does not name a shipping carrier or provider.

Build a provider-neutral interface: - `checkServiceability(pincode)` -
`estimateRate(destination, package)` - `createShipment(order)` -
`cancelShipment(shipment)` - `trackShipment(trackingNumber)` -
`verifyWebhook(request)`

Keep carrier credentials in environment secrets. Store provider
request/response identifiers, but redact personal data and secrets from
logs.

Recommended operational flow: 1. Estimate serviceability before order
placement. 2. Revalidate serviceability during checkout. 3. Create
shipment only when the order is eligible for fulfilment. 4. Store
carrier and tracking number. 5. Process signed carrier webhooks
idempotently. 6. Update order status only after validating the event and
permitted transition. 7. Reconcile shipments that have not updated
within an agreed interval.

Provider selection, pickup address, packaging rules, COD remittance and
return-to-origin rules remain business decisions.

------------------------------------------------------------------------

## 12. Supplier management --- extension module

Suggested supplier workflow: 1. Admin creates supplier profile and
contact details. 2. Admin drafts purchase order with product/variant
lines. 3. Purchase order is reviewed/approved. 4. Supplier receives the
purchase order. 5. Goods are received and checked. 6. Accepted
quantities create inventory receipt movements. 7. Damaged/short
quantities are recorded separately. 8. Supplier invoice and payment
status are tracked.

Suggested entities: - Supplier - Supplier contact - Purchase order -
Purchase order item - Goods receipt - Goods receipt item - Supplier
invoice/payment record

Do not increase stock when a purchase order is merely created. Increase
stock only when goods are physically received and accepted.

------------------------------------------------------------------------

## 13. Customer CRM and WhatsApp notifications --- extensions

### Customer CRM

Start with operationally useful and privacy-conscious features: -
Customer profile and contact details. - Order history and lifetime order
value definitions. - Customer notes with actor and timestamp. - Customer
tags/segments. - Support interactions. - Consent and communication
preferences. - Customer activity events with retention limits.

Restrict access to customer data by role. Record admin access to
sensitive customer records where appropriate. Do not expose CRM notes in
public customer endpoints.

### WhatsApp

The provider is not specified. Implement a provider adapter rather than
hard-coding a vendor.

Potential event-triggered notifications: - order placed - payment
confirmed - order shipped with tracking - order delivered -
cancellation/refund update - back-in-stock alert, if consented

Rules: - Use approved templates where the provider requires them. -
Obtain and record required customer consent. - Respect opt-outs and
communication preferences. - Queue messages; do not block checkout
waiting for WhatsApp. - Record provider message ID, template, delivery
status and failure reason. - Do not include unnecessary sensitive
information in message content. - Never claim a message was delivered
until provider status confirms it.

------------------------------------------------------------------------

## 14. Excel import and export --- extension module

The original API specification does not define spreadsheet schemas.
Define and version each template before coding.

### Import design

1.  Admin uploads file.
2.  Validate extension, MIME type, size and worksheet/header names.
3.  Create an import batch record.
4.  Parse rows in chunks through a queued job.
5.  Validate each row independently.
6.  Resolve category, tags, variant and SKU references.
7.  Apply an explicit duplicate policy: reject, update, or skip.
8.  Write successful rows in transactions.
9.  Store row-level errors with row number and field.
10. Show a downloadable error report and final counts.

Do not load a very large workbook fully into memory. Do not run
arbitrary formulas or macros. Treat spreadsheet values as untrusted
input.

### Export design

-   Queue large exports.
-   Apply admin authorization and filters.
-   Use stable column headings and documented formats.
-   Protect formula-like user values against spreadsheet formula
    injection.
-   Store exports privately with expiring download links.
-   Audit who generated and downloaded sensitive exports.

------------------------------------------------------------------------

## 15. Validation, security and operational controls

### General security checklist

-   [ ] HTTPS only in production.
-   [ ] Secrets in environment/secret manager, never committed.
-   [ ] Strong password hashing via Laravel Hash.
-   [ ] Sanctum tokens scoped and revocable.
-   [ ] Refresh-token hashing, expiry and rotation.
-   [ ] Role checks on every admin endpoint.
-   [ ] Ownership checks on customer resources.
-   [ ] Rate limits for authentication and public write endpoints.
-   [ ] CORS restricted to approved frontend origins.
-   [ ] Strict request validation and mass-assignment protection.
-   [ ] SQL queries use Eloquent/query bindings; no raw interpolated
    input.
-   [ ] Upload MIME/type/size validation and safe storage.
-   [ ] Secrets and personal data redacted from logs.
-   [ ] Audit logs for admin product, stock, order, settings and
    customer actions.
-   [ ] Backups and restore tests.
-   [ ] Dependency and server patching process.
-   [ ] Production error responses do not expose stack traces.

### Money handling

-   Use decimal database columns or integer minor units consistently.
-   Avoid floating-point arithmetic for financial totals.
-   Razorpay amount is in paise; INR rupees to paise conversion must be
    exact.
-   Document rounding rules for percentage discounts and GST.
-   Use the same money calculation service for checkout, coupon
    validation and invoice generation.

### API operational behavior

-   Set pagination defaults and maximums.
-   Use consistent HTTP status codes.
-   Return 401 for unauthenticated, 403 for unauthorized, 404 for
    missing resources, 422 for validation errors, and 409 for state
    conflicts where appropriate.
-   Add request IDs/correlation IDs to logs.
-   Use idempotency for order creation and payment processing. The
    supplied specification specifically recommends an `Idempotency-Key`
    on order creation.
-   Document API changes and maintain backward compatibility.

------------------------------------------------------------------------

## 16. Testing strategy

### Unit tests

-   Price and discount calculation.
-   Coupon eligibility.
-   Shipping fee/free-shipping threshold.
-   Stock status calculation.
-   Public ID generation.
-   Order state transition rules.
-   GST calculations after rules are approved.
-   Signature verification wrapper behavior.

### Feature tests

-   Customer registration/login/logout/me.
-   Admin login and admin-only access.
-   Public product list filters and sorting.
-   Draft/archived product invisibility.
-   Product detail and related products.
-   Homepage aggregation.
-   Review moderation.
-   Coupon validation.
-   Shipping estimate validation.
-   Checkout with valid and invalid stock.
-   Razorpay confirmation success/failure/replay.
-   COD checkout.
-   Customer order ownership.
-   Cart/wishlist sync.
-   Admin CRUD and CMS reorder.
-   Media upload validation.
-   Admin order status transitions.

### Concurrency and reliability tests

-   Two users attempt to buy the final unit.
-   Duplicate order request with same idempotency key.
-   Duplicate payment confirmation.
-   Duplicate Razorpay webhook.
-   Cancellation racing with shipment.
-   Duplicate import rows.
-   Repeated supplier receipt request.

### Frontend contract tests

Create fixtures from the supplied API examples and assert exact: -
endpoint path - HTTP method - camelCase field names - enum values -
response envelope - nullability and list pagination metadata

Do not mark the API complete until the frontend can consume the
responses without adapters or contract-breaking changes.

------------------------------------------------------------------------

## 17. Deployment and environment

### Environment variables (illustrative names)

``` dotenv
APP_NAME=Sonaraa
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.sonaraa.com

DB_CONNECTION=mysql
DB_HOST=
DB_PORT=3306
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=

CACHE_STORE=redis
QUEUE_CONNECTION=redis
SESSION_DRIVER=redis

FILESYSTEM_DISK=s3
AWS_ACCESS_KEY_ID=
AWS_SECRET_ACCESS_KEY=
AWS_DEFAULT_REGION=
AWS_BUCKET=

RAZORPAY_KEY_ID=
RAZORPAY_KEY_SECRET=
RAZORPAY_WEBHOOK_SECRET=

SHIPPING_PROVIDER=
SHIPPING_API_KEY=

WHATSAPP_PROVIDER=
WHATSAPP_API_TOKEN=
WHATSAPP_WEBHOOK_SECRET=
```

Only configure variables for providers actually selected. Never put real
credentials in source control, sample files, screenshots or AI prompts.

### Production checklist

-   [ ] Production database created and least-privilege user configured.
-   [ ] HTTPS and DNS configured.
-   [ ] `APP_DEBUG=false`.
-   [ ] Secrets injected securely.
-   [ ] Queue worker supervised.
-   [ ] Scheduler configured if scheduled
    campaigns/cleanup/reconciliation are used.
-   [ ] Storage/CDN configured and URL generation tested.
-   [ ] Migrations reviewed and backed up before deployment.
-   [ ] Health check endpoint configured without leaking internals.
-   [ ] Logs, errors and queue failures monitored.
-   [ ] Database backups automated and restore tested.
-   [ ] Razorpay test and live modes separated.
-   [ ] Webhook URL configured and verified.
-   [ ] Admin account provisioned securely.
-   [ ] CORS and rate limits verified.
-   [ ] End-to-end smoke test completed.

------------------------------------------------------------------------

## 18. Recommended implementation phases

Build in dependency order. Each phase must pass tests before the next
begins.

### Phase 0 --- Contract and repository baseline

-   Inspect existing Laravel version, PHP version, packages, routes,
    migrations and frontend API calls.
-   Save the supplied API specification in the repository.
-   Create an endpoint/field/enum contract checklist.
-   Identify any existing implementation before adding duplicate tables
    or routes.
-   Confirm refresh-token endpoint, shipping provider, GST rules and
    WhatsApp provider.

**Exit criteria:** reviewed architecture and a no-breaking-change plan.

### Phase 1 --- Foundation

-   API response helper and exception renderer.
-   API version prefix.
-   Public ID generator.
-   User model, roles, Sanctum and refresh-token lifecycle.
-   Admin middleware/policies.
-   Factories, seeders and baseline tests.

**Exit criteria:** auth endpoints work and response envelope matches
contract.

### Phase 2 --- Catalogue

-   Categories, products, tags, variants, images, specifications and
    SEO.
-   Product resources and filters.
-   Public catalogue endpoints.
-   Admin product/category CRUD.
-   Media upload.

**Exit criteria:** frontend product listing/detail and admin product
form work with exact contract.

### Phase 3 --- CMS and promotions

-   Campaigns and product assignment.
-   Hero slides, announcements, homepage sections and testimonials.
-   Store settings.
-   Coupons.
-   Homepage aggregate endpoint.

**Exit criteria:** admin CMS changes appear on public homepage and
catalogue.

### Phase 4 --- Inventory

-   Inventory levels and movement ledger.
-   Low-stock calculation and admin adjustments.
-   Transactional stock checks.
-   Inventory reports.

**Exit criteria:** concurrent sale tests prevent overselling.

### Phase 5 --- Checkout and payments

-   Cart/wishlist sync if required.
-   Shipping estimate.
-   Server-side pricing and coupon calculations.
-   Order and order-item snapshots.
-   Razorpay order creation and signature verification.
-   Webhook reconciliation and idempotency.
-   COD flow.

**Exit criteria:** complete test-mode purchase and duplicate-callback
tests pass.

### Phase 6 --- Fulfilment, reviews and analytics

-   Order admin list/detail/status transitions.
-   Tracking number and shipment adapter.
-   Customer order history.
-   Review submission/moderation.
-   Analytics overview.

**Exit criteria:** customer and admin order lifecycle works end-to-end.

### Phase 7 --- Business extensions

-   GST invoices after tax rules are approved.
-   Supplier and purchase receiving.
-   Customer CRM.
-   Excel import/export.
-   WhatsApp notifications.
-   Provider-specific shipping integration.

**Exit criteria:** each extension has a signed-off contract, tests,
audit trail and operational documentation.

### Phase 8 --- Hardening and launch

-   Security review.
-   Load/concurrency tests.
-   Backup/restore drill.
-   Production deployment and monitoring.
-   Frontend UAT and API contract sign-off.

**Exit criteria:** all launch blockers closed and rollback plan tested.

------------------------------------------------------------------------

## 19. AI IDE implementation instructions

Use the following prompt as the project-level instruction for an AI
coding IDE. Work one phase at a time; do not ask the AI to generate the
entire application in one response.

### Master AI IDE prompt

> You are the senior Laravel backend engineer for Sonaraa, a
> single-vendor jewellery e-commerce platform.
>
> Build a maintainable, secure, modular Laravel REST API for a separate
> storefront and admin frontend.
>
> The source-of-truth API contract is the repository document
> `SONARAA_API_SPEC.md` (copy the supplied endpoint specification into
> this file). Preserve every specified endpoint path, HTTP method,
> camelCase JSON field, response envelope, enum and example behavior
> unless an approved contract change is documented.
>
> Project decisions: - Laravel API backend, separate frontend. -
> Razorpay payment gateway. - Sanctum authentication plus securely
> hashed, expiring, rotating refresh tokens. - Roles are `admin` and
> `customer`. - Public IDs are prefixed UUIDs; numeric internal primary
> keys are acceptable. - Single-vendor business. - Additional planned
> modules: inventory, Product CRM, Customer CRM, GST invoices, shipping
> integration, Excel import/export, supplier management and WhatsApp
> notifications.
>
> Engineering rules: 1. First inspect the repository and report
> Laravel/PHP versions, current packages, existing routes, models,
> migrations and tests. Do not overwrite or duplicate existing work. 2.
> Produce a concise implementation plan and identify missing business
> decisions before coding. 3. Implement only the requested phase. Do not
> scaffold unrelated future modules prematurely. 4. Use Form Requests,
> Policies, API Resources, Actions/services, database transactions,
> queues and tests. 5. Keep API JSON camelCase while database naming may
> be snake_case. 6. Use the standard `{success,data,meta?}` and
> `{success:false,error:{code,message,details?}}` envelopes. 7. Never
> trust frontend prices, discounts, shipping fees, order totals or
> payment status. 8. Protect admin routes and enforce customer
> ownership. 9. Make checkout, inventory movement, order creation,
> payment confirmation and webhook processing transactional/idempotent.
> 10. Never expose secrets or store raw refresh tokens. 11. Do not
> invent GST rates, shipping providers, WhatsApp providers, invoice
> rules or refresh endpoint contracts. Mark them as pending decisions.
> 12. After each change, run relevant tests, migrations against a
> disposable test database, formatter and static checks available in the
> repository. 13. Report files changed, commands run, test results,
> known gaps and next steps. Never claim a test passed unless it was
> actually executed.
>
> Begin with Phase 0 only. Do not write application code until the
> repository audit and contract gap list are presented.

### Phase-specific prompts

**Phase 1 --- Foundation**

> Implement Phase 1 from `SONARAA_MASTER_DEVELOPMENT_GUIDE.md`: response
> envelopes, exception rendering, `/v1` routing, public IDs,
> users/roles, Sanctum, refresh-token storage/rotation/revocation, admin
> authorization, seeders and feature tests. Preserve the supplied
> login/register/logout/me response shape. First confirm the refresh
> endpoint contract; if it is absent, propose one and wait for approval.

**Phase 2 --- Catalogue**

> Implement categories, products, tags, variants, images, jewellery
> specifications, shipping metadata, SEO, public product
> listing/detail/related endpoints, admin product/category CRUD and
> media upload. Match the API specification exactly. Include migrations,
> relationships, requests, resources, policies, factories and tests.
> Ensure only active products are public.

**Phase 3 --- CMS and promotions**

> Implement campaigns, campaign-product assignment, hero slides,
> announcements, homepage sections, testimonials, public settings,
> coupons and the aggregated homepage endpoint. Add ordering, validation
> and admin authorization. Test that admin changes appear in public
> responses.

**Phase 4 --- Inventory**

> Implement inventory levels, stock movement ledger, low-stock status
> and admin adjustments. Use database row locks and transactions. Add
> concurrency tests for the last available unit. Preserve public stock
> fields and enum values.

**Phase 5 --- Checkout and Razorpay**

> Implement shipping estimate, cart pricing, coupon calculation, order
> creation, order snapshots, Razorpay order creation, signature
> verification, webhook handling, idempotency and COD. Never trust
> client totals. Add duplicate request, duplicate webhook, invalid
> signature and overselling tests.

**Phase 6 --- Operations**

> Implement account order history, admin order management, permitted
> status transitions, tracking number updates, product
> reviews/moderation and analytics overview. Add ownership and audit
> tests.

**Phase 7 --- Extensions**

> Implement only the approved extension module (GST, shipping provider,
> supplier management, CRM, Excel or WhatsApp). Before coding, list the
> missing business/provider rules and proposed API contract. Wait for
> approval where the rule changes financial, legal, privacy or
> fulfilment behavior.

------------------------------------------------------------------------

## 20. Definition of done

A feature is complete only when: - \[ \] Migration and rollback are
reviewed. - \[ \] Model relationships and constraints are correct. - \[
\] Request validation is implemented. - \[ \] Authorization and
ownership checks are tested. - \[ \] API response matches the
contract. - \[ \] Unit and feature tests pass. - \[ \] Failure and
duplicate-request behavior is handled. - \[ \] Logs do not expose
secrets or unnecessary personal data. - \[ \] API documentation/examples
are updated. - \[ \] Frontend integration has been verified. - \[ \]
Deployment/configuration requirements are documented.

------------------------------------------------------------------------

## 21. Open decisions before production

These points are not fully answered by the supplied API specification.
Assign an owner and approve them before the related module is finalized.

  -----------------------------------------------------------------------
  Decision                            Needed from
  ----------------------------------- -----------------------------------
  Laravel and PHP target versions     Technical owner

  Exact refresh-token endpoint,       Backend + frontend
  expiry and cookie/header strategy   

  Razorpay webhook event list and     Payments owner
  refund workflow                     

  Whether stock is reserved at order  Operations
  creation or deducted at payment/COD 
  acceptance                          

  COD eligibility, confirmation and   Business
  cancellation rules                  

  Shipping carrier/provider and       Operations
  pickup/return rules                 

  GSTIN, HSN mapping,                 Accountant/business
  tax-inclusive/exclusive prices and  
  invoice rules                       

  Invoice numbering and credit-note   Accountant/business
  workflow                            

  Supplier approval and goods-receipt Inventory owner
  workflow                            

  Excel templates and duplicate-row   Admin/business
  policy                              

  WhatsApp provider, approved         Marketing/business
  templates and consent workflow      

  Customer CRM data retention and     Business/privacy owner
  staff access                        

  Analytics revenue definition and    Finance/business
  refund treatment                    
  -----------------------------------------------------------------------

------------------------------------------------------------------------

## 22. Final implementation rule

Treat the supplied API specification as the compatibility contract.
Build the Laravel backend in small verified phases, and keep extensions
clearly separated from the existing storefront API. A working endpoint
is not complete until its response shape, permissions, validation,
failure handling, database integrity and frontend integration have all
been tested.
