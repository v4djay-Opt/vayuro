# Owner discussion sheet

Record the selected option and date before enabling the corresponding production feature. Proposed values below keep estimation concrete and remain editable.

| ID | Decision | Proposed starting point | What changes with the answer |
| --- | --- | --- | --- |
| D1 | Separate website stock or one common Amazon pool? | Reserve a quantity per website SKU if seller can physically allocate it. | Shared inventory requires channel mapping, source of truth, reconciliation and separate integration estimate. |
| D2 | Which SKUs, photos, direct prices and margins can we use? | Import owner-approved SKU sheet; map repeated titles to real variants. | Defines product cards, variants and viable affiliate offers. |
| D3 | Delivery geography, charges, free-shipping threshold and courier? | Seller supplies a pincode/zone rule and charges; manual tracking initially. | Changes checkout totals, fulfilment workload and delivery promises. |
| D4 | Offer COD? How are collections and RTO recorded? | Start with prepaid until seller confirms COD serviceability and collection process. | Adds COD eligibility, reconciliation and RTO handling. |
| D5 | Discount, commission, tax treatment and product exclusions? | Separate code discount and creator rate; allow product overrides. | Controls payable amounts. Seller must confirm tax-inclusive/exclusive base, invoicing and any payout deductions with its adviser. |
| D6 | Attribution window, own purchases and coupon sharing? | 30-day last eligible link; valid code takes priority. Owner sets self-order policy and review process. | Defines programme terms, attribution eligibility and flagged transactions. |
| D7 | Return period by product and delivery evidence? | Use actual recorded delivery time and hold disputed quantities. | Determines payout eligibility date and customer-facing policies. |
| D8 | Payout timing, threshold, transfer method and disputes? | Monthly manual bank/UPI transfers with reference; owner confirms minimum, deductions and carry-forward terms. | Determines payout statements and handling of negative balances. |
| D9 | How are invites and order updates delivered? | Owner-copy invite to start; secure order link on confirmation and via seller-approved transactional channel. | SMTP or messaging integration, sender identity and recurring provider costs. |
| D10 | Domain, host, seller details and live merchant assets? | Seller provides domain, business/support details, approved policies, photography and Razorpay account via secure setup. | Sets production readiness and provider configuration. |

**Decisions already made**  
PHP + MySQL + Razorpay. Owner-managed influencer onboarding. Separate influencer dashboard. Link and coupon attribution. Delivery/return-based commission eligibility.

**First client-meeting question**  
“If Ocean Blue has five physical pieces today, how many can the website sell before an Amazon order arrives?” Use the answer to close D1 before pricing stock integration.
