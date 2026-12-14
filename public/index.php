<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/bootstrap.php';

$path=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH) ?: '/';
$path=rtrim($path,'/') ?: '/';
$method=$_SERVER['REQUEST_METHOD'] ?? 'GET';

if(PHP_SAPI==='cli-server' && $path!=='/index.php'){
    $static=realpath(__DIR__.$path);
    if($static && str_starts_with($static,__DIR__.DIRECTORY_SEPARATOR) && is_file($static)) return false;
}

function post_only(): void { require_csrf(); }
function int_post(string $key,int $default=0): int { return (int)($_POST[$key] ?? $default); }
function str_post(string $key,string $default=''): string { return trim((string)($_POST[$key] ?? $default)); }
function selected(bool $v): string { return $v?' selected':''; }
function checked(bool $v): string { return $v?' checked':''; }

try {
    if($path==='/' && $method==='GET'){
        page('Home',browse(CatalogService::products(),'Shop all',true));exit;
    }

    if(($path==='/shop' || $path==='/wishlist') && $method==='GET'){
        $title=$path==='/wishlist'?'Wishlist':'Shop all';
        page($title,browse(CatalogService::products(),$title,false,$path==='/wishlist'));exit;
    }

    if(preg_match('#^/collection/([a-z0-9-]+)$#',$path,$m) && $method==='GET'){
        $products=CatalogService::products($m[1]);
        $title=$m[1]==='tumblers'?'Tumbler collection':'Kitchen essentials';
        if(!$products){page('Collection','<div class="empty"><h1>Collection unavailable</h1><p>This collection is currently empty.</p><a class="btn" href="/shop">Back to shop</a></div>');exit;}
        page($title,browse($products,$title));exit;
    }

    if(preg_match('#^/p/([a-z0-9-]+)$#',$path,$m) && $method==='GET'){
        $p=CatalogService::productBySlug($m[1]);if(!$p){http_response_code(404);page('Unavailable','<div class="empty"><h1>Product unavailable</h1><p>This product is not currently published.</p><a class="btn" href="/shop">Continue shopping</a></div>');exit;}
        $requested=(int)($_GET['variant']??0);$first=null;
        if($requested) foreach($p['variants'] as $v) if((int)$v['id']===$requested){$first=$v;break;}
        if(!$first) foreach($p['variants'] as $v) if((int)$v['available_stock']>0){$first=$v;break;}
        $first=$first?:($p['variants'][0]??null);
        if(!$first){http_response_code(404);page('Unavailable','<p class="empty">This product is unavailable.</p>');exit;}
        $body=product_detail($p,$first);
        page($p['title'].' – '.$first['option_value'],$body,'public',$p+['cover'=>$first]);exit;
    }

    if($path==='/cart/add' && $method==='POST'){
        post_only();CartService::add(int_post('variant_id'),int_post('quantity',1));flash('success','Item added to cart');redirect('/cart');
    }

    if($path==='/cart' && $method==='GET'){
        page('Cart',cart_view(CartService::detailed()));exit;
    }

    if($path==='/cart/update' && $method==='POST'){
        post_only();CartService::set(int_post('variant_id'),int_post('quantity'));flash('success','Cart updated');redirect('/cart');
    }

    if($path==='/checkout' && $method==='GET'){
        $items=CartService::detailed();if(!$items){flash('warning','Your cart is empty');redirect('/cart');}
        if(empty($_SESSION['checkout_key']))$_SESSION['checkout_key']=bin2hex(random_bytes(16));
        $coupon=trim((string)($_GET['coupon']??''));$quote=CheckoutService::quote($items,$coupon);
        $body='<h1>Guest checkout</h1><div class="split"><section class="card"><h2>Delivery details</h2><form method="post" action="/checkout" data-once>'.csrf_field().'<input type="hidden" name="checkout_key" value="'.e($_SESSION['checkout_key']).'"><input type="hidden" name="coupon" value="'.e($coupon).'"><div class="grid twocol"><div><label for="checkout-name">Name</label><input id="checkout-name" name="name" required autocomplete="name"></div><div><label for="checkout-phone">Phone</label><input id="checkout-phone" name="phone" required autocomplete="tel"></div></div><label for="checkout-email">Email</label><input id="checkout-email" type="email" name="email" required autocomplete="email"><label for="checkout-address1">Address line 1</label><input id="checkout-address1" name="address_line1" required autocomplete="address-line1"><label for="checkout-address2">Address line 2</label><input id="checkout-address2" name="address_line2" autocomplete="address-line2"><div class="grid twocol"><div><label for="checkout-city">City</label><input id="checkout-city" name="city" required autocomplete="address-level2"></div><div><label for="checkout-state">State</label><input id="checkout-state" name="state" required autocomplete="address-level1"></div></div><label for="checkout-pincode">Pincode</label><input id="checkout-pincode" name="pincode" inputmode="numeric" pattern="[1-9][0-9]{5}" required><label for="checkout-payment-method">Payment method</label><select id="checkout-payment-method" name="payment_method"><option value="prepaid">Razorpay prepaid</option>'.(setting('cod_enabled','false')==='true'?'<option value="cod">Cash on delivery</option>':'').'</select><p><button>Review and pay</button></p></form></section><aside class="card"><h2>Order total</h2><form method="get" action="/checkout" class="actions"><label for="coupon">Influencer code</label><input id="coupon" name="coupon" value="'.e($coupon).'" placeholder="Optional"><button class="secondary">Apply</button></form>';
        if($quote['attribution']['error'])$body.='<div class="error">'.e($quote['attribution']['error']).'</div>';
        if($quote['attribution']['type']==='coupon')$body.='<div class="success">Code '.e($quote['attribution']['coupon_code']).' applied.</div>';
        elseif($quote['attribution']['type']==='link')$body.='<div class="notice">Referral campaign “'.e($quote['attribution']['campaign']).'” is attached to this visit.</div>';
        $body.=quote_html($quote).'<p class="small muted">Totals are calculated by the server. The final amount is submitted to Razorpay only after stock is reserved.</p></aside></div>';
        page('Checkout',$body);exit;
    }

    if($path==='/checkout' && $method==='POST'){
        post_only();enforce_rate_limit('checkout','guest',20,900);$order=CheckoutService::createOrder(CartService::detailed(),$_POST,(string)($_POST['checkout_key']??''),$_POST['coupon']??null,(string)($_POST['payment_method']??'prepaid'));
        CartService::clear();$_SESSION['pending_order_id']=(int)$order['id'];unset($_SESSION['checkout_key']);
        if($order['payment_method']==='cod') redirect('/track/'.urlencode($order['tracking_token']));
        redirect('/pay/'.(int)$order['id']);
    }

    if(preg_match('#^/pay/(\d+)$#',$path,$m) && $method==='GET'){
        $order=CheckoutService::order((int)$m[1]);if(!$order||(int)($_SESSION['pending_order_id']??0)!==(int)$order['id']){http_response_code(403);page('Payment','<div class="error">This checkout session is not available. Use your private tracking link.</div>');exit;}
        if($order['payment_status']==='captured') redirect('/track/'.urlencode($_SESSION['order_tokens'][$order['public_ref']]??''));
        $attempt=PaymentService::createProviderOrder($order);
        $body='<section class="section"><h1>Complete payment</h1><p>Order '.e($order['public_ref']).' · <b>'.money((int)$order['total_paise']).'</b></p>'.order_lines_html($order).'<div class="card">';
        if(PaymentService::fixtureMode()){
            $pid='pay_fixture_'.$attempt['id'].'_'.bin2hex(random_bytes(5));$sig=PaymentService::browserSignature($attempt['provider_order_id'],$pid);
            $body.='<div class="warning"><b>Local payment fixture.</b> This button only works when APP_ENV=local and RAZORPAY_MODE=fixture. It never marks a live order paid from a demo response.</div><form method="post" action="/payments/razorpay/verify">'.csrf_field().'<input type="hidden" name="order_id" value="'.(int)$order['id'].'"><input type="hidden" name="razorpay_order_id" value="'.e($attempt['provider_order_id']).'"><input type="hidden" name="razorpay_payment_id" value="'.e($pid).'"><input type="hidden" name="razorpay_signature" value="'.e($sig).'"><button>Simulate captured test payment</button></form>';
        }else{
            $key=(string)env('RAZORPAY_KEY_ID','');$body.='<script src="https://checkout.razorpay.com/v1/checkout.js"></script><form id="rzp-form" method="post" action="/payments/razorpay/verify">'.csrf_field().'<input type="hidden" name="order_id" value="'.(int)$order['id'].'"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form><button id="rzp-button">Pay securely with Razorpay</button><script>document.getElementById("rzp-button").onclick=function(e){e.preventDefault();var o={key:"'.e($key).'",amount:"'.(int)$order['total_paise'].'",currency:"INR",name:"VAYURO",description:"Order '.e($order['public_ref']).'",order_id:"'.e($attempt['provider_order_id']).'",handler:function(r){var f=document.getElementById("rzp-form");f.razorpay_order_id.value=r.razorpay_order_id;f.razorpay_payment_id.value=r.razorpay_payment_id;f.razorpay_signature.value=r.razorpay_signature;f.submit()},prefill:{name:"'.e($order['customer_name']).'",email:"'.e($order['email']).'",contact:"'.e($order['phone']).'"},theme:{color:"#54273b"}};new Razorpay(o).open()}</script>';
        }
        $body.='</div><p class="small muted">If you close the browser after paying, capture can still be confirmed by webhook or reconciliation.</p></section>';page('Payment',$body);exit;
    }

    if($path==='/payments/razorpay/verify' && $method==='POST'){
        post_only();$order=PaymentService::verifyBrowser(int_post('order_id'),str_post('razorpay_order_id'),str_post('razorpay_payment_id'),str_post('razorpay_signature'));
        $token=$_SESSION['order_tokens'][$order['public_ref']]??'';if($token)redirect('/track/'.$token);redirect('/payment-result/'.urlencode($order['public_ref']));
    }

    if($path==='/webhooks/razorpay' && $method==='POST'){
        $raw=file_get_contents('php://input') ?: '';$res=PaymentService::receiveWebhook($raw,$_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? null);http_response_code($res['status']);header('Content-Type: application/json');echo json_encode($res);exit;
    }

    if(preg_match('#^/payment-result/([A-Z0-9]+)$#',$path,$m) && $method==='GET'){
        page('Payment result','<div class="card"><h1>Payment submitted</h1><p>For privacy, order status is available only through the private tracking link or verified lookup.</p><p><a class="btn" href="/track">Track an order</a></p></div>');exit;
    }

    if($path==='/track' && $method==='GET'){
        page('Track order','<section class="section"><h1>Track your order</h1><div class="card"><p>Use the private tracking link from checkout, or verify with the order reference, email and phone number used at checkout.</p><form method="post" action="/track/lookup">'.csrf_field().'<label>Order reference</label><input name="public_ref" required><label>Email</label><input type="email" name="email" required><label>Phone</label><input name="phone" required><p><button>Find order</button></p></form></div></section>');exit;
    }

    if($path==='/track/lookup' && $method==='POST'){
        post_only();$ref=strtoupper(str_post('public_ref'));enforce_rate_limit('track_lookup',$ref,10,900);$order=CheckoutService::orderByPublic($ref);
        if(!$order || strtolower($order['email'])!==strtolower(str_post('email')) || preg_replace('/\D/','',$order['phone'])!==preg_replace('/\D/','',str_post('phone'))){http_response_code(403);page('Track order','<div class="error">We could not verify those order details.</div>');exit;}
        page('Order '.$order['public_ref'],tracking_html($order));exit;
    }

    if(preg_match('#^/track/([a-f0-9]{64})$#',$path,$m) && $method==='GET'){
        $order=CheckoutService::trackingOrder($m[1]);if(!$order){http_response_code(404);page('Tracking','<div class="empty">Tracking link is invalid.</div>');exit;}
        page('Order '.$order['public_ref'],tracking_html($order));exit;
    }

    if($path==='/r/'.''){
    }

    if(preg_match('#^/r/([A-Za-z0-9_-]{20,48})$#',$path,$m) && $method==='GET'){
        $link=AffiliateService::track($m[1]);if(!$link){page('Unavailable link','<div class="empty"><h1>Link unavailable</h1><p>This campaign is inactive or the product is offline.</p><a class="btn" href="/shop">Browse shop</a></div>');exit;}
        $target='/p/'.$link['product_slug'];if($link['variant_id'])$target.='?variant='.(int)$link['variant_id'];redirect($target);
    }

    if($path==='/contact' && $method==='GET'){
        page('Contact','<section class="section"><h1>Contact VAYURO</h1><div class="card"><p>Owner support details are pending launch approval. Use this staging page to validate the support workflow.</p><p><b>Email:</b> support@vayuro.example<br><b>Hours:</b> To be supplied by owner</p><form method="post" action="/contact">'.csrf_field().'<label>Name</label><input required><label>Email</label><input type="email" required><label>Message</label><textarea required></textarea><p><button>Send</button></p></form><p class="muted small">Message delivery is disabled in staging until SMTP/messaging is approved.</p></div></section>');exit;
    }
    if($path==='/contact' && $method==='POST'){post_only();flash('success','Message captured for staging review. External delivery is disabled.');redirect('/contact');}

    if(preg_match('#^/policies/(shipping|returns|privacy)$#',$path,$m) && $method==='GET'){
        $kind=$m[1];$copy=[
          'shipping'=>['Shipping policy','Delivery geography, courier workflow, pincode serviceability and shipping charges are owner-configured. Staging does not promise delivery dates or service locations until the owner approves them.'],
          'returns'=>['Returns and refunds policy','The demo return-window setting is configurable. Physical receipt, inspection, restock, refund settlement and creator reversal are separate states. Final owner-approved terms are required before launch.'],
          'privacy'=>['Privacy policy','Checkout details are used to process orders. Creator reports use anonymized order references and do not expose customer contact, address or payment identifiers. Final seller identity and retention terms require owner approval.'],
        ][$kind];
        page($copy[0],'<section class="section"><div class="card"><h1>'.e($copy[0]).'</h1><p>'.e($copy[1]).'</p><p><a href="/policies">All staging policies</a></p></div></section>');exit;
    }

    if($path==='/policies' && $method==='GET'){
        page('Policies','<section class="section"><h1>Store policies</h1><div class="card"><h2>Shipping</h2><p>Delivery geography, courier and charges are configurable and must be approved by the owner before launch.</p><h2>Returns and refunds</h2><p>Return eligibility and the return window are configured in staging. Refund settlement is reconciled against the payment provider record.</p><h2>Privacy</h2><p>Checkout details are used to process orders. Creator reports use anonymized order references and do not expose customer contact, address or payment identifiers.</p><h2>Inventory</h2><p>This staging build assumes dedicated website-managed stock. It does not connect to or promise shared Amazon inventory.</p></div></section>');exit;
    }

    if(preg_match('#^/login/(admin|creator)$#',$path,$m) && $method==='GET'){
        $role=$m[1];page(ucfirst($role).' login','<section class="section"><div class="card"><h1>'.($role==='admin'?'Owner sign in':'Creator sign in').'</h1><form method="post">'.csrf_field().'<label>Email</label><input type="email" name="email" required autocomplete="username"><label>Password</label><input type="password" name="password" required autocomplete="current-password"><p><button>Sign in</button></p></form></div></section>');exit;
    }
    if(preg_match('#^/login/(admin|creator)$#',$path,$m) && $method==='POST'){
        post_only();$role=$m[1];enforce_rate_limit('login',$role.'|'.strtolower(str_post('email')),8,900);if(AuthService::login(str_post('email'),str_post('password'),$role))redirect($role==='admin'?'/admin':'/creator');flash('error','Invalid credentials or inactive account');redirect('/login/'.$role);
    }
    if($path==='/logout'){AuthService::logout();redirect('/');}

    if(preg_match('#^/invite/([a-f0-9]{64})$#',$path,$m) && $method==='GET'){
        page('Activate creator account','<section class="section"><div class="card"><h1>Activate your VAYURO creator account</h1><p>This is a single-use private invitation. Set a password of at least 10 characters.</p><form method="post">'.csrf_field().'<label>New password</label><input type="password" name="password" minlength="10" required><p><button>Activate account</button></p></form></div></section>');exit;
    }
    if(preg_match('#^/invite/([a-f0-9]{64})$#',$path,$m) && $method==='POST'){
        post_only();enforce_rate_limit('invite_accept',substr($m[1],0,12),10,900);if(AuthService::acceptInvite($m[1],str_post('password'))){flash('success','Account activated. Please sign in.');redirect('/login/creator');}flash('error','This invitation is invalid, expired or already used.');redirect('/login/creator');
    }

    if($path==='/admin' && $method==='GET'){
        AuthService::requireAdmin();
        $stats=['Awaiting shipment'=>db()->query('SELECT COUNT(*) FROM orders WHERE fulfilment_status="confirmed"')->fetchColumn(),'Payment exceptions'=>db()->query('SELECT COUNT(*) FROM orders WHERE payment_status="exception" OR status LIKE "%exception%"')->fetchColumn(),'Low stock'=>db()->query('SELECT COUNT(*) FROM variants WHERE active=1 AND stock_on_hand<=3')->fetchColumn(),'Payable commissions'=>db()->query('SELECT COUNT(*) FROM commission_entries WHERE status="payable"')->fetchColumn(),'Open returns'=>db()->query('SELECT COUNT(*) FROM return_lines WHERE state="requested"')->fetchColumn()];
        $body='<h1>Owner dashboard</h1><div class="statgrid">';foreach($stats as $k=>$v)$body.='<div class="stat"><span class="muted">'.e($k).'</span><b>'.(int)$v.'</b></div>';
        $body.='</div><div class="warning">Demo settings are active. '.e(setting('inventory_assumption','')).'</div><h2>Recent orders</h2>'.admin_orders_table(db()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 10')->fetchAll());page('Admin',$body,'admin');exit;
    }

    if($path==='/admin/settings'){
        $admin=AuthService::requireAdmin();
        if($method==='POST'){post_only();foreach(['attribution_window_days','reservation_minutes','prepaid_expiry_minutes','return_window_days','shipping_flat_paise','free_shipping_threshold_paise','cod_enabled'] as $k)set_setting($k,str_post($k,setting($k,'')));audit($admin['id'],'settings_updated','settings','commercial',$_POST);flash('success','Settings saved');redirect('/admin/settings');}
        $keys=['attribution_window_days'=>'Attribution window days','reservation_minutes'=>'Stock reservation minutes','prepaid_expiry_minutes'=>'Expire unpaid prepaid checkout after minutes','return_window_days'=>'Return window days','shipping_flat_paise'=>'Flat shipping (paise)','free_shipping_threshold_paise'=>'Free shipping threshold (paise)','cod_enabled'=>'COD enabled (true/false)'];$body='<h1>Commercial settings</h1><form method="post" class="card">'.csrf_field();foreach($keys as $k=>$label)$body.='<label>'.e($label).'</label><input name="'.e($k).'" value="'.e(setting($k,'')).'">';$body.='<p><button>Save settings</button></p></form>';page('Settings',$body,'admin');exit;
    }

    if($path==='/admin/products'){
        $admin=AuthService::requireAdmin();
        if($method==='POST'){
            post_only();$action=str_post('action');
            if($action==='save_product')AdminService::saveProduct($_POST,(int)$admin['id']);
            elseif($action==='save_variant')AdminService::saveVariant($_POST,(int)$admin['id']);
            elseif($action==='stock')InventoryService::adjust(int_post('variant_id'),int_post('delta'),str_post('reason'),(int)$admin['id']);
            elseif($action==='media')admin_attach_media((int)$admin['id']);
            flash('success','Catalogue updated');redirect('/admin/products');
        }
        $body='<h1>Catalogue</h1><details class="card"><summary><b>Add product</b></summary><form method="post">'.csrf_field().'<input type="hidden" name="action" value="save_product"><div class="grid twocol"><div><label>Slug</label><input name="slug" required></div><div><label>Family</label><select name="family"><option value="tumblers">tumblers</option><option value="kitchen-essentials">kitchen-essentials</option></select></div></div><label>Title</label><input name="title" required><label>Subtitle</label><input name="subtitle"><label>Description</label><textarea name="description"></textarea><label><input type="checkbox" name="active" checked> Published</label><label><input type="checkbox" name="coupon_eligible" checked> Coupon eligible</label><label><input type="checkbox" name="commission_eligible" checked> Commission eligible</label><p><button>Add product</button></p></form></details>';
        foreach(CatalogService::adminProducts() as $p){
            $body.='<section class="card"><h2>'.e($p['title']).'</h2><form method="post" class="grid twocol">'.csrf_field().'<input type="hidden" name="action" value="save_product"><input type="hidden" name="id" value="'.(int)$p['id'].'"><div><label>Slug</label><input name="slug" value="'.e($p['slug']).'"><label>Family</label><input name="family" value="'.e($p['family']).'"><label>Title</label><input name="title" value="'.e($p['title']).'"><label>Subtitle</label><input name="subtitle" value="'.e($p['subtitle'] ?? '').'"></div><div><label>Description</label><textarea name="description">'.e($p['description'] ?? '').'</textarea><label>Specifications (one per line, label | value)</label><textarea name="specifications">'.e($p['specifications']??'').'</textarea><label>In the box</label><input name="box_contents" maxlength="255" value="'.e($p['box_contents']??'').'"><label>Featured order</label><input name="featured_order" type="number" value="'.(int)($p['featured_order']??100).'"><label><input type="checkbox" name="active"'.checked((int)$p['active']===1).'> Published</label><label><input type="checkbox" name="coupon_eligible"'.checked((int)($p['coupon_eligible']??1)===1).'> Coupon eligible</label><label><input type="checkbox" name="commission_eligible"'.checked((int)($p['commission_eligible']??1)===1).'> Commission eligible</label><p><button>Save product</button></p></div></form><div class="tablewrap"><table><tr><th>SKU</th><th>Option</th><th>Price</th><th>Stock</th><th>Status</th><th>Actions</th></tr>';
            foreach(CatalogService::variants((int)$p['id'],true) as $v){
                $body.='<tr><form method="post">'.csrf_field().'<input type="hidden" name="action" value="save_variant"><input type="hidden" name="id" value="'.(int)$v['id'].'"><input type="hidden" name="product_id" value="'.(int)$p['id'].'"><td><input name="sku" value="'.e($v['sku']).'"><input type="hidden" name="image_path" value="'.e($v['image_path'] ?? '').'"></td><td><input name="option_name" value="'.e($v['option_name']).'"><input name="option_value" value="'.e($v['option_value']).'"></td><td><input name="price" value="'.number_format(((int)$v['price_paise'])/100,2,'.','').'"><input name="mrp" value="'.e($v['mrp_paise']?number_format(((int)$v['mrp_paise'])/100,2,'.',''):'').'"></td><td><input type="number" name="stock_on_hand" min="0" value="'.(int)$v['stock_on_hand'].'"></td><td><label><input type="checkbox" name="active"'.checked((int)$v['active']===1).'> Active</label></td><td><button>Save</button></td></form></tr><tr><td colspan="6"><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="stock"><input type="hidden" name="variant_id" value="'.(int)$v['id'].'"><input class="qty" type="number" name="delta" placeholder="+/-"><input name="reason" placeholder="Adjustment reason"><button class="secondary">Adjust stock</button></form></td></tr>';
            }
            $body.='</table></div><details><summary>Add variant</summary><form method="post" class="grid twocol">'.csrf_field().'<input type="hidden" name="action" value="save_variant"><input type="hidden" name="product_id" value="'.(int)$p['id'].'"><div><label>SKU</label><input name="sku" required><label>Option name</label><input name="option_name" value="Colour"></div><div><label>Option value</label><input name="option_value" required><label>Price ₹</label><input name="price" required><label>Stock</label><input type="number" name="stock_on_hand" min="0" value="0"><label>Image path</label><input name="image_path"><label><input type="checkbox" name="active" checked> Active</label></div><p><button>Add variant</button></p></form></details><details><summary>Attach media</summary><form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="action" value="media"><input type="hidden" name="product_id" value="'.(int)$p['id'].'"><label>Variant</label><select name="variant_id"><option value="">Product media</option>';foreach(CatalogService::variants((int)$p['id'],true) as $v)$body.='<option value="'.(int)$v['id'].'">'.e($v['sku']).'</option>';$body.='</select><label>Image file (JPG/PNG/WebP/SVG, max 2 MB)</label><input type="file" name="image" accept="image/*" required><label>Alt text</label><input name="alt" required><label><input type="checkbox" name="is_demo"> Staging/demo asset</label><p><button>Attach</button></p></form></details>';
            $photos=CatalogService::media((int)$p['id']);
            if($photos){
                $body.='<details><summary>Product photos ('.count($photos).')</summary><div class="admin-photos">';
                foreach($photos as $photo){
                    $body.='<a href="/'.e($photo['path']).'"><img loading="lazy" src="/'.e($photo['path']).'" alt="'.e($photo['alt']).'" title="'.e($photo['alt']).'"></a>';
                }
                $body.='</div></details>';
            }
            $body.='</section>';
        }
        page('Catalogue',$body,'admin');exit;
    }

    if($path==='/admin/orders' && $method==='GET'){
        AuthService::requireAdmin();$q=trim((string)($_GET['q']??''));$where='';$args=[];if($q!==''){$where='WHERE public_ref LIKE ? OR email LIKE ? OR phone LIKE ?';$args=["%$q%","%$q%","%$q%"];}
        $st=db()->prepare('SELECT * FROM orders '.$where.' ORDER BY id DESC LIMIT 100');$st->execute($args);$body='<h1>Orders</h1><form method="get" class="actions"><input name="q" value="'.e($q).'" placeholder="Reference, email or phone"><button class="secondary">Search</button></form>'.admin_orders_table($st->fetchAll());page('Orders',$body,'admin');exit;
    }

    if(preg_match('#^/admin/orders/(\d+)$#',$path,$m)){
        $admin=AuthService::requireAdmin();$order=CheckoutService::order((int)$m[1]);if(!$order) throw new RuntimeException('Order not found');
        if($method==='POST'){
            post_only();$action=str_post('action');
            if($action==='ship')OrderService::ship((int)$order['id'],str_post('courier'),str_post('tracking_ref'),(int)$admin['id']);
            elseif($action==='deliver')OrderService::deliver((int)$order['id'],(int)$admin['id']);
            elseif($action==='collect_cod')OrderService::collectCod((int)$order['id'],(int)$admin['id']);
            elseif($action==='cancel')CommissionService::cancelOrder((int)$order['id'],(int)$admin['id'],str_post('reason'));
            elseif($action==='rto')OrderService::rto((int)$order['id'],(int)$admin['id'],str_post('reason'));
            elseif($action==='return'){if(str_post('return_mode','received')==='requested')CommissionService::requestReturn(int_post('order_line_id'),int_post('quantity'),(int)$admin['id'],str_post('reason'));else CommissionService::recordReturn(int_post('order_line_id'),int_post('quantity'),(int)$admin['id'],str_post('reason'),isset($_POST['restock']));}
            elseif($action==='resolve_return')CommissionService::resolveReturnRequest(int_post('return_id'),(int)$admin['id'],str_post('decision')==='accept',isset($_POST['restock']));
            elseif($action==='refund')OrderService::recordRefund((int)$order['id'],(int)round(((float)str_post('amount'))*100),str_post('provider_refund_id'),str_post('status','manual_recorded'),str_post('reason'),(int)$admin['id']);
            elseif($action==='resolve'){if($order['status']==='paid_stock_exception')PaymentService::resolvePaidStock((int)$order['id'],(int)$admin['id'],str_post('note'));else OrderService::resolveException((int)$order['id'],(int)$admin['id'],str_post('note'));}
            flash('success','Order updated');redirect('/admin/orders/'.(int)$order['id']);
        }
        $creator='Direct';if($order['creator_id']){$st=db()->prepare('SELECT name,code_norm FROM creators WHERE id=?');$st->execute([(int)$order['creator_id']]);$c=$st->fetch();$creator=$c?e($c['name']).' ('.e($c['code_norm']).')':'Unknown';}
        $body='<h1>Order '.e($order['public_ref']).'</h1><p>Payment '.badge($order['payment_status']).' · Fulfilment '.badge($order['fulfilment_status']).' · Attribution '.e($order['attribution_type']).' · '.$creator.'</p>';if($order['exception_reason'])$body.='<div class="error">'.e($order['exception_reason']).'</div>';
        $body.=order_lines_html($order,true).'<div class="grid twocol"><section class="card"><h2>Fulfilment</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="ship"><label>Courier</label><input name="courier"><label>Tracking reference</label><input name="tracking_ref"><button>Mark shipped</button></form><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="deliver"><button>Mark delivered</button></form><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="collect_cod"><button class="secondary">Record COD collection</button></form><form method="post">'.csrf_field().'<input type="hidden" name="action" value="rto"><label>RTO reason</label><input name="reason"><button class="danger">Record RTO</button></form><form method="post">'.csrf_field().'<input type="hidden" name="action" value="cancel"><label>Cancellation reason</label><input name="reason"><button class="danger">Cancel order</button></form></section><section class="card"><h2>Returns & refunds</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="return"><label>Order line</label><select name="order_line_id">';foreach($order['lines'] as $l)$body.='<option value="'.(int)$l['id'].'">'.e($l['sku']).' ('.(int)$l['quantity'].' shipped, '.(int)$l['quantity_returned'].' returned)</option>';$body.='</select><label>Quantity</label><input type="number" name="quantity" min="1" value="1"><label>Workflow</label><select name="return_mode"><option value="received">Accepted/received now</option><option value="requested">Open hold for review</option></select><label>Reason</label><input name="reason"><label><input type="checkbox" name="restock"> Restock after inspection</label><button>Record return</button></form><form method="post">'.csrf_field().'<input type="hidden" name="action" value="refund"><label>Refund amount ₹</label><input name="amount"><label>Provider refund ID</label><input name="provider_refund_id"><label>Status</label><input name="status" value="manual_recorded"><label>Reason</label><input name="reason"><button class="secondary">Record refund</button></form></section></div><section class="card"><h2>Payment attempts and exceptions</h2>'; $st=db()->prepare('SELECT * FROM payment_attempts WHERE order_id=? ORDER BY id DESC');$st->execute([(int)$order['id']]);$body.='<div class="tablewrap"><table><tr><th>Provider order</th><th>Payment</th><th>Status</th><th>Amount</th></tr>';foreach($st as $a)$body.='<tr><td>'.e($a['provider_order_id']).'</td><td>'.e($a['provider_payment_id']??'').'</td><td>'.badge($a['status']).'</td><td>'.money((int)$a['amount_paise']).'</td></tr>';$body.='</table></div><form method="post">'.csrf_field().'<input type="hidden" name="action" value="resolve"><label>Resolution note</label><input name="note"><button class="secondary">Mark resolved</button></form></section>';
        $rst=db()->prepare('SELECT r.*,ol.sku FROM return_lines r JOIN order_lines ol ON ol.id=r.order_line_id WHERE ol.order_id=? AND r.state="requested" ORDER BY r.id');$rst->execute([(int)$order['id']]);$openReturns=$rst->fetchAll();
        if($openReturns){$body.='<section class="card"><h2>Open return holds</h2><div class="tablewrap"><table><tr><th>SKU</th><th>Qty</th><th>Reason</th><th>Resolve</th></tr>';foreach($openReturns as $rr){$body.='<tr><td>'.e($rr['sku']).'</td><td>'.(int)$rr['quantity'].'</td><td>'.e($rr['reason']??'').'</td><td><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="resolve_return"><input type="hidden" name="return_id" value="'.(int)$rr['id'].'"><select name="decision"><option value="accept">Accept</option><option value="reject">Reject</option></select><label><input type="checkbox" name="restock"> Restock</label><button>Resolve</button></form></td></tr>';}$body.='</table></div><p class="small muted">Open holds block earnings release until accepted or rejected.</p></section>';}
        page('Order '.$order['public_ref'],$body,'admin');exit;
    }

    if($path==='/admin/creators' && $method==='GET'){
        AuthService::requireAdmin();$rows=db()->query('SELECT c.*,u.email_norm,u.active user_active FROM creators c JOIN users u ON u.id=c.user_id ORDER BY c.id DESC')->fetchAll();$body='<h1>Influencers</h1><details class="card"><summary><b>Create influencer and issue invite</b></summary><form method="post" action="/admin/creators">'.csrf_field().'<div class="grid twocol"><div><label>Name</label><input name="name" required><label>Email</label><input type="email" name="email" required><label>Mobile</label><input name="mobile"></div><div><label>Unique coupon code</label><input name="code" required><label>Customer discount basis points</label><input type="number" name="discount_bps" min="0" max="10000" value="1000"><label>Commission basis points</label><input type="number" name="commission_bps" min="0" max="10000" value="1000"></div></div><p><button>Create and issue invite</button></p></form></details><div class="tablewrap"><table><tr><th>Name</th><th>Code</th><th>Discount</th><th>Commission</th><th>Status</th><th></th></tr>';foreach($rows as $c)$body.='<tr><td>'.e($c['name']).'<br><span class="muted">'.e($c['email']).'</span></td><td>'.e($c['code_norm']).'</td><td>'.((int)$c['discount_bps']/100).'%</td><td>'.((int)$c['commission_bps']/100).'%</td><td>'.badge((int)$c['active']?'active':'paused').'</td><td><a href="/admin/creators/'.(int)$c['id'].'">Manage</a></td></tr>';page('Influencers',$body.'</table></div>','admin');exit;
    }
    if($path==='/admin/creators' && $method==='POST'){
        $admin=AuthService::requireAdmin();post_only();$res=AdminService::createCreator($_POST,(int)$admin['id']);flash('success','Creator created. Invite: '.$res['invite_url']);redirect('/admin/creators/'.(int)$res['creator_id']);
    }

    if(preg_match('#^/admin/creators/(\d+)$#',$path,$m)){
        $admin=AuthService::requireAdmin();$cid=(int)$m[1];$st=db()->prepare('SELECT c.*,u.email_norm,u.active user_active FROM creators c JOIN users u ON u.id=c.user_id WHERE c.id=?');$st->execute([$cid]);$c=$st->fetch();if(!$c)throw new RuntimeException('Creator not found');
        if($method==='POST'){
            post_only();$a=str_post('action');
            if($a==='update')AdminService::updateCreator($cid,$_POST,(int)$admin['id']);
            elseif($a==='invite'){ $url=AuthService::issueInvite($cid,(int)$admin['id']);flash('success','Invite issued: '.$url);redirect('/admin/creators/'.$cid); }
            elseif($a==='pause')AuthService::pauseCreator($cid,false);
            elseif($a==='reactivate')AuthService::pauseCreator($cid,true);
            elseif($a==='rate')AdminService::setProductRate($cid,int_post('product_id'),str_post('rate_bps')===''?null:int_post('rate_bps'),(int)$admin['id']);
            flash('success','Creator updated');redirect('/admin/creators/'.$cid);
        }
        $body='<h1>'.e($c['name']).'</h1><p>'.badge((int)$c['active']?'active':'paused').'</p><div class="grid twocol"><section class="card"><h2>Terms</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="update"><label>Name</label><input name="name" value="'.e($c['name']).'"><label>Email</label><input name="email" value="'.e($c['email_norm']).'"><label>Mobile</label><input name="mobile" value="'.e($c['mobile'] ?? '').'"><label>Coupon</label><input name="code" value="'.e($c['code_norm']).'"><label>Discount bps</label><input type="number" name="discount_bps" value="'.(int)$c['discount_bps'].'"><label>Commission bps</label><input type="number" name="commission_bps" value="'.(int)$c['commission_bps'].'"><button>Save</button></form><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="invite"><button>Reissue invite</button></form><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="'.((int)$c['active']?'pause':'reactivate').'"><button class="danger">'.((int)$c['active']?'Pause account':'Reactivate account').'</button></form></section><section class="card"><h2>Product rate overrides</h2><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="rate"><select name="product_id">';foreach(CatalogService::adminProducts() as $p)$body.='<option value="'.(int)$p['id'].'">'.e($p['title']).'</option>';$body.='</select><input class="qty" name="rate_bps" placeholder="bps"><button>Set</button></form><p class="small muted">Blank removes the override; 0 is an explicit zero rate.</p><table><tr><th>Product</th><th>Rate</th></tr>';$st=db()->prepare('SELECT r.*,p.title FROM creator_product_rates r JOIN products p ON p.id=r.product_id WHERE r.creator_id=?');$st->execute([$cid]);foreach($st as $r)$body.='<tr><td>'.e($r['title']).'</td><td>'.((int)$r['rate_bps']/100).'%</td></tr>';$body.='</table></section></div><section class="card"><h2>Invitations</h2><div class="tablewrap"><table><tr><th>Issued</th><th>Expires</th><th>Status</th></tr>';$st=db()->prepare('SELECT * FROM invites WHERE creator_id=? ORDER BY id DESC');$st->execute([$cid]);foreach($st as $i)$body.='<tr><td>'.e($i['created_at']).'</td><td>'.e($i['expires_at']).'</td><td>'.e($i['consumed_at']?'Consumed':($i['revoked_at']?'Revoked':'Open')).'</td></tr>';$body.='</table></div></section>';
        page('Creator '.$c['name'],$body,'admin');exit;
    }

    if($path==='/admin/payouts'){
        $admin=AuthService::requireAdmin();
        if($method==='POST'){post_only();$a=str_post('action');if($a==='reserve')PayoutService::reserve(int_post('creator_id'),array_map('intval',(array)($_POST['entry_ids']??[])),(int)$admin['id']);elseif($a==='paid')PayoutService::recordPaid(int_post('payout_id'),str_post('reference'),str_post('date'),(int)$admin['id']);elseif($a==='failed')PayoutService::markFailed(int_post('payout_id'),str_post('reason'),(int)$admin['id']);flash('success','Payout updated');redirect('/admin/payouts');}
        $body='<h1>Payouts</h1><p class="muted">Recording a payout never initiates a bank transfer.</p>';$creators=db()->query('SELECT * FROM creators ORDER BY name')->fetchAll();foreach($creators as $c){$entries=PayoutService::payableEntries((int)$c['id']);if(!$entries)continue;$sum=array_sum(array_map(fn($r)=>(int)$r['amount_paise'],$entries));$body.='<section class="card"><h2>'.e($c['name']).' · '.money($sum).'</h2><form method="post">'.csrf_field().'<input type="hidden" name="action" value="reserve"><input type="hidden" name="creator_id" value="'.(int)$c['id'].'"><div class="tablewrap"><table><tr><th></th><th>Order</th><th>SKU</th><th>Event</th><th>Amount</th></tr>';foreach($entries as $e)$body.='<tr><td><input type="checkbox" name="entry_ids[]" value="'.(int)$e['id'].'" checked></td><td>'.e(masked_order_ref($e)).'</td><td>'.e($e['sku']).'</td><td>'.e($e['event_type']).'</td><td>'.money((int)$e['amount_paise']).'</td></tr>';$body.='</table></div><button>Reserve selected for manual transfer</button></form></section>';}
        $body.='<h2>Batches</h2><div class="tablewrap"><table><tr><th>ID</th><th>Creator</th><th>Amount</th><th>Status</th><th>Reference</th><th>Action</th></tr>';$rows=db()->query('SELECT p.*,c.name FROM payouts p JOIN creators c ON c.id=p.creator_id ORDER BY p.id DESC')->fetchAll();foreach($rows as $p){$body.='<tr><td>'.(int)$p['id'].'</td><td>'.e($p['name']).'</td><td>'.money((int)$p['amount_paise']).'</td><td>'.badge($p['state']).'</td><td>'.e($p['paid_reference']??'').'</td><td>';if($p['state']==='reserved')$body.='<form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="paid"><input type="hidden" name="payout_id" value="'.(int)$p['id'].'"><input name="reference" placeholder="Transfer ref" required><input type="date" name="date" required><button>Record paid</button></form><form method="post" class="actions">'.csrf_field().'<input type="hidden" name="action" value="failed"><input type="hidden" name="payout_id" value="'.(int)$p['id'].'"><input name="reason" placeholder="Confirmed failure reason"><button class="danger">Mark failed</button></form>';$body.='</td></tr>';}page('Payouts',$body.'</table></div>','admin');exit;
    }

    if($path==='/admin/reports' && $method==='GET'){
        AuthService::requireAdmin();$rows=db()->query('SELECT c.name,c.code_norm,
          (SELECT COUNT(*) FROM clicks cl WHERE cl.creator_id=c.id) clicks,
          (SELECT COUNT(*) FROM orders o WHERE o.creator_id=c.id) orders,
          (SELECT COUNT(*) FROM orders o WHERE o.creator_id=c.id AND o.status IN ("cancelled","expired","rto")) closed_orders,
          (SELECT COUNT(*) FROM orders o WHERE o.creator_id=c.id AND o.payment_status IN ("awaiting_payment","authorized")) unpaid_orders,
          COALESCE((SELECT SUM(FLOOR(ol.commission_base_paise*(ol.quantity-ol.quantity_returned)/ol.quantity)) FROM orders o JOIN order_lines ol ON ol.order_id=o.id WHERE o.creator_id=c.id AND o.fulfilment_status IN ("delivered","partially_returned")),0) delivered,
          COALESCE((SELECT SUM(ce.amount_paise) FROM commission_entries ce WHERE ce.creator_id=c.id AND ce.status<>"void"),0) net_commission
          FROM creators c ORDER BY c.name')->fetchAll();
        $body='<h1>Performance</h1><div class="tablewrap"><table><tr><th>Creator</th><th>Code</th><th>Clicks</th><th>Attributed orders</th><th>Cancelled/closed</th><th>Unpaid</th><th>Delivered value</th><th>Net commission</th></tr>';foreach($rows as $r)$body.='<tr><td>'.e($r['name']).'</td><td>'.e($r['code_norm']).'</td><td>'.(int)$r['clicks'].'</td><td>'.(int)$r['orders'].'</td><td>'.(int)$r['closed_orders'].'</td><td>'.(int)$r['unpaid_orders'].'</td><td>'.money((int)$r['delivered']).'</td><td>'.money((int)$r['net_commission']).'</td></tr>';page('Reports',$body.'</table></div><p class="small muted">Clicks, order states, delivered merchandise value and ledger totals are aggregated independently to avoid join multiplication. Campaign conversion is shown on each creator link row as clicks accrue.</p>','admin');exit;
    }

    if($path==='/admin/reconciliation' && $method==='GET'){
        AuthService::requireAdmin();$orders=db()->query('SELECT * FROM orders WHERE status LIKE "%exception%" OR payment_status="exception" OR fulfilment_status="awaiting_resolution" ORDER BY id DESC')->fetchAll();$events=db()->query('SELECT * FROM provider_events WHERE processed=0 AND attempts>0 ORDER BY id DESC LIMIT 50')->fetchAll();$body='<h1>Reconciliation</h1><h2>Order exceptions</h2>'.admin_orders_table($orders).'<h2>Unprocessed provider events</h2><div class="tablewrap"><table><tr><th>Event</th><th>Type</th><th>Attempts</th><th>Error</th></tr>';foreach($events as $e)$body.='<tr><td>'.e($e['event_id']).'</td><td>'.e($e['event_type']).'</td><td>'.(int)$e['attempts'].'</td><td>'.e($e['last_error']??'').'</td></tr>';page('Reconciliation',$body.'</table></div>','admin');exit;
    }

    if($path==='/creator' && $method==='GET'){
        $u=AuthService::requireCreator();$c=$u['creator'];$s=AffiliateService::creatorOverview((int)$c['id']);$body='<h1>Welcome, '.e($c['name']).'</h1><div class="statgrid">';foreach(['clicks'=>'Tracked clicks','orders'=>'Attributed orders','delivered_value'=>'Delivered sales','pending'=>'Pending earnings','payable'=>'Payable balance','paid'=>'Paid earnings'] as $k=>$l)$body.='<div class="stat"><span class="muted">'.e($l).'</span><b>'.(in_array($k,['clicks','orders'],true)?(int)$s[$k]:money((int)$s[$k])).'</b></div>';
        $body.='</div><div class="card"><h2>Your code</h2><p id="creator-code" class="copybox">'.e($c['code_norm']).'</p><p>Customer discount: '.((int)$c['discount_bps']/100).'% · Default commission: '.((int)$c['commission_bps']/100).'%</p><button type="button" onclick="copyText(\'creator-code\')">Copy code</button></div>';page('Creator dashboard',$body,'creator');exit;
    }

    if($path==='/creator/links'){
        $u=AuthService::requireCreator();$c=$u['creator'];
        if($method==='POST'){post_only();$link=AffiliateService::createLink((int)$c['id'],int_post('product_id'),int_post('variant_id')?:null,str_post('campaign'));flash('success','Link created: '.$link['url']);redirect('/creator/links');}
        $products=CatalogService::products();$body='<h1>Links & code</h1><section class="card"><h2>Create tracking link</h2><form method="post">'.csrf_field().'<label>Product</label><select name="product_id" id="link-product">';foreach($products as $p)$body.='<option value="'.(int)$p['id'].'">'.e($p['title']).'</option>';$body.='</select><label>Variant (optional)</label><select name="variant_id"><option value="">Any variant</option>';foreach($products as $p)foreach(CatalogService::variants((int)$p['id']) as $v)$body.='<option value="'.(int)$v['id'].'">'.e($p['title'].' — '.$v['option_value']).'</option>';$body.='</select><label>Campaign label</label><input name="campaign" maxlength="120" required placeholder="Tumbler Reel"><p><button>Create link</button></p></form></section><section class="card"><h2>Your links</h2><div class="tablewrap"><table><tr><th>Campaign</th><th>Product</th><th>Clicks</th><th>Orders</th><th>Conversion</th><th>Link</th></tr>';$st=db()->prepare('SELECT l.*,p.title,COUNT(cl.id) clicks,(SELECT COUNT(*) FROM orders o WHERE o.link_id=l.id) attributed_orders FROM links l JOIN products p ON p.id=l.product_id LEFT JOIN clicks cl ON cl.link_id=l.id WHERE l.creator_id=? GROUP BY l.id ORDER BY l.id DESC');$st->execute([(int)$c['id']]);foreach($st as $l){$url=app_url('/r/'.$l['token']);$body.='<tr><td>'.e($l['campaign']).'</td><td>'.e($l['title']).'</td><td>'.(int)$l['clicks'].'</td><td>'.(int)$l['attributed_orders'].'</td><td>'.((int)$l['clicks']===0?'—':number_format(((int)$l['attributed_orders']/(int)$l['clicks'])*100,1).'%').'</td><td><span id="link-'.(int)$l['id'].'" class="copybox">'.e($url).'</span><button type="button" class="secondary" onclick="copyText(\'link-'.(int)$l['id'].'\')">Copy</button></td></tr>';}page('Creator links',$body.'</table></div></section>','creator');exit;
    }

    if($path==='/creator/orders' && $method==='GET'){
        $u=AuthService::requireCreator();$cid=(int)$u['creator']['id'];$st=db()->prepare('SELECT o.id,o.public_ref,o.created_at,o.attribution_type,o.attribution_campaign,o.payment_status,o.fulfilment_status,ol.sku,ol.title,ol.quantity,ol.commission_amount_paise,ol.quantity_returned FROM orders o JOIN order_lines ol ON ol.order_id=o.id WHERE o.creator_id=? ORDER BY o.id DESC');$st->execute([$cid]);$body='<h1>Orders & earnings</h1><p class="muted">Only anonymized order references and your own attributed lines are shown.</p><div class="tablewrap"><table><tr><th>Order</th><th>Date</th><th>Source</th><th>Item</th><th>Qty</th><th>Status</th><th>Commission</th></tr>';foreach($st as $r)$body.='<tr><td>'.e(masked_order_ref($r)).'</td><td>'.e(display_datetime($r['created_at'])).'</td><td>'.e($r['attribution_type']==='coupon'?'code-only':($r['attribution_campaign']??'link')).'</td><td>'.e($r['sku']).' '.e($r['title']).'</td><td>'.(int)$r['quantity'].' ('.(int)$r['quantity_returned'].' returned)</td><td>'.badge($r['payment_status']).' '.badge($r['fulfilment_status']).'</td><td>'.money((int)$r['commission_amount_paise']).'</td></tr>';page('Creator orders',$body.'</table></div>','creator');exit;
    }

    if($path==='/creator/payouts' && $method==='GET'){
        $u=AuthService::requireCreator();$cid=(int)$u['creator']['id'];$body='<h1>Payout history</h1><div class="tablewrap"><table><tr><th>Batch</th><th>Amount</th><th>Status</th><th>Paid date</th><th>Reference</th></tr>';$st=db()->prepare('SELECT * FROM payouts WHERE creator_id=? ORDER BY id DESC');$st->execute([$cid]);foreach($st as $p)$body.='<tr><td>#'.(int)$p['id'].'</td><td>'.money((int)$p['amount_paise']).'</td><td>'.badge($p['state']).'</td><td>'.e($p['transfer_date']??'').'</td><td>'.e($p['paid_reference']??'').'</td></tr>';$body.='</table></div><div class="card"><h2>Current ledger</h2>';$st=db()->prepare('SELECT ce.*,o.public_ref,ol.sku FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id JOIN orders o ON o.id=ol.order_id WHERE ce.creator_id=? ORDER BY ce.id DESC');$st->execute([$cid]);$body.='<table><tr><th>Order</th><th>SKU</th><th>Event</th><th>Status</th><th>Amount</th></tr>';foreach($st as $e)$body.='<tr><td>'.e(masked_order_ref($e)).'</td><td>'.e($e['sku']).'</td><td>'.e($e['event_type']).'</td><td>'.badge($e['status']).'</td><td>'.money((int)$e['amount_paise']).'</td></tr>';page('Payouts',$body.'</table></div>','creator');exit;
    }

    if($path==='/creator/account'){
        $u=AuthService::requireCreator();
        if($method==='POST'){post_only();$old=str_post('current_password');$new=str_post('password');if(strlen($new)<10||!password_verify($old,$u['password_hash']))throw new InvalidArgumentException('Current password is wrong or new password is too short');db()->prepare('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([password_hash($new,PASSWORD_DEFAULT),(int)$u['id']]);AuthService::logout();flash('success','Password changed. Sign in again.');redirect('/login/creator');}
        page('Creator account','<section class="section"><div class="card"><h1>Account</h1><form method="post">'.csrf_field().'<label>Current password</label><input type="password" name="current_password" required><label>New password</label><input type="password" name="password" minlength="10" required><p><button>Change password</button></p></form><h2>Programme terms</h2><p>Commission becomes payable after confirmed delivery, expiry of the configured return window and COD collection where applicable. Payouts are recorded manually by the owner. Contact the owner for commercial terms.</p></div></section>','creator');exit;
    }

    http_response_code(404);page('Not found','<div class="empty"><h1>Page not found</h1><a class="btn" href="/">Go home</a></div>');
}catch(Throwable $e){
    if(db()->inTransaction())db()->rollBack();
    $code=$e instanceof InvalidArgumentException?400:500;http_response_code($code);
    $detail=($code===400 || env('APP_ENV')==='local') ? e($e->getMessage()) : 'The request could not be completed. The owner can review the application log for details.';
    page('Error','<div class="error"><h1>'.($code===400?'Please check the request':'Something went wrong').'</h1><p>'.$detail.'</p><p><a href="javascript:history.back()">Go back</a></p></div>');
}

function admin_orders_table(array $orders): string
{
    $h='<div class="tablewrap"><table><tr><th>Reference</th><th>Customer</th><th>Total</th><th>Payment</th><th>Fulfilment</th><th>Attribution</th><th></th></tr>';
    foreach($orders as $o){$creator='Direct';if($o['creator_id']){$st=db()->prepare('SELECT code_norm FROM creators WHERE id=?');$st->execute([(int)$o['creator_id']]);$creator=(string)($st->fetchColumn()?:'Creator');}
    $h.='<tr><td>'.e($o['public_ref']).'</td><td>'.e($o['customer_name']).'<br><span class="muted">'.e($o['email']).'</span></td><td>'.money((int)$o['total_paise']).'</td><td>'.badge($o['payment_status']).'</td><td>'.badge($o['fulfilment_status']).'</td><td>'.e($o['attribution_type']).'<br><span class="muted">'.e($creator).'</span></td><td><a href="/admin/orders/'.(int)$o['id'].'">Open</a></td></tr>';}
    return $h.'</table></div>';
}

function tracking_html(array $order): string
{
    $h='<section class="section"><h1>Order '.e($order['public_ref']).'</h1><p>Payment '.badge($order['payment_status']).' · Fulfilment '.badge($order['fulfilment_status']).'</p>';
    if($order['exception_reason'])$h.='<div class="warning">Your order is being reviewed by the seller. No action is required unless contacted.</div>';
    $h.=order_lines_html($order).'<div class="card"><h2>Status</h2><p>Placed: '.e(display_datetime($order['created_at'])).'<br>Paid: '.e(display_datetime($order['paid_at'])).'<br>Delivered: '.e(display_datetime($order['delivered_at'])).'</p></div></section>';
    return $h;
}

function admin_attach_media(int $adminId): void
{
    $productId=int_post('product_id');$variantId=int_post('variant_id')?:null;$alt=str_post('alt');$demo=isset($_POST['is_demo']);
    if(empty($_FILES['image'])||($_FILES['image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK) throw new InvalidArgumentException('Choose an image file');
    if((int)$_FILES['image']['size']>2*1024*1024) throw new InvalidArgumentException('Image must be 2 MB or smaller');
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($_FILES['image']['tmp_name']);$ext=match($mime){'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','image/svg+xml'=>'svg',default=>null};
    if(!$ext) throw new InvalidArgumentException('Only JPG, PNG, WebP or SVG images are allowed');
    $name='assets/uploads/'.bin2hex(random_bytes(12)).'.'.$ext;$dest=dirname(__DIR__).'/public/'.$name;
    if(!move_uploaded_file($_FILES['image']['tmp_name'],$dest)) throw new RuntimeException('Could not store image');
    AdminService::attachMedia($productId,$variantId,$name,$alt,$demo,$adminId);
}
