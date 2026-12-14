# Admin and influencer dashboards

## Owner workflow

The admin landing page shows orders awaiting shipment, payments needing reconciliation, low-stock variants, open returns and payable earnings. Filters use a date range and clearly identify whether a date refers to order, delivery or payout.

| Admin area | Actions and information |
| --- | --- |
| Catalogue | Create or archive products, attach variant photos, edit pricing and stock, set a commission override. Preserve historical order snapshots. |
| Orders | Search order reference, view address and items, see payment and attribution, record shipment/tracking, delivery, cancellation or a line-level return. Record operator, time and reason. |
| Influencers | Add name, email and mobile. Set a unique code, discount and commission. Create, reissue or revoke an invitation. Pause or reactivate the account. |
| Performance | Filter by creator, product, campaign and date. Show clicks, attributed orders, delivered value, returns and commission. Label code-only sales separately. |
| Payouts | Preview eligible balance, select creator and eligible lines, record transfer reference/date and view paid statements. Restrict payout exports to admin. |

## Private creator onboarding

1. Owner enters contact details and terms. Enforce one login per email and one active owner per normalized code.
2. Create a random single-use invitation. Store a token hash, expiry and issuing admin. Proposed expiry is 48 hours. Show a copyable invite to the owner. Email delivery is an optional transport decision.
3. Creator opens the link, sees the store identity, sets a password and signs in. Consume the token atomically. A new invite invalidates earlier unused links.
4. On pause, disable login and new tracking/code usage. Keep attributed historical orders eligible under the terms captured at purchase. Owner can still reconcile and pay them. Revoke active sessions on pause or password reset.

## Creator navigation

| View | Visible fields and actions |
| --- | --- |
| Overview | Date filter, clicks, attributed orders, delivered value, pending, payable and paid earnings. Add explanation for each date and amount. |
| Links and code | Search active products, select variant if relevant, enter campaign label such as Tumbler Reel, generate and copy a link. Display code, discount, commission and any product exceptions. |
| Orders and earnings | Anonymous order reference, date, campaign or code-only source, item, quantity, delivery/return state and commission. |
| Payout history | Statement period, net paid, paid date, reference and adjustments. Empty state explains when the first commission can become payable. |
| Account | Change password and review programme terms and support contact. Sensitive changes require reauthentication. |

## Permission boundary

Customers can access their own orders via scoped verification. Influencers may read only their own aggregate and redacted order data and create only their own links. They cannot set rates or request order status changes. Admin can manage seller records and financial adjustments. Enforce these checks on each server request and export. Creator identity comes from the authenticated session. Never expose a customer's name, email, phone, address or payment identifiers through creator views.
