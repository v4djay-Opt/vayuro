# PHP and MySQL technical design

## Application structure

Proposed modular PHP application with a public document root, private configuration, Composer-managed dependencies and MySQL InnoDB transactions. Framework and hosting remain implementation choices. Separate storefront, admin, creator, payment and scheduled-job entry points. Keep price calculation, stock changes, payment confirmation and commission calculation in shared services used by every entry point. Use a currently supported PHP release compatible with the chosen dependencies and hosting.

## Data dictionary

| Table(s) | Essential columns and constraints |
| --- | --- |
| users, creators | Unique normalized email, role, password hash, login state and session version. Creator has unique user ID and normalized coupon code, discount/rate basis points and active flag. Archive referenced creators. |
| invites | Creator ID, unique token digest, expiry, consumed/revoked timestamps. |
| products, variants, media | Product slug unique, family, description, active flag. SKU unique, parent ID, options, price/MRP paise, stock quantity and image. Unique option combination within a product. |
| creator_product_rates | Creator ID, product ID, rate basis points; unique pair. Null means use creator default. |
| links, clicks | Opaque link key unique, creator, product/optional variant, campaign label and timestamp. Index clicks by creator/link and time. Cookie contains opaque identifier, not personal details. |
| orders | Unique public reference and checkout key, buyer contact/address snapshot, payment method, INR totals, attribution snapshot and timestamps. Store guest tracking-token digest separately from the public order number. |
| order_lines | Order, SKU, title/options snapshot, quantity, unit price, allocated discount, base, rate and commission snapshots. Foreign keys to archived catalogue records. |
| reservations, stock_movements | Order line, variant, units, expiry, state. Unique movement source key. Track on-hand changes and reserved quantities separately. |
| payment_attempts, provider_events | Local order ID, provider order/payment IDs indexed with unique external identities where applicable, amount, currency, status; unique provider event ID, processing attempts and last error. Model multiple attempts without overwriting a successful one. |
| shipments, return_lines, refunds | Tracking ref, timestamps and quantities, approval/receipt state, linked payment and refund identities. Record allocation by affected order line. |
| commission_entries | Creator, order line, signed paise, phase, event type, unique source key, eligibility timestamp, reversal link. Append adjustments and keep a state history. |
| payouts, payout_entries | Creator, batch ID, state, paid reference, amount and timestamps. Unique assignment of a commission entry to an active or completed batch. |
| settings_versions, audit_log | Effective values, operator, resource, before/after or event, reason and timestamp. Keep order-time policy and rate snapshots immutable. |

Use foreign keys, nonnegative quantity checks, INR integer paise and UTC timestamps. Convert to Asia/Kolkata for display and date filtering. Index payment exceptions by status/age, orders by creator/created time and payout candidates by creator/eligibility. Use short transactions with bounded deadlock retries and unique business keys.

## Route contract

| Endpoint / action | Caller | Server responsibility |
| --- | --- | --- |
| GET /shop, /p/{slug} | Public | Return active products and valid variant options |
| GET /r/{token} | Public | Record valid referral and redirect to an internal product |
| POST /cart/items, /checkout/quote | Shopper session | Validate variants and compute current totals |
| POST /checkout/orders | Shopper session | Validate quote, reserve stock and return checkout parameters or confirmed COD reference |
| POST /payments/razorpay/verify | Checkout session | Bind submitted payment to the persisted attempt and verify it |
| POST /webhooks/razorpay | Provider | Verify raw-body signature and durably accept event |
| GET /track/{secret} | Verified guest | Return scoped order status only |
| POST /admin/creators, /admin/creators/{id}/invite | Admin | Create account and issue or rotate invite |
| POST /invite/accept, /login, /logout | Invite holder or session | Single-use activation, role-appropriate redirect and session lifecycle |
| GET /creator/overview, /creator/orders, /creator/payouts | Creator | Apply authenticated creator scope on every query |
| POST /creator/links | Creator | Generate a link for a valid published product |
| POST /admin/orders/{id}/events, /admin/returns | Admin | Validate state and quantities; write history and ledger effects |
| POST /admin/payouts, /admin/payouts/{id}/record | Admin | Reserve payable entries and record external transfer reference |

## Jobs and access controls

Schedule reservation expiry, payment reconciliation, webhook retries and earnings release. Use a per-job lock, bounded batches, stable event keys and a last-run heartbeat. Jobs and HTTP handlers may race; state transitions must remain idempotent. Admin can inspect failures and rerun individual records.

Use prepared SQL, password_hash/password_verify, secure HTTP-only session cookies, session rotation on login, CSRF protection for session mutations and output escaping. Rate-limit login, invite, tracking and checkout endpoints. Verify and restrict image uploads by detected type and size. Keep uploads non-executable. Store secrets outside the public root, redact sensitive logs and protect exports. Review access to customer data, retention and programme terms with the seller before launch.
