# Affiliate attribution, commission and payout

## Attribution at checkout

1. A tracking URL resolves a stored link ID to an active creator and a published VAYURO product. Record the click and campaign. Use an opaque first-party referral cookie with server-validated expiry. Proposed validity is 30 days.
2. The most recent eligible referral wins among tracked links. A valid active influencer coupon entered at checkout overrides link attribution. Permit one influencer code per order. Show the discount amount before purchase.
3. Revalidate eligibility when creating the order. An invalid entered code produces an error the buyer can correct or remove. With no eligible code or visit, place a direct order. Cross-device attribution is supported via the code.
4. Store creator ID, code/link attribution reason, campaign if known and rule version once on the order. If visit A and code B differ, credit B as code-only. Do not assign A's campaign to B. A link-only order can earn commission without granting a code discount.
5. A retry for the same order reuses the attribution snapshot. When a product goes offline, links can lead to its unavailable page or collection with a clear message.

## Proposed earning model

The owner sets a creator default rate and optionally a per-product override. An explicit zero is a valid override. Snapshot the actual rate and base per line. Coupon discount and commission are independent. Compute amounts in paise, use integer rate basis points, and round half up to the nearest paise. Allocate order discounts proportionally over eligible lines, distribute residual paise deterministically using largest remainder then line ID. Ensure line totals sum to the checkout total.

For the discussion example, commission applies to discounted merchandise, excluding shipping. The owner must decide treatment of included taxes and product eligibility before enabling payouts. A return uses the original allocation and rate. Calculate cumulative entitlement for retained quantity and post the difference so repeated partial returns reconcile exactly.

| Example using an illustrative 10% customer discount and 10% creator rate | Amount |
| --- | ---: |
| One ₹999 tumbler plus one ₹249 frother | ₹1,248.00 |
| Discount on eligible merchandise | ₹124.80 |
| Merchandise after discount | ₹1,123.20 |
| Pending commission on tumbler / frother | ₹89.91 / ₹22.41 |
| Remaining entitlement after full frother return | ₹89.91 |

## Earnings lifecycle

| Event | Ledger effect |
| --- | --- |
| Website order placed | Show forecast as pending by order line. Unpaid orders never enter the payable balance. |
| Failed/expired prepaid order, cancellation or COD return-to-origin | Void applicable pending earnings with reason. |
| Delivered | Start the seller-defined return clock using actual delivery time. COD additionally requires collection confirmation. |
| Return window ends | Promote eligible lines once. Hold quantities with unresolved returns or disputes. |
| Return after approval | Reverse affected earnings. After payout, post a negative adjustment to the creator's next statement. Preserve prior payout history. |
| Admin pays | Lock selected payable entries, reserve them in one batch, pay externally, then mark paid with a unique reference. If transfer outcome is unknown, reconcile the reserved batch before retrying. |

Never allocate the same entry to two batches. Release a reservation only after a confirmed failed transfer. Carry a net negative creator balance forward. Handle recovery on programme closure under the seller's agreed terms. Each adjustment records source event, order line, operator or job, timestamp and reason.

## Reporting definitions

Clicks count tracked visits; repeat visits may count again. Attributed orders count distinct placed orders with attribution; show cancelled and unpaid counts separately. Delivered sales use delivered merchandise net of discounts and accepted returns. Code-only sales can have zero tracked clicks. Report link conversion using linked orders divided by tracked clicks for that campaign, and display a dash when clicks are zero.
