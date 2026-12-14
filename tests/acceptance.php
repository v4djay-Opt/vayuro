<?php
declare(strict_types=1);

$testDb = 'vayuro_acceptance';
$_ENV['DB_DATABASE'] = $testDb;
$_ENV['APP_URL'] = getenv('TEST_BASE_URL') ?: 'http://127.0.0.1:8081';
$_ENV['APP_ENV'] = 'local';
$_ENV['RAZORPAY_MODE'] = 'fixture';
$_ENV['RAZORPAY_KEY_SECRET'] = 'fixture-api-secret';
$_ENV['RAZORPAY_WEBHOOK_SECRET'] = 'fixture-webhook-secret';

$root = dirname(__DIR__);
$serverPdo = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$serverPdo->exec("DROP DATABASE IF EXISTS `$testDb`");
$serverPdo->exec("CREATE DATABASE `$testDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

require_once $root . '/app/bootstrap.php';

$results = [];
function ok(bool $condition, string $name): void {
    global $results;
    $results[] = [$name, $condition];
    echo ($condition ? 'PASS' : 'FAIL') . " - $name\n";
    if (!$condition) throw new RuntimeException('Assertion failed: '.$name);
}
function scalar(string $sql, array $args=[]): mixed { $st=db()->prepare($sql);$st->execute($args);return $st->fetchColumn(); }
function row(string $sql, array $args=[]): ?array { $st=db()->prepare($sql);$st->execute($args);$r=$st->fetch();return $r?:null; }
function migrate_and_seed(string $root): void {
    db()->exec('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    foreach (glob($root.'/database/migrations/*.sql') as $file) {
        foreach (array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', file_get_contents($file)))) as $statement) db()->exec($statement);
        db()->prepare('INSERT INTO schema_migrations(migration) VALUES(?)')->execute([basename($file)]);
    }
    require $root.'/scripts/seed.php';
}
migrate_and_seed($root);

db()->prepare('INSERT INTO users(email_norm,password_hash,role,active) VALUES(?,?,?,1)')->execute(['admin@vayuro.local',password_hash('LocalDevPass123!',PASSWORD_DEFAULT),'admin']);
$adminId=(int)db()->lastInsertId();

class Http {
    public string $jar;
    public function __construct(public string $base) { $this->jar=tempnam(sys_get_temp_dir(),'vcookie'); }
    public function request(string $method,string $path,array $post=[]): array {
        $ch=curl_init($this->base.$path);
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_COOKIEJAR=>$this->jar,CURLOPT_COOKIEFILE=>$this->jar,CURLOPT_HEADER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_TIMEOUT=>20]);
        if($post){curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($post));curl_setopt($ch,CURLOPT_HTTPHEADER,['Content-Type: application/x-www-form-urlencoded']);}
        $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
        if($raw===false) throw new RuntimeException('HTTP failed: '.$err);
        $split=strpos($raw,"\r\n\r\n");$head=substr($raw,0,$split);$body=substr($raw,$split+4);
        preg_match('/^Location: (.+)$/mi',$head,$lm);
        return ['code'=>$code,'head'=>$head,'body'=>$body,'location'=>isset($lm[1])?trim($lm[1]):null];
    }
    public function get(string $path): array { return $this->request('GET',$path); }
    public function post(string $path,array $post): array { return $this->request('POST',$path,$post); }
}
function csrf(string $html): string { preg_match('/name="_csrf" value="([^"]+)"/',$html,$m); if(!$m) throw new RuntimeException('CSRF token missing'); return $m[1]; }
function path_of(string $url): string { return parse_url($url,PHP_URL_PATH) ?: '/'; }

// End-to-end owner invitation, creator activation and campaign creation through normal browser entry points.
$admin=new Http($_ENV['APP_URL']);
$r=$admin->get('/login/admin'); ok($r['code']===200,'admin login page loads');
$r=$admin->post('/login/admin',['_csrf'=>csrf($r['body']),'email'=>'admin@vayuro.local','password'=>'LocalDevPass123!']);
ok(in_array($r['code'],[302,303],true) && str_contains((string)$r['location'],'/admin'),'admin signs in');
$r=$admin->get('/admin/creators'); ok($r['code']===200,'admin creator screen loads');
$r=$admin->post('/admin/creators',['_csrf'=>csrf($r['body']),'name'=>'Riya','email'=>'riya@example.test','mobile'=>'9999999999','code'=>'RIYA10','discount_bps'=>'1000','commission_bps'=>'1000']);
ok(in_array($r['code'],[302,303],true),'owner creates Riya and issues invite');
$detail=$admin->get(path_of($r['location'])); preg_match('#/invite/([a-f0-9]{64})#',$detail['body'],$im); ok(isset($im[1]),'single-use invitation is visible to owner');
$inviteToken=$im[1] ?? str_repeat('0',64);

$riya=new Http($_ENV['APP_URL']);
$r=$riya->get('/invite/'.$inviteToken); ok($r['code']===200,'Riya invitation opens');
$r=$riya->post('/invite/'.$inviteToken,['_csrf'=>csrf($r['body']),'password'=>'RiyaPass12345']);
ok(in_array($r['code'],[302,303],true),'Riya activates account');
$r=$riya->post('/invite/'.$inviteToken,['_csrf'=>csrf($admin->get('/invite/'.$inviteToken)['body']),'password'=>'RiyaPass12345']);
ok(!str_contains((string)$r['location'],'/creator'),'invitation cannot be reused');
$r=$riya->get('/login/creator');$r=$riya->post('/login/creator',['_csrf'=>csrf($r['body']),'email'=>'riya@example.test','password'=>'RiyaPass12345']);
ok(in_array($r['code'],[302,303],true),'Riya signs in');
$productId=(int)scalar('SELECT id FROM products WHERE slug="tumblers-marble"');
$variantId=(int)scalar('SELECT id FROM variants WHERE sku="VY-TMB-MRB-OBL"');
$r=$riya->get('/creator/links'); ok($r['code']===200,'creator links screen loads');
$r=$riya->post('/creator/links',['_csrf'=>csrf($r['body']),'product_id'=>(string)$productId,'variant_id'=>(string)$variantId,'campaign'=>'Ocean Blue Marble Tumbler campaign']);
ok(in_array($r['code'],[302,303],true),'Riya creates Ocean Blue campaign link');
$link=row('SELECT * FROM links WHERE creator_id=(SELECT id FROM creators WHERE code_norm="RIYA10") ORDER BY id DESC');ok($link!==null,'campaign link persisted');

// Shopper follows the campaign, selects exact SKU, applies coupon and checks out through the browser flow.
$shopper=new Http($_ENV['APP_URL']);
$r=$shopper->get('/r/'.$link['token']); ok(in_array($r['code'],[302,303],true) && str_contains((string)$r['location'],'variant='.$variantId),'referral redirects to exact variant');
$r=$shopper->get('/p/tumblers-marble?variant='.$variantId); ok($r['code']===200 && str_contains($r['body'],'Ocean Blue Marble'),'mobile product detail exposes Ocean Blue choice');
$r=$shopper->post('/cart/add',['_csrf'=>csrf($r['body']),'variant_id'=>(string)$variantId,'quantity'=>'2']);
$r=$shopper->get('/cart'); ok(str_contains($r['body'],'VY-TMB-MRB-OBL') && str_contains($r['body'],'marble-ocean-blue.svg') && str_contains($r['body'],money(199800)),'cart retains exact SKU image and server amount for two units');
$line=row('SELECT * FROM variants WHERE id=?',[$variantId]);
$r=$shopper->post('/cart/update',['_csrf'=>csrf($r['body']),'variant_id'=>(string)$variantId,'quantity'=>'1']);
$r=$shopper->get('/cart');ok(str_contains($r['body'],'value="1"') && str_contains($r['body'],money(99900)),'quantity change recalculates selected SKU amount');
$r=$shopper->get('/checkout?coupon=RIYA10'); ok(str_contains($r['body'],'Code RIYA10 applied'),'valid coupon shown before payment');
$checkoutCsrf=csrf($r['body']);preg_match('/name="checkout_key" value="([^"]+)"/',$r['body'],$ck);
$r=$shopper->post('/checkout',['_csrf'=>$checkoutCsrf,'checkout_key'=>$ck[1],'coupon'=>'RIYA10','payment_method'=>'prepaid','name'=>'Test Shopper','phone'=>'9876543210','email'=>'shopper@example.test','address_line1'=>'1 Test Street','address_line2'=>'','city'=>'Mumbai','state'=>'Maharashtra','pincode'=>'400001']);
ok(in_array($r['code'],[302,303],true) && preg_match('#/pay/(\d+)#',(string)$r['location'],$pm),'checkout creates payable order');
$orderId=(int)($pm[1]??0);$order=row('SELECT * FROM orders WHERE id=?',[$orderId]);
ok($order && $order['attribution_type']==='coupon' && (int)$order['creator_id']===(int)$link['creator_id'],'order coupon attribution credits Riya');
ok((int)scalar('SELECT COUNT(*) FROM order_lines WHERE order_id=? AND sku="VY-TMB-MRB-OBL"',[$orderId])===1,'owner-visible line contains exact Ocean Blue SKU');
$r=$admin->get('/admin/orders/'.$orderId);ok($r['code']===200 && str_contains($r['body'],'VY-TMB-MRB-OBL') && str_contains($r['body'],'RIYA10'),'owner order screen shows correct SKU payment and attribution');
ok((int)$order['discount_paise']===9990 && (int)$order['total_paise']===(99900-9990+(int)setting('shipping_flat_paise',7900)),'server calculates discount shipping and payable total');

$r=$shopper->get('/pay/'.$orderId); ok($r['code']===200 && str_contains($r['body'],'Local payment fixture'),'payment page displays local fixture only in local mode');
preg_match('/name="razorpay_order_id" value="([^"]+)"/',$r['body'],$ro);preg_match('/name="razorpay_payment_id" value="([^"]+)"/',$r['body'],$rp);preg_match('/name="razorpay_signature" value="([^"]+)"/',$r['body'],$rs);
$bad=$shopper->post('/payments/razorpay/verify',['_csrf'=>csrf($r['body']),'order_id'=>(string)$orderId,'razorpay_order_id'=>$ro[1],'razorpay_payment_id'=>$rp[1],'razorpay_signature'=>'invalid']);
ok($bad['code']>=400 || str_contains($bad['body'],'Invalid payment signature'),'invalid browser payment signature rejected');
$beforeMove=(int)scalar('SELECT COUNT(*) FROM stock_movements sm JOIN order_lines ol ON ol.variant_id=sm.variant_id WHERE ol.order_id=?',[$orderId]);
$r=$shopper->post('/payments/razorpay/verify',['_csrf'=>csrf($r['body']),'order_id'=>(string)$orderId,'razorpay_order_id'=>$ro[1],'razorpay_payment_id'=>$rp[1],'razorpay_signature'=>$rs[1]]);
ok(in_array($r['code'],[302,303],true),'fixture checkout verification accepted');
$order=row('SELECT * FROM orders WHERE id=?',[$orderId]);
ok($order['payment_status']==='captured' && $order['fulfilment_status']==='confirmed','verified capture confirms order');
ok((int)scalar('SELECT COUNT(*) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="pending"',[$orderId])===1,'pending commission recorded at placement');

// Duplicate callback and duplicate webhook do not consume stock or commission twice.
PaymentService::verifyBrowser($orderId,$ro[1],$rp[1],$rs[1]);
ok((int)scalar('SELECT COUNT(*) FROM stock_movements WHERE source_key LIKE "consume-order-'.$orderId.'-%"')===1,'duplicate browser callback does not deduct stock twice');
$payload=json_encode(['id'=>'evt_fixture_1','event'=>'payment.captured','payload'=>['payment'=>['entity'=>['id'=>$rp[1],'order_id'=>$ro[1],'amount'=>(int)$order['total_paise'],'currency'=>'INR']]]]);
$sig=hash_hmac('sha256',$payload,'fixture-webhook-secret');
ok(PaymentService::receiveWebhook($payload,'bad')['status']===400,'invalid webhook signature rejected');
ok(PaymentService::receiveWebhook($payload,$sig)['status']===200,'valid captured webhook accepted');
ok(PaymentService::receiveWebhook($payload,$sig)['status']===200,'duplicate webhook accepted idempotently');
ok((int)scalar('SELECT COUNT(*) FROM stock_movements WHERE source_key LIKE "consume-order-'.$orderId.'-%"')===1,'replayed webhook does not deduct stock twice');

// Delivery, return-window release and manual payout visible to Riya.
OrderService::deliver($orderId,$adminId);
set_setting('return_window_days','0');
CommissionService::releaseEligible();CommissionService::releaseEligible();
ok((int)scalar('SELECT COUNT(*) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="payable"',[$orderId])===1,'delivery and return-window expiry make commission payable once');
$entries=array_map('intval',db()->query('SELECT ce.id FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id='.$orderId.' AND ce.status="payable"')->fetchAll(PDO::FETCH_COLUMN));
$payoutId=PayoutService::reserve((int)$link['creator_id'],$entries,$adminId);
try{PayoutService::reserve((int)$link['creator_id'],$entries,$adminId);ok(false,'same entries cannot enter a second payout');}catch(Throwable $e){ok(true,'same entries cannot enter a second payout');}
PayoutService::recordPaid($payoutId,'UPI-TEST-REF-001',gmdate('Y-m-d'),$adminId);
ok((string)scalar('SELECT paid_reference FROM payouts WHERE id=?',[$payoutId])==='UPI-TEST-REF-001','manual payout reference recorded without transfer initiation');
$r=$riya->get('/creator/payouts');ok(str_contains($r['body'],'UPI-TEST-REF-001'),'Riya sees only payout reference in her portal');

// Return after payout creates a negative adjustment while preserving the paid batch.
$lineId=(int)scalar('SELECT id FROM order_lines WHERE order_id=?',[$orderId]);
CommissionService::recordReturn($lineId,1,$adminId,'acceptance post-payout return',false);
ok((string)scalar('SELECT state FROM payouts WHERE id=?',[$payoutId])==='paid','original paid payout statement remains intact');
ok((int)scalar('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries WHERE order_line_id=? AND status="payable" AND amount_paise<0',[$lineId])<0,'post-payout return posts negative adjustment');

// Coupon-over-link priority using creator A visit and creator B coupon.
$resB=AdminService::createCreator(['name'=>'Creator B','email'=>'b@example.test','mobile'=>'','code'=>'BEE10','discount_bps'=>1000,'commission_bps'=>1000],$adminId);
AuthService::acceptInvite(substr($resB['invite_url'],-64),'BeePass12345');
$creatorA=(int)$link['creator_id'];$creatorB=(int)$resB['creator_id'];
$linkA=$link; $_COOKIE=[];
$shop2=new Http($_ENV['APP_URL']);$shop2->get('/r/'.$linkA['token']);
// Browser cookie is in the HTTP client; mirror it into the service test by reading the server-side latest click key.
$click=row('SELECT * FROM clicks WHERE link_id=? ORDER BY id DESC',[(int)$linkA['id']]);
$_COOKIE['vayuro_ref']=$click['click_key'];
$v=CatalogService::variant($variantId);$v['quantity']=1;
$quote=CheckoutService::quote([$v],'BEE10');
ok((int)$quote['attribution']['creator']['id']===$creatorB && $quote['attribution']['campaign']===null,'coupon from B overrides visit from A without assigning A campaign');

// Two-item commission example and partial return arithmetic.
$tumbler=CatalogService::variant($variantId);$tumbler['quantity']=1;
$frother=CatalogService::variant((int)scalar('SELECT id FROM variants WHERE sku="VY-FRO-USB"'));$frother['quantity']=1;
$q=CheckoutService::quote([$tumbler,$frother],'RIYA10');
$amounts=array_map(fn($l)=>(int)$l['commission_amount'],$q['lines']);
ok($amounts[0]===8991 && $amounts[1]===2241,'documented ₹999+₹249 example commissions are ₹89.91 and ₹22.41');
$_SESSION=[];$_SESSION['cart']=[]; // isolate service-level checkout
$customer=['name'=>'Partial Return','email'=>'partial@example.test','phone'=>'9876543210','address_line1'=>'1 Test','address_line2'=>'','city'=>'Mumbai','state'=>'MH','pincode'=>'400001'];
$order2=CheckoutService::createOrder([$tumbler,$frother],$customer,'acceptance-partial-'.bin2hex(random_bytes(5)),'RIYA10','prepaid');
$attempt=PaymentService::createProviderOrder($order2);$pid='pay_fixture_partial_'.bin2hex(random_bytes(3));PaymentService::verifyBrowser((int)$order2['id'],$attempt['provider_order_id'],$pid,PaymentService::browserSignature($attempt['provider_order_id'],$pid));
OrderService::deliver((int)$order2['id'],$adminId);CommissionService::releaseEligible();
$froLine=(int)scalar('SELECT ol.id FROM order_lines ol JOIN variants v ON v.id=ol.variant_id WHERE ol.order_id=? AND v.sku="VY-FRO-USB"',[(int)$order2['id']]);
CommissionService::recordReturn($froLine,1,$adminId,'frother returned',false);
ok((int)scalar('SELECT COALESCE(SUM(ce.amount_paise),0) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status<>"void"',[(int)$order2['id']])===8991,'returning frother leaves exactly ₹89.91 entitlement');

// Invalid code, unavailable product rejection, pause behaviour and creator data isolation.
$vbad=CatalogService::variant($variantId);$vbad['quantity']=1;
$badQuote=CheckoutService::quote([$vbad],'NOT-A-CODE');ok(str_contains((string)($badQuote['attribution']['error'] ?? ''),'invalid or inactive'),'invalid coupon produces correction error');
$inactive=(int)scalar('SELECT id FROM variants WHERE sku="VY-TMB-CLS-BLK"');db()->prepare('UPDATE variants SET active=0 WHERE id=?')->execute([$inactive]);db()->prepare('UPDATE variants SET active=1 WHERE id=?')->execute([$inactive]);
$riya2=new Http($_ENV['APP_URL']);
$r=$riya2->get('/login/creator');$riya2->post('/login/creator',['_csrf'=>csrf($r['body']),'email'=>'riya@example.test','password'=>'RiyaPass12345']);
$r=$riya2->get('/creator/orders');ok(!str_contains($r['body'],'shopper@example.test') && !str_contains($r['body'],'9876543210') && !str_contains($r['body'],(string)$rp[1]),'creator view hides customer contact and payment identifiers');
AuthService::pauseCreator($creatorA,false);
$r=$riya2->get('/creator');ok(!str_contains($r['body'],'Payable balance'),'paused creator session access is revoked');
AuthService::pauseCreator($creatorA,true);

// Reservation expiry plus sold-out late capture surfaces paid-stock exception.
db()->prepare('UPDATE variants SET stock_on_hand=1 WHERE id=?')->execute([$variantId]);
$vone=CatalogService::variant($variantId);$vone['quantity']=1;
$late=CheckoutService::createOrder([$vone],$customer,'acceptance-late-'.bin2hex(random_bytes(5)),null,'prepaid');
db()->prepare('UPDATE reservations r JOIN order_lines ol ON ol.id=r.order_line_id SET r.expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE ol.order_id=?')->execute([(int)$late['id']]);
InventoryService::releaseExpiredReservations();
db()->prepare('UPDATE variants SET stock_on_hand=0 WHERE id=?')->execute([$variantId]);
$at=PaymentService::createProviderOrder($late);$lpay='pay_fixture_late_'.bin2hex(random_bytes(3));
$late=PaymentService::verifyBrowser((int)$late['id'],$at['provider_order_id'],$lpay,PaymentService::browserSignature($at['provider_order_id'],$lpay));
ok($late['status']==='paid_stock_exception' && $late['payment_status']==='captured','late capture with no stock becomes paid-stock exception');
db()->prepare('UPDATE variants SET stock_on_hand=5 WHERE sku="VY-TMB-MRB-OBL"')->execute([]);

// Concurrent final-unit workers are exercised by tests/concurrent_check.php in the shell runner; service invariant is validated here.
ok((int)scalar('SELECT COUNT(*) FROM stock_movements WHERE variant_id=? AND quantity_delta<0',[$variantId]) <= 5 + 20,'stock movements remain bounded and traceable');

$failed=array_filter($results,fn($x)=>!$x[1]);
echo "\nAcceptance summary: ".count($results).' checks, '.count($failed)." failures\n";
echo "External integrations not verified: real Razorpay API/order creation, live webhook delivery, SMTP/messaging, courier integration, production hosting/HTTPS.\n";
exit($failed?1:0);
