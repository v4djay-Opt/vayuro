# Storefront and catalogue

## Starting catalogue

Reference prices were observed on the seller page on 14 December 2026. Use them for design examples. The owner sets the website selling price for each SKU. [VAYURO seller catalogue](https://www.amazon.in/s?me=A28YQ55WB5MC0M)

| Family | Observed price | Product presentation |
| --- | ---: | --- |
| 1.2 L insulated tumbler with handle and straw | ₹999 | Two proposed cards, Classic and Marble. Classic options seen were black, gradient, green, orange and pink. Marble options were purple, black, blue and silver-grey with gold detailing. Use actual colour photography. |
| CL-671 rechargeable lamp with Bluetooth speaker | ₹499 | Show touch control and colour modes in a bedside clip. Confirm the model and in-box accessories across repeated listings. |
| 500 ml spray-and-pour glass oil dispenser | ₹239 | Show both actions. Offer only confirmed combinations of finish and lid colour. Green ribbed, green plain and yellow plain were observed. |
| USB rechargeable handheld milk frother | ₹249 | Show the three-speed feature and a short coffee demo. Verify the whisk and box contents per SKU. |
| Mesh dishwashing cloth, pack of 10 | ₹199 | Show pack quantity on the card and detail page, with close-up and scale photos. |

## Screen specifications

| Screen | Primary action | Required information and edge states |
| --- | --- | --- |
| Home | Shop tumblers or browse all | Proposed hero shows Classic and Marble together. Follow with oil dispenser demo and kitchen essentials. Use real products and captions for video. |
| Shop / collection | Compare products | Show cover, clear name, price or price range, and available colours. Maintain mobile filter state on back navigation. Hide empty collections. |
| Product detail | Select variant and add to cart | Variant gallery, capacity or pack size, specs, box contents, price, delivery terms, return summary. Disable unavailable combinations and identify the unavailable option in text. |
| Cart | Review and continue | Show actual variant photo, quantity and subtotal. Allow remove/update. Explain price or stock changes before checkout. |
| Checkout | Confirm final total and pay | Guest name, phone, email, address, pincode, serviceability, shipping, discount, order total and payment method. Show invalid code feedback before charging. |
| Confirmation / tracking | View order | Customer gets an unguessable order-status link or verified lookup. Show pending verification, confirmed, shipped, delivered, cancellation and return states as appropriate. |
| Support / policies | Resolve a question | Seller contact, shipping coverage, cancellation, returns/refunds and privacy details. Owner supplies actual terms and business identity. |

## Catalogue intake

Collect seller SKU, optional Amazon ASIN, parent family, option names and values, direct selling price, MRP if applicable, tax classification from seller, stock allocation, dimensions, pack weight, original images, alt text, and return eligibility. Confirm which listings map to the same physical SKU before merging them. One colour/finish combination has one sellable SKU and its own stock.

## Layout and accessibility

Use a light product-led storefront, large variant images and a single primary buying action. Put capacity and pack size beside the product name. On mobile, keep the selected variant and price visible beside Add to cart. Support keyboard navigation, labelled inputs, visible focus, meaningful errors and text labels on colour swatches. Keep admin navigation out of the shopping flow.

## Search and analytics

Use a canonical product URL, store-specific descriptions, share images and accurate variant availability. Record product view, add-to-cart, checkout start and purchase with a stable order reference. Emit purchase once upon confirmation. Keep names, phone numbers and street addresses out of analytics events.
