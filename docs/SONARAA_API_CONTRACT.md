# Sonaraa API contract mapping — phase 1

| Supplied contract | Implementation | Notes |
|---|---|---|
| POST `/auth/register` | Yes | requires `password_confirmation` for Laravel validation; frontend should send it or adapt request |
| POST `/auth/login` | Yes | customer/admin credential check |
| POST `/auth/admin/login` | Yes | rejects non-admin accounts |
| POST `/auth/refresh` | Added | rotating hashed opaque refresh token |
| POST `/auth/logout` | Yes | revokes current Sanctum access token and all refresh tokens |
| GET `/auth/me` | Yes | returns public prefixed user ID |
| GET `/products` | Yes | filters category/tag/search/price/sort/pagination |
| GET `/products/{slug}` | Yes | only active products |
| GET `/products/{id}/related` | Yes | expects public product ID |
| GET `/categories` | Yes | root categories with subcategories |
| GET `/categories/{slug}` | Yes | category detail and product preview |
| Admin product CRUD | Yes | request payload follows supplied camelCase shape |
| Admin category CRUD | Yes | create/update/delete and subcategory parent support |

Not yet implemented in this phase: campaigns, homepage aggregate, hero slides, announcements, testimonials, reviews, newsletter, cart, wishlist, coupons, shipping estimate, order checkout, Razorpay payment confirmation/webhooks, invoice, supplier, WhatsApp, analytics, and media upload. Their schemas/routes will be added in subsequent milestones; they are not stubbed with fake success responses.
