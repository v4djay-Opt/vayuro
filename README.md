# VAYURO storefront, owner admin and influencer portal

PHP 8.2 + MySQL/MariaDB application with Razorpay Standard Checkout support. The build is intentionally framework-free and uses PDO prepared statements, InnoDB transactions, immutable order/rate snapshots and server-side checkout totals.

## Local setup on XAMPP/PHP

```bash
cp .env.example .env
# Edit DB_* and APP_URL if needed. Keep RAZORPAY_MODE=fixture for local fixture testing.

"C:/xampp/mysql/bin/mysql.exe" -uroot -e "CREATE DATABASE IF NOT EXISTS vayuro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
php scripts/migrate.php
php scripts/seed.php
php scripts/create_admin.php owner@example.com 'choose-a-long-password'
php -S localhost:8080 -t public public/index.php
```

Equivalent Composer commands after `composer install` (there are no package dependencies):

```bash
composer migrate
composer seed
php scripts/create_admin.php owner@example.com 'choose-a-long-password'
composer serve
```

The document root must be `public/`. Configuration and secrets stay outside the public root and `.env` is ignored by source control.

## Local URLs

- Storefront: `http://localhost:8080/`
- Shop: `http://localhost:8080/shop`
- Guest tracking: `http://localhost:8080/track`
- Owner admin: `http://localhost:8080/admin` (sign in at `/login/admin`)
- Influencer portal: `http://localhost:8080/creator` (sign in at `/login/creator`)
- Razorpay webhook endpoint: `http://localhost:8080/webhooks/razorpay`

## First admin and first influencer

1. Create the private owner login:

   ```bash
   php scripts/create_admin.php owner@example.com 'choose-a-long-password'
   ```

2. Sign in at `/login/admin`.
3. Open `/admin/creators`, enter name, email, mobile, unique coupon code, customer discount basis points and creator commission basis points.
4. Submit the form. The app creates an inactive creator login and a single-use 48-hour invite. The invite URL is shown once to the owner; copy it and send it through an owner-approved channel.
5. The creator opens the invite, sets a password, then signs in at `/login/creator`.
6. Reissue from the creator detail screen if needed. Reissue revokes older unused links. Pause/reactivate is owner-controlled; pausing revokes sessions and disables new link/coupon eligibility without rewriting historical orders.

## Payments

- `RAZORPAY_MODE=fixture` is only valid when `APP_ENV=local`. It exercises the browser signature, idempotent confirmation, stock and webhook paths without contacting Razorpay and can never create a real payment.
- For Razorpay Test Mode API calls, set `RAZORPAY_MODE=live_api`, `RAZORPAY_KEY_ID=rzp_test_...`, `RAZORPAY_KEY_SECRET=...`, and a separate `RAZORPAY_WEBHOOK_SECRET`.
- The PHP server creates the Razorpay order using the order's INR total in paise.
- Browser verification uses `provider_order_id|provider_payment_id` HMAC-SHA256 and confirms only a captured payment with matching identity, amount and currency.
- Webhooks verify the raw request body with the separate webhook secret, are durably stored and deduplicated by provider event ID.
- Browser verify, webhook processing and reconciliation all call `PaymentService::confirmCaptured()`, so stock and commission are not duplicated.

## Scheduled jobs

Run all jobs:

```bash
php scripts/jobs.php all
```

Individual jobs:

```bash
php scripts/jobs.php reservations
php scripts/jobs.php orders
php scripts/jobs.php webhooks
php scripts/jobs.php reconcile
php scripts/jobs.php earnings
```

Recommended schedule: every minute for reservations/orders/webhooks, every 5 minutes for payment reconciliation, and hourly/daily for earnings release according to the owner's return-window policy. `orders` expires abandoned prepaid checkout after the configurable `prepaid_expiry_minutes` window; late captures still enter the reconciliation flow rather than being silently lost. On Windows, use Task Scheduler; on Linux shared hosting, use cron.

## Tests

Service and business-rule suite:

```bash
php tests/run_tests.php
```

Browser-entry-point acceptance suite (uses a disposable `vayuro_acceptance` database):

```bash
APP_ENV=local APP_URL=http://127.0.0.1:8081 DB_DATABASE=vayuro_acceptance \
RAZORPAY_MODE=fixture RAZORPAY_KEY_ID=rzp_test_fixture \
RAZORPAY_KEY_SECRET=fixture-api-secret RAZORPAY_WEBHOOK_SECRET=fixture-webhook-secret \
SESSION_SECURE=false php -S 127.0.0.1:8081 -t public public/index.php

TEST_BASE_URL=http://127.0.0.1:8081 php tests/acceptance.php
```

The service suite creates a disposable MySQL database, applies every migration, seeds the demo catalogue and exercises invite activation/reuse, coupon-over-link attribution, fixture capture, invalid signatures, repeated/out-of-order webhooks, amount mismatch, final-unit racing, late paid capture after reservation release, paid-stock exception and resolution, expired prepaid orders, the documented ₹1,248/10% example, partial/open returns, idempotent earnings release, payout reservation/double-allocation/retry after confirmed failure, return after payout, COD collection and RTO, cancellation restocking, rate limiting, immutable price snapshots, unpublished SKU rejection and paused creator coupon handling.

Current local results: **29/29 service checks passed** and **44/44 browser-entry-point checks passed**.


Backup/restore reconciliation check against the disposable acceptance database:

```bash
DB_DATABASE=vayuro_acceptance php tests/backup_restore_check.php
```

## Deployment

1. Provision HTTPS, PHP 8.2+, Composer, MySQL, least-privilege DB credentials and a `public/` document root.
2. Copy `.env.example` to server-private `.env`; set production URL, DB credentials, `SESSION_SECURE=true`, Razorpay live/test keys as appropriate, `RAZORPAY_WEBHOOK_SECRET`, owner-approved commercial settings and `RAZORPAY_MODE=live_api`.
3. Run `php scripts/migrate.php`, then create the first admin with `php scripts/create_admin.php`.
4. Seed only seller-approved products in staging/production. The bundled `scripts/seed.php` is demo catalogue data and staging artwork.
5. Configure scheduled jobs and the Razorpay webhook URL. Verify capture, retry, refund and reconciliation in Razorpay Test Mode before live authorization.
6. Keep the checkout disabled or order review operational during rollback while preserving webhooks, captured payments, orders and payout history.

## Staging assumptions and owner decisions still needed

- D1: current build assumes dedicated website-managed stock. Amazon inventory is not connected and no shared availability is promised.
- D2: owner-approved SKU sheet, direct prices, margins, tax details, photography, box contents and exact variant mapping.
- D3: delivery geography, pincode rules, shipping charges, free-shipping threshold and courier workflow.
- D4: COD enablement, collection confirmation and RTO process.
- D5: final coupon discounts, commission rates, tax treatment and product exclusions.
- D6: final attribution window, self-order policy and coupon-sharing rules.
- D7: actual return period, evidence and disputed-return process.
- D8: payout cadence, threshold, transfer method and negative-balance terms.
- D9: invite and order update transport; SMTP/messaging is intentionally disabled.
- D10: production domain, seller identity, approved policy text, live Razorpay account and hosting credentials.

## External checks not completed locally

- Real Razorpay API order creation, Standard Checkout payment, webhook delivery and refunds (requires test keys and public HTTPS webhook URL).
- SMTP or messaging delivery.
- Courier integration; admin-entered courier/tracking is the supported launch workflow.
- Production backup/restore on the final host.
