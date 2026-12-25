# SamMart

A production-style ecommerce web app built with **Laravel 13 API + React + TypeScript + Tailwind CSS**.
SamMart = Samrat + Mart — a personal project by [MD. Abdul Aziz Samrat](https://github.com/xSAMRATx).

## Features

**Customer**
- Home with categories, featured and new products
- Shop with advanced search/filter (category, price range, rating, in-stock), sorting and pagination
- Product details with variants, stock, reviews and related products
- Cart with coupon codes and server-calculated totals
- Wishlist page, address book, checkout (Cash on Delivery + Stripe card), order tracking timeline, cancel order
- Reviews from delivered buyers only

**Admin**
- Dashboard + Analytics: 7-day paid sales chart, top products, orders by status, revenue by method
- Product/category/coupon CRUD, order status + payment management, customer list
- Shop settings as center of truth (currency, delivery charge, free-delivery threshold)

**Engineering**
- Raw Laravel project (no starter kit), Sanctum token API — same API can serve a mobile app
- Enums as single source of truth, service layer for cart/order, stock locking on checkout
- Order item name/price snapshots, coupon usage tracking, stock restore on cancel
- Reusable React UI components (`Button`, `Input`, `Modal`, `Pagination`, `ProductCard`...)
- Dark/light mode, fully responsive Tailwind UI
- Feature tests covering catalog, auth, cart, coupon, checkout, cancel and admin flows

## Tech Stack

| Layer | Tech |
|---|---|
| Backend | Laravel 13, PHP 8.3+, Sanctum |
| Frontend | React 19, TypeScript, Vite, React Router, TanStack Query |
| Styling | Tailwind CSS 4 |
| Database | SQLite (local/demo), MySQL-ready |
| Tests | PHPUnit feature tests |

## Getting Started

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
npm install
npm run build
php artisan serve
```

Open http://localhost:8000

**Demo accounts** (seeded, local only):

| Role | Email | Password |
|---|---|---|
| Admin | admin@sammart.test | password |
| Customer | customer@sammart.test | password |

Stripe test keys go in `.env` (`STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`); webhook endpoint `POST /api/stripe/webhook`.

Coupon codes: `WELCOME10` (10% off over Tk 1000), `SAMMART200` (Tk 200 off over Tk 2500).

## Tests

```bash
php artisan test
npx tsc --noEmit
npm run build
```

## Roadmap

- [x] Phase 1: Scaffold, catalog, auth, cart, coupon, COD checkout, orders, admin
- [x] Phase 2: Stripe test payment with verified webhook (success redirect never marks paid), analytics, advanced filters
- [ ] Phase 2b: Invoice PDF, email notifications
- [ ] Phase 3: Address book, email notifications, admin charts
- [ ] Phase 4: Live demo deployment

## License

MIT
