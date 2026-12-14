# VAYURO | Product requirements document

**Discussion draft · 14 December 2026**  
**Owner:** VAYURO seller · **Delivery partner:** Optimax Studio  
**Agreed stack:** PHP application, MySQL database and Razorpay for online payments.

## Product objective

Give VAYURO a direct sales channel for its home and kitchen catalogue. A shopper can buy the right colour or finish from a creator's product link. The owner can follow that purchase through delivery and payout. The creator can check the result without asking the owner for a sales report.

## Agreements and proposals

| Topic | Status | Requirement |
| --- | --- | --- |
| Creator accounts | Agreed | Owner creates each influencer in the admin panel. Each influencer receives a private login and dedicated dashboard. Public creator signup is outside scope. |
| Attribution | Agreed | One credited creator per website order. An eligible influencer code takes precedence over an eligible tracked visit. |
| Commission | Agreed | Record pending earnings at order placement. Release eligible earnings after delivery and expiry of the return window. Adjust for cancellations and returns. |
| Payments | Agreed | Razorpay for prepaid website orders. Keep customer payments and creator payout records separate. |
| Catalogue | Observed | 20 Amazon listings reviewed across two pages, grouped into five product families. Seller validates SKU identities, stock, photography and direct prices. |
| Operations | Proposed | Guest checkout, product-level commission overrides, 30-day referral window, manual monthly payouts and admin-entered fulfilment updates. |
| Inventory | Open | Website allocation versus shared Amazon inventory. Automatic Amazon integration requires a separately estimated scope if chosen. |
| Commercial rules | Open | Actual discounts, rates, tax treatment of the commission base, shipping charges, COD, return period and payout terms. See 08. |

## Users and journeys

1. **Customer:** Follow a product link, pick a variant, review the final price and delivery terms, pay, receive an order reference and view status.
2. **Owner:** Add a creator, issue an invitation, set a code and commercial terms, review orders and record fulfilment, returns and creator payments.
3. **Influencer:** Accept a private invite, sign in, create product links for individual promotions, copy a coupon and see clicks, attributed orders and earnings.

## Launch requirements

| ID | What ships | Acceptance condition |
| --- | --- | --- |
| SHOP-01 | Mobile catalogue, product details and variant selection | Changing a colour selects its SKU, photo, availability and selling price. |
| SHOP-02 | Cart, address, delivery charges, code and guest checkout | The customer sees the same final INR amount the server submits for payment. |
| ORD-01 | Inventory, order status and tracking | Two concurrent customers cannot purchase the same final website unit. |
| PAY-01 | Razorpay payment and recovery | Verified capture confirms a prepaid order exactly once, even if the browser closes. |
| ADM-01 | Product/variant, inventory, order and creator administration | Owner can update stock and creator terms. Earlier orders retain their original values. |
| AFF-01 | Private invitations and creator dashboard | Creator A can view only A's campaign and earning records. |
| AFF-02 | Referral links and coupon attribution | B's valid code on a visit from A credits only B. |
| AFF-03 | Line-level earnings and payout history | Returning one item adjusts that item's earnings. A paid statement remains traceable. |
| OPS-01 | Reconciliation and exception reporting | Owner can identify captured payments awaiting resolution and payout entries awaiting transfer. |

## Release boundary

Launch covers the VAYURO website checkout, owner dashboard and creator portal. Amazon marketplace transactions, automatic bank payouts, a public creator marketplace and a mobile app are separate extensions. Delivery tracking can initially use a courier name and tracking reference entered by the owner. External courier integration depends on the chosen fulfilment process.

## Measures of success

Report prepaid checkout completion, orders with a credited creator, delivered merchandise value by creator, returns by campaign and payable commission per period. Group money by order line and quantities so partial returns are reflected. Let the owner choose targets after launch data exists.

## Acceptance scenario

Riya shares a link to the ₹999 marble tumbler. A shopper chooses Ocean Blue, applies Riya's code and pays. The owner sees the exact SKU and attribution. Riya sees an anonymous order reference and pending earnings. A delivery event starts the agreed return period. After expiry, the eligible amount becomes payable and later appears with a payout reference. A return before expiry reduces those earnings.

## Readiness to estimate

The owner supplies the SKU list, original assets and commercial terms. Optimax can estimate the base store and affiliate module now, with separate line items for any selected channel sync or courier integration. See [Owner decisions](08_OWNER_DECISIONS.md).
