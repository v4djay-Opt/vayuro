# Acceptance tests and deployment

These tests are for the implemented store. Values such as return periods should come from the staging configuration.

| ID | Exercise | Required result |
| --- | --- | --- |
| Q01 | Select a marble colour, add two units, change quantity and refresh | Cart retains the selected SKU, matching image and correct amount. |
| Q02 | Two customers submit the final available unit concurrently | One reservation wins. The other shopper receives an availability message. |
| Q03 | Change browser-side price or submit an unpublished SKU | Server recalculates price and rejects unavailable items. |
| Q04 | Visit A's link, enter B's active coupon, retry checkout | One order attributed to B; discount and earnings applied once. |
| Q05 | Test expired visit, paused creator, invalid code and cross-device coupon | Expired/paused referrals grant no new credit. Valid code identifies its owner across devices. Invalid entered code requires correction/removal. |
| Q06 | Invite a creator, activate, reuse the link, then pause | Single activation, no reuse, login/session access revoked on pause. |
| Q07 | Sign in as A and request B's dashboard records or export | Access denied or no rows; customer contact and payment details never appear. |
| Q08 | Complete Razorpay Test Mode payment; close browser before callback | Verified capture via webhook or reconciliation confirms exactly once. |
| Q09 | Deliver duplicate/out-of-order payment events, invalid signatures and mismatched amounts | Invalid data cannot fulfil orders. Replays do not alter stock twice. |
| Q10 | Payment arrives after reservation expiry with no stock | Order enters paid-stock exception, visible to admin; customer receives processing status. |
| Q11 | Deliver order, run release job twice; repeat with an open return | Eligible lines become payable once. Held quantities stay blocked. |
| Q12 | Use the two-item ₹1,248 example from 04 and return the frother | Remaining entitlement ₹89.91. Full refund reconciles remaining eligible balance to zero. |
| Q13 | Allocate two payouts simultaneously; retry after uncertain transfer | No double allocation or transfer instruction. Batch remains reserved for reconciliation. |
| Q14 | Return an item after payout | Original paid statement intact. Reversal appears in next balance. |
| Q15 | If COD enabled, test delivery with and without collection and a return-to-origin | Eligibility requires collected and delivered; returned shipment earns zero. |
| Q16 | Open shop, detail, checkout and dashboards on mobile and by keyboard | Variant labels, errors and primary actions remain accessible. No horizontal overflow in checkout. |
| Q17 | Restore a backup into staging and reconcile a selected order | Items, payment, attribution, stock movements and commission agree with stored history. |

## Release sequence

1. Prepare a staging domain, HTTPS, private config, PHP runtime, MySQL database and least-privilege application credentials. Confirm host support for PHP CLI jobs, outbound HTTPS and public webhook delivery.
2. Apply versioned migrations, create the first admin by a private setup command and seed seller-approved SKUs. Keep staging products and accounts separate from live records.
3. Configure Razorpay test keys, separate webhook secret and capture settings. Register the HTTPS webhook route; exercise capture, retries and refunds. Record test evidence and reconcile test transactions.
4. Configure invite delivery or admin-copy flow, order-status delivery, shipping, tax treatment, COD policy, return window and release jobs. Run Q01–Q17 as applicable. Verify timed jobs actually trigger.
5. Before live cutover, back up schema/data, check restore, install production secrets and verify the dashboard's live webhook configuration. Use owner-authorized live payment verification and reconcile the first live order.
6. Monitor payment exceptions, webhook failures, reservation expiry, creator balance discrepancies and payout references. Owner handles fulfilment, returns and transfers. Engineering handles delivery failures and reconciliation defects.

## Rollback

Pause new checkout while keeping webhook receipt available. Preserve captured payments, reconciliation queue, existing orders and payout history. Roll back application code to a schema-compatible version. Reconcile events received during the incident before reopening checkout. Restore financial data only through a reconciled recovery procedure.
