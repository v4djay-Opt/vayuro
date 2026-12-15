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
    header('Cache-Control: private, no-store');
    if(str_starts_with($path,'/admin')){
        require_once dirname(__DIR__).'/app/shop_admin.php';
        if($path==='/admin/settings/payments'){
            require_once dirname(__DIR__).'/app/payment_admin.php';
            payment_admin_route($method);
        }
        desk_routes($path,$method);
    }
    help_routes($path,$method);
    basket_routes($path,$method);
    if($path==='/' && $method==='GET'){
        page('Home',browse(CatalogService::products(),'Shop all',true));exit;
    }

    if(($path==='/shop' || $path==='/wishlist') && $method==='GET'){
        $title=$path==='/wishlist'?'Wishlist':'Shop all';
        page($title,browse(CatalogService::products(),$title,false,$path==='/wishlist'));exit;
    }

    if(preg_match('#^/collection/([a-z0-9-]+)$#',$path,$m) && $method==='GET'){
        $products=CatalogService::products($m[1]);
        $title=catalog_categories()[$m[1]]??ucwords(str_replace('-',' ',$m[1]));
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
        $_SESSION['recent']=array_slice(array_unique(array_merge([$p['slug']],$_SESSION['recent']??[])),0,6);
        page($p['title'].' – '.$first['option_value'],$body,'public',$p+['cover'=>$first]);exit;
    }

    if($path==='/checkout' && $method==='GET'){
        $items=CartService::detailed();
        if(!$items)redirect('/cart');
        if(isset($_GET['coupon']))$_SESSION['promo']=substr(get_text('coupon'),0,80);
        page('Checkout',checkout_view($items));exit;
    }
    if($path==='/checkout' && $method==='POST'){
        post_only();
        enforce_rate_limit('checkout','guest',20,900);
        if(empty($_SESSION['checkout_key']) || !hash_equals($_SESSION['checkout_key'],str_post('checkout_key'))){
            flash('error','Please review your current bag before placing an order.');
            redirect('/cart');
        }
        $_SESSION['checkout_draft']=array_intersect_key($_POST,array_flip(['name','phone','email','address_line1','address_line2','city','state','pincode','payment_method']));
        try {
            $payment=str_post('payment_method');
            if(!in_array($payment,['cod','prepaid'],true) || ($payment==='cod' && !PaymentSettings::cod()) || ($payment==='prepaid' && !PaymentSettings::online()))throw new InvalidArgumentException('Choose an available payment method.');
            [$ok,$msg]=pin_result(str_post('pincode'));
            if($ok===false)throw new InvalidArgumentException($msg);
            $items=CartService::detailed();
            if(!$items)redirect('/cart');
            if(isset($_POST['reviewed']) && !hash_equals(bag_stamp(vquote($items)),str_post('reviewed')))
                throw new InvalidArgumentException('Your bag or discount changed. Review your updated total and try again.');
            $order=CheckoutService::createOrder($items,$_POST,$_SESSION['checkout_key'],$_SESSION['promo']??null,$payment);
        }catch(InvalidArgumentException $e){
            flash('error',$e->getMessage());redirect('/checkout');
        }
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
            $key=PaymentSettings::profile(PaymentService::attemptMode($attempt))['id'];$body.='<script src="https://checkout.razorpay.com/v1/checkout.js"></script><form id="rzp-form" method="post" action="/payments/razorpay/verify">'.csrf_field().'<input type="hidden" name="order_id" value="'.(int)$order['id'].'"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_signature"></form><button id="rzp-button">Pay securely with Razorpay</button><script>document.getElementById("rzp-button").onclick=function(e){e.preventDefault();var o={key:"'.e($key).'",amount:"'.(int)$order['total_paise'].'",currency:"INR",name:"VAYURO",description:"Order '.e($order['public_ref']).'",order_id:"'.e($attempt['provider_order_id']).'",handler:function(r){var f=document.getElementById("rzp-form");f.razorpay_order_id.value=r.razorpay_order_id;f.razorpay_payment_id.value=r.razorpay_payment_id;f.razorpay_signature.value=r.razorpay_signature;f.submit()},prefill:{name:"'.e($order['customer_name']).'",email:"'.e($order['email']).'",contact:"'.e($order['phone']).'"},theme:{color:"#54273b"}};new Razorpay(o).open()}</script>';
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
        page('Track order',store_help_page(true));exit;
    }

    if($path==='/track/lookup' && $method==='POST'){
        post_only();$ref=strtoupper(str_post('public_ref'));enforce_rate_limit('track_lookup',$ref,10,900);$order=CheckoutService::orderByPublic($ref);
        if(!$order || strtolower($order['email'])!==strtolower(str_post('email')) || preg_replace('/\D/','',$order['phone'])!==preg_replace('/\D/','',str_post('phone'))){http_response_code(403);page('Track order','<div class="error">We could not verify those order details. <a class="under" href="/track">Try again</a></div>');exit;}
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

    if($path==='/admin/settings'){
        $admin=AuthService::requireAdmin();
        if($method==='POST'){post_only();foreach(['attribution_window_days','reservation_minutes','prepaid_expiry_minutes','return_window_days','shipping_flat_paise','free_shipping_threshold_paise'] as $k)set_setting($k,str_post($k,setting($k,'')));audit($admin['id'],'settings_updated','settings','commercial',[]);flash('success','Settings saved');redirect('/admin/settings');}
        $keys=['attribution_window_days'=>'Attribution window days','reservation_minutes'=>'Stock reservation minutes','prepaid_expiry_minutes'=>'Expire unpaid prepaid checkout after minutes','return_window_days'=>'Return window days','shipping_flat_paise'=>'Flat shipping (paise)','free_shipping_threshold_paise'=>'Free shipping threshold (paise)'];$body='<div class="desk-title"><h1>Settings</h1><a class="btn" href="/admin/settings/payments">Payments →</a></div><section class="card"><h2>Payment methods</h2><p>Manage Razorpay credentials, webhooks and cash on delivery.</p><a href="/admin/settings/payments">Manage payments →</a></section><h2 style="margin-top:22px">Commercial settings</h2><form method="post" class="card">'.csrf_field();foreach($keys as $k=>$label)$body.='<label>'.e($label).'</label><input name="'.e($k).'" value="'.e(setting($k,'')).'">';$body.='<p><button>Save settings</button></p></form>';page('Settings',$body,'admin');exit;
    }

    if($path==='/admin/orders' && $method==='GET'){
        AuthService::requireAdmin();$q=trim((string)($_GET['q']??''));$where='';$args=[];if($q!==''){$where='WHERE public_ref LIKE ? OR email LIKE ? OR phone LIKE ?';$args=["%$q%","%$q%","%$q%"];}
        $st=db()->prepare('SELECT * FROM orders '.$where.' ORDER BY id DESC LIMIT 100');$st->execute($args);$body='<h1>Orders</h1><form method="get" class="actions"><input name="q" value="'.e($q).'" placeholder="Reference, email or phone"><button class="secondary">Search</button></form>'.admin_orders_table($st->fetchAll());page('Orders',$body,'admin');exit;
    }

    if(preg_match('#^/admin/orders/(\d+)$#',$path,$m)){
        require_once dirname(__DIR__).'/app/order_admin.php';
        $admin=AuthService::requireAdmin();$order=CheckoutService::order((int)$m[1]);if(!$order) throw new RuntimeException('Order not found');
        if($method==='POST'){
            post_only();$action=str_post('action');
            try{
            order_guard($order,$action);
            if($action==='ship')OrderService::ship((int)$order['id'],str_post('courier'),str_post('tracking_ref'),(int)$admin['id']);
            elseif($action==='deliver')OrderService::deliver((int)$order['id'],(int)$admin['id']);
            elseif($action==='collect_cod')OrderService::collectCod((int)$order['id'],(int)$admin['id']);
            elseif($action==='cancel')CommissionService::cancelOrder((int)$order['id'],(int)$admin['id'],str_post('reason'));
            elseif($action==='rto')OrderService::rto((int)$order['id'],(int)$admin['id'],str_post('reason'));
            elseif($action==='return'){if(str_post('return_mode','received')==='requested')CommissionService::requestReturn(int_post('order_line_id'),int_post('quantity'),(int)$admin['id'],str_post('reason'));else CommissionService::recordReturn(int_post('order_line_id'),int_post('quantity'),(int)$admin['id'],str_post('reason'),isset($_POST['restock']));}
            elseif($action==='resolve_return')CommissionService::resolveReturnRequest(int_post('return_id'),(int)$admin['id'],str_post('decision')==='accept',isset($_POST['restock']));
            elseif($action==='refund')OrderService::recordRefund((int)$order['id'],(int)round(((float)str_post('amount'))*100),str_post('provider_refund_id'),'manual_recorded',str_post('reason'),(int)$admin['id']);
            elseif($action==='resolve'){if($order['status']==='paid_stock_exception')PaymentService::resolvePaidStock((int)$order['id'],(int)$admin['id'],str_post('note'));else OrderService::resolveException((int)$order['id'],(int)$admin['id'],str_post('note'));}
            flash('success','Order updated. Check customer updates for the email status.');
            }catch(InvalidArgumentException $e){
                if(db()->inTransaction())db()->rollBack();
                flash('error',$e->getMessage());
            }catch(Throwable $e){
                if(db()->inTransaction())db()->rollBack();
                error_log('Vayuro order update failed for order '.(int)$order['id'].' ('.$e->getCode().')');
                flash('error','Could not complete the change. Review the order, tracking details and any existing refund reference.');
            }
            redirect('/admin/orders/'.(int)$order['id']);
        }
        $creator='Direct';if($order['creator_id']){$st=db()->prepare('SELECT name,code_norm FROM creators WHERE id=?');$st->execute([(int)$order['creator_id']]);$c=$st->fetch();$creator=$c?e($c['name']).' ('.e($c['code_norm']).')':'Unknown';}
        $body='<h1>Order '.e($order['public_ref']).'</h1><p>Payment '.badge($order['payment_status']).' · Fulfilment '.badge($order['fulfilment_status']).' · Attribution '.e($order['attribution_type']).' · '.$creator.'</p>';if($order['exception_reason'])$body.='<div class="error">'.e($order['exception_reason']).'</div>';
        $rst=db()->prepare('SELECT r.*,ol.sku FROM return_lines r JOIN order_lines ol ON ol.id=r.order_line_id WHERE ol.order_id=? AND r.state="requested" ORDER BY r.id');$rst->execute([(int)$order['id']]);$openReturns=$rst->fetchAll();
        $body.=order_lines_html($order,true).admin_mail_panel($order).admin_order_controls($order,$openReturns);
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

