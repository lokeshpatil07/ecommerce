# Sonaraa Laravel API — Phase 1 foundation + Product CRM

This is a Laravel 13 / PHP 8.3+ drop-in implementation scaffold aligned to the supplied Sonaraa API contract. It contains authentication with rotating refresh tokens, prefixed public UUIDs, category/brand/tag/product CRUD, product variants, images, jewellery specifications, SEO metadata, inventory records, seeders, routes, and feature-test examples.

> This is a source package, not a pre-installed Laravel application. Create a fresh Laravel project first, then copy these files into it. Configure the required packages and run migrations/tests. External services (Razorpay, shipping, WhatsApp, CDN) are intentionally not represented as working integrations in this phase.

## 1. Requirements
- PHP 8.3+
- Laravel 13 (the source uses standard Laravel Eloquent, Sanctum and API resources)
- MySQL 8+ / MariaDB with JSON support
- Composer

## 2. Create project and install dependencies
```bash
composer create-project laravel/laravel sonaraa-api
cd sonaraa-api
php artisan install:api
composer require spatie/laravel-permission
```
Copy this package's `app/`, `database/`, `routes/api.php`, and `tests/` into the Laravel project, merging directories carefully. Replace or merge `app/Providers/AppServiceProvider.php` so the `admin` gate is registered. The implementation uses a simple `users.role` field for the initial `admin` / `customer` boundary; Spatie can be introduced for granular staff permissions in the next phase.

## 3. Environment
```env
APP_NAME=Sonaraa
APP_ENV=local
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sonaraa
DB_USERNAME=root
DB_PASSWORD=

SANCTUM_STATEFUL_DOMAINS=localhost,127.0.0.1
SESSION_DOMAIN=localhost
SONARAA_REFRESH_TOKEN_DAYS=30
SONARAA_ADMIN_EMAIL=admin@sonaraa.local
SONARAA_ADMIN_PASSWORD=use-a-unique-long-password
```

Create database `sonaraa`, then run:
```bash
php artisan migrate --seed
php artisan test
php artisan route:list --path=api/v1
php artisan serve
```

## 4. API contract
Base path: `/api/v1`. Successful responses use `{success:true,data:...}` and list responses add `meta`. Errors use `{success:false,error:{code,message,details}}`.

### Auth
- `POST /auth/register`
- `POST /auth/login`
- `POST /auth/admin/login`
- `POST /auth/refresh`
- `POST /auth/logout` (Bearer access token)
- `GET /auth/me` (Bearer access token)

Login/register returns `accessToken`, `refreshToken`, and user `{id,name,email,role}`. Refresh tokens are random opaque values stored only as SHA-256 hashes, rotated on every refresh, and revoked on logout. Access tokens are Sanctum personal access tokens. Store refresh tokens in a secure, HttpOnly, SameSite cookie when browser architecture permits; if returned in JSON, protect them as credentials and never put them in localStorage.

### Public catalog
- `GET /products` — query: `categorySlug`, `tag`, `search`, `minPrice`, `maxPrice`, `sortBy`, `page`, `limit`, `campaignSlug` (campaign filtering is reserved for the CMS phase)
- `GET /products/{slug}`
- `GET /products/{publicId}/related?limit=4`
- `GET /categories`
- `GET /categories/{slug}`

### Admin catalog (admin role required)
- `GET /admin/products`
- `GET /admin/products/{publicId}`
- `POST /admin/products`
- `PATCH /admin/products/{publicId}`
- `DELETE /admin/products/{publicId}`
- `GET /admin/categories`
- `POST /admin/categories`
- `PATCH /admin/categories/{publicId}`
- `DELETE /admin/categories/{publicId}`

## 5. Product payload
The admin product endpoint accepts the Sonaraa shape: `name`, `slug`, `sku`, `brand`, `categoryIds`, `tags`, `images`, `hoverImage`, `shortDescription`, `description`, `highlights`, `mrp`, `sellingPrice`, `salePrice`, `variants`, `inventory`, `specifications`, `shipping`, `seo`, `status`.

For the initial phase, `categoryIds` accepts one or more category public IDs. Product `brand` accepts a brand name and creates/links the brand. Variant `images` accepts URL strings. The inventory block applies initial stock to the default warehouse. Image URL persistence is supported; authenticated media upload and CDN signing are a later phase.

## 6. Identifier strategy
Internal tables use numeric `id` primary keys for efficient joins. Public resources expose `public_id` values such as `prod-<uuid>`, `cat-<uuid>`, `var-<uuid>`, `usr-<uuid>`. Never use numeric IDs in public API URLs.

## 7. Security / production checklist
- Set `APP_DEBUG=false`, use HTTPS, rotate `APP_KEY` appropriately, and keep secrets outside source control.
- Configure CORS for exact storefront/admin origins.
- Apply rate limiting to login, registration, refresh, review and newsletter endpoints.
- Use HTTPS-only secure cookies if refresh tokens are cookie-based.
- Add email verification, password reset, MFA for admin, audit logs and granular staff permissions before production.
- Do not trust frontend prices, stock, discount, tax, order state or payment state.
- Add idempotency and transaction/locking to checkout and inventory reservation in the order module.
- Product delete is soft-delete; do not hard-delete products referenced by historical orders.
- Run migrations and tests against a disposable development database first.

## 8. Phase boundary
This package implements the first requested milestone: foundation, migrations, models, relationships, seeders, auth, and Product CRM/catalog APIs. Orders, Razorpay capture/webhooks/refunds, GST invoices, shipping carrier adapters, supplier purchasing, WhatsApp, campaigns, homepage CMS, reviews, wishlist, and analytics remain subsequent modules. The supplied API specification is preserved as the target contract; endpoints not implemented in this milestone are not claimed as complete.
