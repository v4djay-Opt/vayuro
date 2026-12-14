# Orders, inventory and Razorpay

## Keep three state histories

| History | Example progression |
| --- | --- |
| Payment | Awaiting payment → authorized → captured → partially refunded / refunded. A failed attempt may be followed by a successful attempt. |
| Fulfilment | Awaiting confirmation → confirmed → shipped → delivered. Cancellation, return requested, received, rejected and return-to-origin are separate events with quantities. |
| Affiliate | Pending → payable → reserved for payout → paid, with separate reversal entries. |

A customer closing the browser is not a failed payment. A refund does not by itself establish that a physical product has been received or can be resold.

## Checkout and stock

- Derive price, discount, shipping, currency, quantity and payable total on the server. Freeze an order snapshot. Use a checkout idempotency key so double submits return the existing order.
- In one MySQL transaction lock the required variant rows in a consistent order, validate stock and create reservations. Compute available stock as on-hand minus active reservations. Set a proposed 15-minute reservation timeout, configurable by the owner.
- On confirmation, consume each reservation and decrement on-hand once. Release abandoned reservations once. On approved physical restock, use a new inventory movement. Record damaged returns separately.
- Owner decision D1 determines what on-hand means. Dedicated website allocation allows manual adjustments. A common pool needs an agreed inventory authority, Amazon permissions, sync schedule, reconciliation and an oversell resolution process. A manual website counter alone cannot guarantee cross-channel availability.
- If payment arrives after stock release, atomically attempt reallocation. If it fails, hold the captured order for owner resolution or refund. Do not dispatch or silently mark it unpaid.

## Prepaid order flow

1. Persist the local order before calling the Razorpay Orders API from the PHP server. Send INR amount in paise and a stable local receipt reference. Persist the provider order ID against the local order. Reconcile an ambiguous create-order timeout before creating a replacement payable attempt.
2. Open Standard Checkout using the public key and provider order ID. Keep API and webhook secrets server-side. A browser success response carries a payment ID and signature for verification.
3. Compute HMAC-SHA256 over the stored provider order ID, a pipe and the returned payment ID, using the API key secret. Compare in constant time. Verify provider order association, amount, currency and captured status server-side before confirming the purchase. Show processing while capture is pending.
4. Verify webhook signatures against the unmodified raw request body with the webhook secret. Persist validated events durably, deduplicate using the Razorpay event ID and retry processing. Accept duplicate and out-of-order events without downgrading a captured payment or duplicating stock movements.
5. Callback, webhook and reconciliation job call the same transactional confirmation operation. Enforce uniqueness of payment ID and order fulfilment. If a second payment succeeds for one local order, flag it for refund review.
6. Reconcile unresolved attempts via provider lookup. Show the customer an order-status page and a safe retry path after final failure. Owner sees actionable exceptions with local and provider references.

## Delivery, COD and refunds

Owner records courier/tracking, shipped quantities and delivery date. For a launch with whole-order shipment only, apply the delivery event to all shipped lines; retain line-level return quantities. If COD is enabled, create a confirmed COD order after stock checks and record collection independently. On COD return-to-origin, void earnings and restock only on receipt/inspection.

For prepaid refunds, issue a refund against the captured payment, initially through the Razorpay Dashboard if manual processing is selected. Link its provider ID to the local refund and affected lines. Reconcile processed or failed outcomes; a refund request alone is not settlement. Validate cumulative quantity and amount. Handle COD refunds via the seller's separate recorded process.

**Provider references**  
[Standard Checkout integration](https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/integration-steps/) · [Webhook validation, ordering and duplicate events](https://razorpay.com/docs/webhooks/validate-test/) · [Refunds](https://razorpay.com/docs/payments/refunds/)
