# SamMart

A production-style ecommerce web app built with **Laravel 13 API + React + TypeScript + Tailwind CSS**.
SamMart = Samrat + Mart — a personal project by [Md. Abdul Aziz Samrat](https://github.com/xSAMRATx).

## Features

**Customer**
- Home with categories, featured and new products
- Shop with advanced search/filter (category, price range, rating, in-stock), sorting and pagination
- Product details with variants, stock, reviews and related products
- Cart with coupon codes and server-calculated totals
- Wishlist page, address book (saved-address picker at checkout), checkout (Cash on Delivery + Stripe card), order tracking timeline, cancel order, invoice PDF download
- Reviews from delivered buyers only
- Forgot/reset password by email link (generic response, reset revokes old API tokens)

**Admin**
- Dashboard + Analytics: 7-day paid sales chart, top products, orders by status, revenue by method
- Product (with variant) / category / coupon CRUD, order status + payment management, customer list
- Refund button on paid orders: card payments are refunded at Stripe first (a failed gateway refund never marks the order refunded), COD/manual payments are recorded + emailed
- Shop settings as center of truth (currency code/symbol, delivery charge, free-delivery threshold — storefront, invoice and email all follow it)

**Engineering**
- Raw Laravel project (no starter kit), Sanctum token API — same API can serve a mobile app
- Enums as single source of truth, service layer for cart/order, stock locking on checkout
- Order item name/price snapshots, coupon usage tracking, stock + coupon restore on cancel, order/payment lifecycle guards (no backwards status, paid order cannot cancel before refund)
- Reusable React UI components (`Button`, `Input`, `Modal`, `Pagination`, `ProductCard`...)
- Dark/light mode, fully responsive Tailwind UI
- Queued email notifications for order placed, status, paid and refund events
- Feature tests covering catalog, auth, cart, coupon, checkout, cancel, invoice/email and admin flows
- GitHub Actions CI (tests, typecheck, build) + CD deploy-hook prep for Render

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
npm run typecheck
npm run build
```

## Roadmap

- [x] Phase 1: Scaffold, catalog, auth, cart, coupon, COD checkout, orders, admin
- [x] Phase 2: Stripe test payment with verified webhook (success redirect never marks paid), analytics, advanced filters
- [x] Phase 2b: Invoice PDF, queued email notifications
- [x] Phase 3: Address book, admin analytics/charts, advanced filters
- [ ] Phase 4: Live demo deployment (Render + Neon guide in `docs/DEPLOYMENT.md`)

## CI/CD & Deployment

CI/CD workflows are prepared in `docs/github-actions/`; copy them to `.github/workflows/` once to activate (token workflow-scope limit). CI then runs tests, TypeScript check and build on push/PR; CD triggers Render after green CI when `RENDER_DEPLOY_HOOK_URL` secret is set. Full free-demo guide: [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md).

## License

MIT
