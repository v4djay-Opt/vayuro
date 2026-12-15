<?php
declare(strict_types=1);

function store_about_page(): string
{
    $social=trim(setting('store_instagram',''));
    $intro=trim(setting('store_about',''));
    $collections=[
        'tumblers'=>['On the go','Choose a handle, lid and finish that suit the way you carry your drink.'],
        'kitchen-essentials'=>['In the kitchen','Find a dispenser for your cooking oil or a frother for your afternoon coffee.'],
        'home-living'=>['After hours','Bring light and music to your bedside without crowding the table.']
    ];
    ob_start(); ?>
    <article class="story-page">
        <div class="story-cover">
            <img src="/assets/tumbler-edit.webp" width="2098" height="841" alt="Pink and marble Vayuro tumblers with handles and straws" fetchpriority="high">
            <div>
                <span class="eyebrow">Our story · Since 2020</span>
                <h1>At home with <em>Vayuro</em></h1>
                <p>We source directly to bring you premium drinkware, kitchen essentials and home décor at prices that make sense for everyday use.</p>
                <a class="btn" href="/shop">Explore the collection <?=icon('right')?></a>
            </div>
        </div>
        <section class="story-feature">
            <img src="/assets/oil-edit.webp" alt="A green oil dispenser on a sunlit kitchen counter" width="1216" height="810">
            <div><span class="eyebrow">How it started</span>
                <h2>Why we source directly</h2>
                <?php if($intro!==''): ?><p><?=nl2br(e($intro))?></p>
                <?php else: ?>
                <p>We started Vayuro in 2020 to make premium products more affordable for Indian homes. We wanted the things people use most often to feel as special as the pieces they save for guests.</p>
                <p>We work directly with suppliers. That lets us pay attention to details you notice with every use, from the way a tumbler sits in your hand to the control you get when pouring oil into a hot pan.</p>
                <p>Vayuro is a brand of Shouryaa Global, based in Gurgaon. As our kitchen and home décor collections grow, we keep coming back to the same test. Would we reach for this piece every day?</p>
                <?php endif ?>
                <?php if(preg_match('~^https://(www\.)?instagram\.com/[a-z0-9_.]+/?$~iD',$social)): ?>
                    <a class="under" href="<?=e($social)?>">Follow Vayuro on Instagram ↗</a>
                <?php endif ?>
            </div>
        </section>
        <section class="story-range">
            <h2>From morning to night</h2>
            <div><?php foreach($collections as $slug=>[$moment,$copy]): ?>
                <a href="/collection/<?=e($slug)?>"><span><?=e($moment)?></span>
                <h3><?=e(COLLECTIONS[$slug])?> <?=icon('right')?></h3><p><?=e($copy)?></p></a>
            <?php endforeach ?></div>
        </section>
        <div class="story-help"><div><h2>Still deciding?</h2><p>Tell us which pieces you’re comparing. We can help with size, what’s in the box or delivery to your PIN code.</p></div>
            <a class="btn outline" href="/contact">Ask the team <?=icon('right')?></a>
        </div>
    </article>
    <?php return ob_get_clean();
}

function store_detail(string $key,string $default): string
{
    $value=trim((string)setting('store_'.$key,''));
    return $value!==''?$value:$default;
}

function care_email(): string
{
    $value=store_detail('email',OrderUpdates::FROM);
    return filter_var($value,FILTER_VALIDATE_EMAIL)?$value:OrderUpdates::FROM;
}

function care_details(): string
{
    $email=care_email();
    $phone=store_detail('phone','9289120086');
    $digits=preg_replace('/\D/','',$phone);
    if(strlen($digits)===10)$digits='91'.$digits;
    $address=store_detail('address','GLS Crown Avenue, Gurgaon');
    $hours=store_detail('hours','10 AM to 7 PM IST');
    $team=store_detail('grievance','Shruti and Ghanshyam');
    ob_start(); ?>
    <div class="care-details">
        <strong>Shouryaa Global</strong>
        <span><?=nl2br(e($address))?></span>
        <span><?=e($hours)?></span>
        <span><a href="tel:+<?=e($digits)?>">+<?=e($digits)?></a> · <a href="https://wa.me/<?=e($digits)?>">WhatsApp</a></span>
        <a href="mailto:<?=e($email)?>"><?=e($email)?></a>
        <span>Grievance contacts · <?=e($team)?></span>
    </div>
    <?php return ob_get_clean();
}

function payment_text(): string
{
    if(!PaymentSettings::online())return PaymentSettings::cod()?'Cash on delivery is available. Online payments are currently paused.':'Checkout is temporarily unavailable.';
    return PaymentSettings::cod()
        ?'Choose online payment or cash on delivery at checkout.'
        :'Orders are prepaid. Cash on delivery is currently unavailable.';
}

function policy_topics(): array
{
    return [
        'shipping'=>['Shipping & delivery','truck','Same-day dispatch across India with Blue Dart or DTDC. Delivery usually takes 2–3 days.'],
        'returns'=>['Returns & replacements','return','Received a damaged or incorrect item? Tell us within 7 days of delivery. No unboxing video is required.'],
        'refunds'=>['Refunds','bag','We process approved refunds within 7 working days. Learn what to check while you wait.'],
        'cancellation'=>['Cancellations','close','You can cancel before dispatch. Contact us promptly, as we dispatch on the same day.'],
        'payments'=>['Payments & COD','box',payment_text()],
        'warranty'=>['Warranty','heart','Vayuro products do not come with an additional commercial warranty. Learn how to report a fault.'],
        'privacy'=>['Privacy & cookies','account','How we use order details, browser storage and measurement tools, and how to manage your information.'],
        'terms'=>['Terms & conditions','grid','What to check when buying from Vayuro and how to raise a concern with Shouryaa Global.'],
        'faq'=>['Frequently asked questions','search','Quick answers about delivery, your order, returns, payments and support.']
    ];
}

function policy_overview(): string
{
    ob_start(); ?>
    <div class="info-intro"><span class="eyebrow">Customer care</span>
        <h1>Store policies</h1><p><?=e(shipping_text())?> For an order you’ve already placed, use your reference to <a class="under" href="/track">check its status</a>.</p>
    </div>
    <div class="topic-links">
        <?php foreach(policy_topics() as $slug=>[$title,$icon,$description]): ?>
        <a href="/policies/<?=$slug?>"><?=icon($icon)?><h2><?=e($title)?></h2>
            <p><?=e($description)?></p><span><?=$slug==='faq'?'View answers':'Read policy'?> <?=icon('right')?></span></a>
        <?php endforeach ?>
    </div>
    <div class="story-help"><div><h2>Need help with a purchase?</h2>
        <p>Have your order reference handy so our team can find the right order.</p></div>
        <a class="btn" href="/contact">Contact support <?=icon('right')?></a></div>
    <?php return ob_get_clean();
}

function policy_detail(string $topic): string
{
    $topics=policy_topics();
    [$title,$symbol,$summary]=$topics[$topic];
    $custom=trim(setting('store_'.$topic,''));
    $links=['/policies'=>'All policies'];
    foreach($topics as $key=>[$name])$links['/policies/'.$key]=$name;
    ob_start(); ?>
    <div class="policy-layout">
        <nav aria-label="Store policies"><?=nav_links($links)?></nav>
        <article class="policy-text">
            <span class="eyebrow">Vayuro customer care</span>
            <h1><?=e($title)?></h1>
            <p class="info-lead"><?=e($summary)?></p>
            <?php if($custom!==''): ?>
                <section><h2>Additional information</h2><p><?=nl2br(e($custom))?></p></section>
            <?php endif ?>
            <?php if($topic==='shipping'): ?>
                <div class="info-rate"><?=icon($symbol)?><strong><?=e(shipping_text())?></strong></div>
                <section><h2>When will my order arrive?</h2>
                    <p>We dispatch confirmed orders the same day. Most parcels arrive within 2–3 days of dispatch. Your PIN code, local holidays, weather and courier disruptions can affect the delivery date.</p>
                    <?php if(trim(setting('store_zones',''))!==''): ?>
                        <form action="/delivery" class="info-pin"><input aria-label="Delivery PIN" name="pin" inputmode="numeric" maxlength="6" pattern="[1-9][0-9]{5}" required placeholder="Six-digit PIN"><button>Check</button></form>
                        <p role="status" data-pin-info></p>
                    <?php else: ?>
                        <p>Need an item by a particular date? <a href="/contact">Send us your PIN code</a> and the product name so we can check courier availability.</p>
                    <?php endif ?>
                </section>
                <section><h2>How shipping charges work</h2>
                    <p>We use the value of the items in your bag after discounts. A coupon can bring your subtotal below the free shipping threshold. Check the shipping line and final amount at checkout before you pay.</p>
                </section>
                <section><h2>Tracking and delivery issues</h2>
                    <p>Check your phone number, full address and PIN code before placing the order. Once dispatched, the courier name and tracking reference appear on <a href="/track">Track order</a>. If you checked out while signed in, you can also use <a href="/account#orders">My orders</a>.</p>
                    <p>If a parcel is late, missing or marked delivered in error, contact us with the order reference and latest tracking update. We’ll check with the courier and help resolve the issue.</p>
                </section>
            <?php elseif($topic==='returns'): ?>
                <div class="info-rate"><?=icon('return')?><strong>You pay the return courier charge, except where applicable law requires otherwise.</strong></div>
                <section><h2>What the 7-day policy covers</h2>
                    <p>If your item arrives damaged or you receive a different product, size or colour from the one you ordered, request a replacement or a refund within 7 days of delivery. We don’t offer change-of-mind returns for a correctly supplied item.</p>
                    <p>If an item is missing, tell us what was in the parcel so we can check the shipment.</p>
                </section>
                <section><h2>How to start a return</h2>
                    <ul>
                        <li>For an order placed while signed in, open <a href="/account#orders">My orders</a>, expand the delivered order, enter the item and reason, then select <strong>Request return or refund</strong>.</li>
                        <li>For a guest order, use <a href="/contact">Contact us</a>. Include your checkout email, order reference, product name and quantity.</li>
                    </ul>
                    <p>Tell us whether you prefer a replacement or refund. Photos can help explain the problem if available. You can submit a request without an unboxing video.</p>
                </section>
                <section><h2>Sending the item back</h2>
                    <p>Wait for our team to confirm the return address and shipping instructions. Please pack the item securely with the accessories you received and keep the courier receipt and tracking number.</p>
                    <p>For an approved replacement, we’ll confirm stock and dispatch details. If the item is unavailable, you can choose a <a href="/policies/refunds">refund</a>.</p>
                </section>
            <?php elseif($topic==='refunds'): ?>
                <section><h2>When a refund applies</h2>
                    <p>You can request a refund for an eligible <a href="/policies/returns">damaged or incorrect item</a> or a confirmed <a href="/policies/cancellation">cancellation before dispatch</a>. If we cannot fulfil a paid order, we’ll arrange a refund.</p>
                </section>
                <section><h2>Amount and timing</h2>
                    <p>We process your refund within 7 working days of approval. For a full cancellation before dispatch, the refund covers the amount you paid for that order. If only part of the order is returned, the item amount reflects the discount applied at checkout.</p>
                    <p>We return prepaid funds through the original payment method. Your bank or payment provider may take additional time to show the credit.</p>
                </section>
                <section><h2>If you’re waiting for a credit</h2>
                    <p>Check <a href="/track">your order history</a> for a recorded refund and compare the amount with the original payment account. If you still need help, send us the order reference, refund amount and payment date. Never share a card number, OTP or UPI PIN.</p>
                </section>
            <?php elseif($topic==='cancellation'): ?>
                <section><h2>Before the parcel leaves</h2>
                    <p>Call the team or use <a href="/contact">Contact us</a> with the order reference and checkout email. Say clearly that you want to cancel. We’ll check dispatch and confirm the cancellation. You can check for “Cancelled” on <a href="/track">Track order</a>.</p>
                    <p>Read our <a href="/policies/refunds">refund policy</a> for the timeline.</p>
                </section>
                <section><h2>Wrong delivery address?</h2>
                    <p>Contact us immediately. Updating an address in My account only changes future checkouts. We’ll check whether we can correct the shipping label before handover.</p>
                </section>
                <section><h2>After dispatch</h2>
                    <p>Once the courier has your parcel, standard cancellation closes. If there’s a problem with delivery or the item, <a href="/contact">let us know</a> so we can help with the appropriate next step.</p>
                </section>
            <?php elseif($topic==='payments'): ?>
                <section><h2>Paying for your order</h2>
                    <p>Prices are shown in Indian rupees. Review your items, discount, shipping and total before proceeding. <?php if(PaymentSettings::online()): ?>Razorpay handles online payments. Choose from the methods available on its payment screen for your transaction.<?php endif ?></p>
                    <p>Each checkout is a one-time payment. We do not set up recurring payments. Enter payment credentials only in the authorised payment flow. Our support team will never ask for an OTP, PIN or card security code.</p>
                </section>
                <section><h2>Debited but still pending?</h2>
                    <p>Check <a href="/track">your payment status</a> before trying again. If your bank shows a debit but your order remains unconfirmed, share the order reference, transaction ID, date and amount with us. If you see two debits, include both transaction IDs.</p>
                </section>
                <section><h2>Payment disputes</h2>
                    <p>For payment gateway issues, visit <a href="https://razorpay.com/support/">Razorpay Support</a>. If you don’t recognise a transaction, contact your bank or payment provider promptly to report it and ask about available dispute or chargeback options.</p>
                </section>
            <?php elseif($topic==='warranty'): ?>
                <section><h2>What if something arrives broken?</h2>
                    <p>Report a damaged or incorrect item within 7 days of delivery through our <a href="/policies/returns">returns process</a>. You can ask for a replacement or a refund without an unboxing video.</p>
                </section>
                <section><h2>If a fault appears later</h2>
                    <p>Contact us with the order reference, the item name and a description of what happened. For a product that appears unsafe, stop using it and tell us about the issue.</p>
                    <p>Vayuro does not offer a separate repair or extended warranty plan. If a manufacturer supplies its own written warranty with a product, refer to that document for its coverage and claim process.</p>
                </section>
            <?php elseif($topic==='privacy'): ?>
                <section><h2>What we collect and why</h2>
                    <p>Shouryaa Global operates the Vayuro store. To process your order we use your name, email, phone number, delivery address, selected items and order value. We keep order, payment and refund references to verify transactions and resolve issues.</p>
                    <p>For accounts, we keep your profile, a password hash, saved addresses and linked orders. When you request support, a return or a restock alert, we use the details you submit to handle that request. Approved reviews appear publicly, so leave personal information out of review text.</p>
                </section>
                <section><h2>Who receives your details</h2>
                    <p>Razorpay processes online payments. We share delivery and contact details with the assigned courier, such as Blue Dart or DTDC. Service providers that host the store or deliver order messages may process the information needed for those services.</p>
                    <p>We use your contact details for orders and requests. We do not send promotional emails, SMS or WhatsApp messages.</p>
                </section>
                <section><h2>Cookies and browser storage</h2>
                    <p>Session cookies keep your bag and sign-in active. Your browser stores your wishlist locally. A creator link can place a referral cookie to attribute a qualifying order. Creator codes can affect discounts and commissions.</p>
                    <p>Where enabled, Google Analytics measures visits and shopping activity. Meta Pixel helps measure which ads lead to visits or purchases. These tools may use cookies, device identifiers, page views and purchase events. You can control cookies in your browser or use the site’s privacy controls where available. Clearing site data can remove your wishlist or sign you out.</p>
                </section>
                <section><h2>Retention and your choices</h2>
                    <p>We keep information as needed for order fulfilment, support, disputes, accounting and legal obligations. Removing a saved address does not change your past order records.</p>
                    <p>Use <a href="/account">My account</a> to update your name or remove saved addresses. For access, correction, deletion, withdrawal of consent or a privacy complaint, contact us from your account or checkout email. We may verify your identity before acting on the request.</p>
                </section>
            <?php elseif($topic==='terms'): ?>
                <section><h2>Shopping with Vayuro</h2>
                    <p>Shouryaa Global operates Vayuro from Gurgaon, India. These terms apply to purchases made through this store. For purchases from another marketplace, start with the order details on that platform.</p>
                    <p>Use accurate details at checkout. Keep your password and private tracking link confidential. If you suspect someone has used your account without permission, contact us promptly.</p>
                </section>
                <section><h2>Products, offers and charges</h2>
                    <p>Check the selected colour, measurements, quantity, features and contents of the box before ordering. Screens can display colours differently. If the item you receive differs from what you ordered, <a href="/policies/returns">report the issue</a>.</p>
                    <p>Prices are in Indian rupees. Your bag shows the discount applied to eligible items, shipping and the total. A creator may earn a commission on qualifying purchases through a link or code.</p>
                </section>
                <section><h2>Orders and fulfilment</h2>
                    <p>We check payment and stock before confirming an order. If an item becomes unavailable after payment, we’ll contact you to arrange a resolution or refund. See our <a href="/policies/payments">payment</a>, <a href="/policies/shipping">delivery</a> and <a href="/policies/cancellation">cancellation</a> policies.</p>
                    <p>For a problem with your order, read our <a href="/policies/returns">return and replacement</a>, <a href="/policies/refunds">refund</a> and <a href="/policies/warranty">warranty</a> policies. Reviews should describe your own purchase and leave out private information.</p>
                </section>
                <section><h2>Complaints and follow-up</h2>
                    <p>Use <a href="/contact">Contact us</a> to submit your complaint. Save the ticket number shown after submission and quote it when you call or write for an update. We acknowledge complaints within 48 hours and address them within one month of receipt.</p>
                </section>
            <?php elseif($topic==='faq'): ?>
                <div class="info-faq">
                    <details open><summary>Where do you deliver?</summary><p>We ship across India with Blue Dart and DTDC. Confirmed orders dispatch the same day and typically arrive within 2–3 days of dispatch.</p></details>
                    <details><summary>How much is shipping?</summary><p><?=e(shipping_text())?> Check the final amount after applying your coupon.</p></details>
                    <details><summary>Can I pay on delivery?</summary><p><?=e(payment_text())?> See <a href="/policies/payments">payment options</a>.</p></details>
                    <details><summary>Can I track a guest order?</summary><p>Yes. Open <a href="/track">Track order</a> and enter your order reference, checkout email and phone number.</p></details>
                    <details><summary>Can I change or cancel an order?</summary><p>Contact us immediately. You can <a href="/policies/cancellation">cancel before dispatch</a>. For address changes, we’ll check whether the shipping label can still be updated.</p></details>
                    <details><summary>Do I need an unboxing video?</summary><p>No. For a damaged or incorrect item, report it within 7 days of delivery. You can ask for a replacement or refund. Change-of-mind returns aren’t part of our standard policy.</p></details>
                    <details><summary>Who pays for return shipping?</summary><p>The customer pays the return courier charge unless applicable law requires otherwise. Wait for <a href="/policies/returns">return instructions</a> before shipping.</p></details>
                    <details><summary>When will I receive my refund?</summary><p>We process approved refunds within 7 working days of approval. Your bank may take longer to show the credit. <a href="/policies/refunds">Check the refund steps</a>.</p></details>
                    <details><summary>Is a warranty included?</summary><p>Vayuro offers no additional commercial warranty. <a href="/policies/warranty">See how to report a fault</a>.</p></details>
                    <details><summary>How can I reach the team?</summary><p>Call, email or WhatsApp us during support hours, <?=e(store_detail('hours','10 AM to 7 PM IST'))?>. <a href="/contact">View contact details</a>.</p></details>
                </div>
            <?php endif ?>
            <?php if(in_array($topic,['shipping','returns','refunds','warranty','cancellation','terms','faq'],true)): ?>
                <aside class="rights-note"><strong>Your consumer rights</strong>
                    <p>Our store policies do not limit your rights under applicable law. If an item is defective, counterfeit, materially different from its description or delivered late, contact us for help even if the standard return window has passed.</p>
                </aside>
            <?php endif ?>
            <?php if(in_array($topic,['terms','privacy','cancellation'],true))echo care_details(); ?>
            <div class="info-actions"><a class="btn" href="/contact">Contact support</a><a class="under" href="/policies">All store policies</a></div>
        </article>
    </div>
    <?php return ob_get_clean();
}

function store_help_page(bool $tracking=false): string
{
    ob_start(); ?>
    <div class="help-layout">
        <div><span class="eyebrow">Customer care</span>
        <?php if($tracking): ?>
            <h1>Track your order</h1>
            <p class="info-lead">Check payment, dispatch and delivery updates in one place. If you saved the private tracking link at checkout, you can open it directly. Once dispatched, look for your Blue Dart or DTDC tracking number.</p>
            <h2>Ordered while signed in?</h2>
            <p>Open <a class="under" href="/account#orders">My orders</a> to see your purchase history, courier details and any recorded refunds.</p>
            <h2>Can’t find your order?</h2>
            <p>Enter the Vayuro order reference from checkout. The courier tracking number is separate. If you’ve lost the reference, <a class="under" href="/contact">ask our team</a> for help.</p>
        <?php else: ?>
            <h1>How can we help?</h1>
            <p class="info-lead">Ask us about a product, check delivery to your PIN code or get help with a purchase.</p>
            <p>For an existing order, include your order reference and the item name. For a product question, tell us the colour or size you’re considering.</p>
            <?=care_details()?>
            <p class="small">For a complaint, save the ticket number shown after you send the form. Quote it for updates. We acknowledge complaints within 48 hours and address them within one month.</p>
            <div class="info-actions"><a class="under" href="/track">Track order</a><a class="under" href="/policies/returns">Returns</a><a class="under" href="/policies/faq">FAQs</a></div>
        <?php endif ?>
        </div>
        <form class="card" method="post" action="<?=$tracking?'/track/lookup':'/contact'?>">
            <?=csrf_field()?>
            <?php if($tracking): ?>
            <h2>Find an order</h2><p>Use the same email and phone number you entered at checkout.</p>
            <label>Order reference<input name="public_ref" required maxlength="30" spellcheck="false" autocapitalize="characters"></label>
            <label>Email<input type="email" name="email" autocomplete="email" required maxlength="190"></label>
            <label>Phone<input type="tel" name="phone" autocomplete="tel" required maxlength="32"></label>
            <button>Find order <?=icon('right')?></button>
            <?php else: ?>
            <h2>Send a message</h2><p class="small">For damaged or wrong items, contact us within 7 days. You pay return shipping unless the law requires otherwise. <a href="/policies/returns">View return details</a></p>
            <label>Name<input name="name" autocomplete="name" required minlength="2" maxlength="160"></label>
            <label>Email<input type="email" name="email" autocomplete="email" required maxlength="190"></label>
            <label>Message<textarea name="message" required minlength="4" maxlength="2000" rows="5"></textarea></label>
            <small>Please leave out passwords, OTPs, card details and UPI PINs. See our <a class="under" href="/policies/privacy">privacy policy</a>.</small>
            <button>Send message <?=icon('right')?></button>
            <?php endif ?>
        </form>
    </div>
    <?php return ob_get_clean();
}
