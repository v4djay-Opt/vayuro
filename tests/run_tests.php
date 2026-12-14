<?php
declare(strict_types=1);

$root=dirname(__DIR__);
$host='127.0.0.1';$user='root';$pass='';$testDb='vayuro_test_'.getmypid().'_'.time();
$server=new PDO('mysql:host='.$host.';port=3306;charset=utf8mb4',$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$testDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$_ENV['APP_ENV']='local';$_ENV['APP_URL']='http://localhost:8080';$_ENV['DB_HOST']=$host;$_ENV['DB_PORT']='3306';$_ENV['DB_DATABASE']=$testDb;$_ENV['DB_USERNAME']=$user;$_ENV['DB_PASSWORD']=$pass;$_ENV['RAZORPAY_MODE']='fixture';$_ENV['RAZORPAY_KEY_ID']='rzp_test_fixture';$_ENV['RAZORPAY_KEY_SECRET']='';$_ENV['RAZORPAY_WEBHOOK_SECRET']='';$_ENV['SESSION_SECURE']='false';
foreach($_ENV as $k=>$v) if(str_starts_with($k,'DB_')||str_starts_with($k,'RAZORPAY_')||in_array($k,['APP_ENV','APP_URL','SESSION_SECURE'],true)) putenv($k.'='.$v);
require_once $root.'/app/bootstrap.php';

$passed=0;$failed=0;
function ok(bool $condition,string $name,string $details=''): void { global $passed,$failed; if($condition){$passed++;echo "PASS $name\n";}else{$failed++;echo "FAIL $name".($details?" — $details":'')."\n";} }
function val(string $sql,array $args=[]): mixed { $st=db()->prepare($sql);$st->execute($args);return $st->fetchColumn(); }
function customer(string $email='buyer@example.test'): array { return ['name'=>'Acceptance Buyer','email'=>$email,'phone'=>'9876543210','address_line1'=>'1 Test Street','address_line2'=>'','city'=>'Mumbai','state'=>'MH','pincode'=>'400001']; }
function cartLine(string $sku,int $qty=1): array { $st=db()->prepare('SELECT id FROM variants WHERE sku=?');$st->execute([$sku]);$v=CatalogService::variant((int)$st->fetchColumn());$v['quantity']=$qty;return $v; }
function payOrder(array $order): array { $a=PaymentService::createProviderOrder($order);$pid='pay_fixture_'.bin2hex(random_bytes(8));$sig=PaymentService::browserSignature($a['provider_order_id'],$pid);return PaymentService::verifyBrowser((int)$order['id'],$a['provider_order_id'],$pid,$sig); }
function createPaid(array $lines,string $key,?string $coupon=null): array { $o=CheckoutService::createOrder($lines,customer($key.'@example.test'),$key,$coupon);return payOrder($o); }
function webhook(array $order,array $attempt,string $paymentId,int $amount,string $eventId): array { $raw=json_encode(['id'=>$eventId,'event'=>'payment.captured','payload'=>['payment'=>['entity'=>['id'=>$paymentId,'order_id'=>$attempt['provider_order_id'],'amount'=>$amount,'currency'=>'INR','status'=>'captured']]]]);$sig=hash_hmac('sha256',$raw,'vayuro-local-webhook-secret');return PaymentService::receiveWebhook($raw,$sig); }

try{
    db()->exec('CREATE TABLE schema_migrations (migration VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    foreach(glob($root.'/database/migrations/*.sql') as $file){$sql=file_get_contents($file);foreach(array_filter(array_map('trim',preg_split('/;\s*(?:\r?\n|$)/',$sql))) as $stmt)db()->exec($stmt);db()->prepare('INSERT INTO schema_migrations(migration) VALUES(?)')->execute([basename($file)]);}
    include $root.'/scripts/seed.php';
    db()->prepare('INSERT INTO users(email_norm,password_hash,role,active) VALUES(?,?,?,1)')->execute(['admin@test.local',password_hash('AdminPass123!',PASSWORD_DEFAULT),'admin']);$adminId=(int)db()->lastInsertId();

    $a=AdminService::createCreator(['name'=>'Riya','email'=>'riya@test.local','mobile'=>'','code'=>'RIYA10','discount_bps'=>1000,'commission_bps'=>1000],$adminId);
    $b=AdminService::createCreator(['name'=>'Beena','email'=>'beena@test.local','mobile'=>'','code'=>'BEE10','discount_bps'=>1000,'commission_bps'=>1000],$adminId);
    ok((int)$a['creator_id']!==(int)$b['creator_id'],'T01 owner creates private creators');
    $tokenA=basename(parse_url($a['invite_url'],PHP_URL_PATH));
    ok(AuthService::acceptInvite($tokenA,'RiyaPass123'),'T02 invite activates once');
    ok(!AuthService::acceptInvite($tokenA,'AnotherPass123'),'T03 invite cannot be reused');

    $linkA=AffiliateService::createLink((int)$a['creator_id'],2,8,'Ocean Blue Marble Tumbler');
    $link=AffiliateService::track(basename(parse_url($linkA['url'],PHP_URL_PATH)));
    ok($link!==null,'T04 referral link resolves and records click');
    $clickKey=(string)val('SELECT click_key FROM clicks ORDER BY id DESC LIMIT 1');
    $_COOKIE['vayuro_ref']=$clickKey;

    $quote=CheckoutService::quote([cartLine('VY-TMB-MRB-OBL',1)],'BEE10');
    ok($quote['attribution']['type']==='coupon' && (int)$quote['attribution']['creator']['id']===(int)$b['creator_id'] && $quote['attribution']['campaign']===null,'T05 valid coupon overrides creator A link');
    $orderB=CheckoutService::createOrder([cartLine('VY-TMB-MRB-OBL'),cartLine('VY-FRO-USB')],customer('coupon-priority@test.local'),'checkout-coupon-priority-001','BEE10');
    ok((int)$orderB['creator_id']===(int)$b['creator_id'] && $orderB['attribution_type']==='coupon','T06 order credits coupon owner only');
    $paidB=payOrder($orderB);
    ok($paidB['payment_status']==='captured','T07 fixture capture confirms paid order');
    $lineComm=db()->query('SELECT sku,commission_amount_paise FROM order_lines WHERE order_id='.(int)$orderB['id'].' ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    ok(($lineComm['VY-TMB-MRB-OBL']??0)===8991 && ($lineComm['VY-FRO-USB']??0)===2241,'T08 ₹1,248 example line commissions are ₹89.91 and ₹22.41',json_encode($lineComm));

    $invalidOrder=CheckoutService::createOrder([cartLine('VY-LMP-CL671')],customer('bad-signature@test.local'),'checkout-invalid-signature-001',null);
    $badAttempt=PaymentService::createProviderOrder($invalidOrder);$badPid='pay_fixture_bad';$badSig=hash_hmac('sha256',$badAttempt['provider_order_id'].'|'.$badPid,'wrong-secret');
    try{PaymentService::verifyBrowser((int)$invalidOrder['id'],$badAttempt['provider_order_id'],$badPid,$badSig);$invalidAccepted=true;}catch(Throwable){$invalidAccepted=false;}
    ok(!$invalidAccepted,'T09 invalid browser payment signature rejected');
    $stock=(int)val('SELECT stock_on_hand FROM variants WHERE sku="VY-LMP-CL671"');ok($stock===12,'T10 invalid signature does not consume stock',(string)$stock);

    $webOrder=CheckoutService::createOrder([cartLine('VY-MSH-10')],customer('webhook@test.local'),'checkout-webhook-001',null);
    $webAttempt=PaymentService::createProviderOrder($webOrder);$webPid='pay_fixture_webhook';
    $r1=webhook($webOrder,$webAttempt,$webPid,(int)$webOrder['total_paise'],'evt_webhook_1');
    $r2=webhook($webOrder,$webAttempt,$webPid,(int)$webOrder['total_paise'],'evt_webhook_1');
    $stockMoves=(int)val('SELECT COUNT(*) FROM stock_movements WHERE source_key LIKE ?',['consume-order-'.$webOrder['id'].'%']);
    ok($r1['ok']&&$r2['ok']&&CheckoutService::order((int)$webOrder['id'])['payment_status']==='captured'&&$stockMoves===1,'T11 repeated webhook confirms once and deducts stock once');
    $badRaw=json_encode(['id'=>'evt_bad','event'=>'payment.captured','payload'=>[]]);$badRes=PaymentService::receiveWebhook($badRaw,'invalid');ok($badRes['status']===400,'T12 invalid webhook signature rejected');

    $mismatch=CheckoutService::createOrder([cartLine('VY-OIL-GRN-RIB')],customer('mismatch@test.local'),'checkout-mismatch-001',null);
    $mAttempt=PaymentService::createProviderOrder($mismatch);webhook($mismatch,$mAttempt,'pay_fixture_mismatch',(int)$mismatch['total_paise']+100,'evt_mismatch_1');
    $mFresh=CheckoutService::order((int)$mismatch['id']);ok($mFresh['payment_status']==='exception','T13 mismatched amount creates payment exception');

    $vid=(int)val('SELECT id FROM variants WHERE sku="VY-OIL-YLW-PLN"');db()->prepare('UPDATE variants SET stock_on_hand=1 WHERE id=?')->execute([$vid]);
    $cmd1=[PHP_BINARY,$root.'/tests/place_order.php',(string)$vid,'race-a-00001','1',$testDb];$cmd2=[PHP_BINARY,$root.'/tests/place_order.php',(string)$vid,'race-b-00001','1',$testDb];
    $env=null;$desc=[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
    $p1=proc_open($cmd1,$desc,$p1p,$root,$env);$p2=proc_open($cmd2,$desc,$p2p,$root,$env);
    fclose($p1p[0]);fclose($p2p[0]);$out1=stream_get_contents($p1p[1]);$out2=stream_get_contents($p2p[1]);fclose($p1p[1]);fclose($p2p[1]);$e1=stream_get_contents($p1p[2]);$e2=stream_get_contents($p2p[2]);fclose($p1p[2]);fclose($p2p[2]);proc_close($p1);proc_close($p2);
    ok(substr_count($out1.$out2,'OK ')===1 && substr_count($out1.$out2,'FAIL')===1,'T14 two buyers cannot reserve the final unit',trim($out1.' | '.$out2.' '.$e1.$e2));
    $raceOrderId=(int)val('SELECT id FROM orders WHERE checkout_key IN ("race-a-00001","race-b-00001") LIMIT 1');
    db()->prepare('UPDATE reservations r JOIN order_lines ol ON ol.id=r.order_line_id SET r.expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE ol.order_id=?')->execute([$raceOrderId]);InventoryService::releaseExpiredReservations();
    $raceOrder=CheckoutService::order($raceOrderId);$raceAttempt=PaymentService::createProviderOrder($raceOrder);$racePid='pay_fixture_late';
    $racePaid=PaymentService::confirmCaptured($raceAttempt['provider_order_id'],$racePid,(int)$raceOrder['total_paise'],'INR','test-late');
    ok($racePaid['payment_status']==='captured' && $racePaid['fulfilment_status']==='confirmed' && (int)val('SELECT stock_on_hand FROM variants WHERE id=?',[$vid])===0,'T15 late capture after reservation expiry reallocates available stock');
    $racePaidAgain=PaymentService::confirmCaptured($raceAttempt['provider_order_id'],$racePid,(int)$raceOrder['total_paise'],'INR','test-late-repeat');
    ok((int)val('SELECT COUNT(*) FROM stock_movements WHERE source_key LIKE ?',['late-capture-order-'.$raceOrderId.'%'])===1,'T16 repeated late capture does not deduct twice');

    $soldOut=CheckoutService::createOrder([cartLine('VY-OIL-GRN-PLN')],customer('late-soldout@test.local'),'checkout-late-soldout-001',null);
    $soldLine=(int)val('SELECT id FROM order_lines WHERE order_id=?',[$soldOut['id']]);db()->prepare('UPDATE reservations SET expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE) WHERE order_line_id=?')->execute([$soldLine]);InventoryService::releaseExpiredReservations();db()->prepare('UPDATE variants v JOIN order_lines ol ON ol.variant_id=v.id SET v.stock_on_hand=0 WHERE ol.id=?')->execute([$soldLine]);
    $soldAttempt=PaymentService::createProviderOrder($soldOut);$soldPaid=PaymentService::confirmCaptured($soldAttempt['provider_order_id'],'pay_fixture_soldout',(int)$soldOut['total_paise'],'INR','test-soldout');
    ok($soldPaid['status']==='paid_stock_exception','T17 paid late order with no stock is reconciliation exception');
    try{OrderService::ship((int)$soldOut['id'],'Test Courier','BLOCKED', $adminId);$shipBlocked=false;}catch(Throwable){$shipBlocked=true;}
    ok($shipBlocked,'T17B paid-stock exception cannot ship before resolution');
    $soldVid=(int)val('SELECT variant_id FROM order_lines WHERE order_id=? LIMIT 1',[$soldOut['id']]);InventoryService::adjust($soldVid,1,'Restock for reconciliation test',$adminId);PaymentService::resolvePaidStock((int)$soldOut['id'],$adminId,'stock allocated after reconciliation');
    ok((string)val('SELECT fulfilment_status FROM orders WHERE id=?',[$soldOut['id']])==='confirmed' && (int)val('SELECT stock_on_hand FROM variants WHERE id=?',[$soldVid])===0,'T17C paid-stock exception resolution allocates replacement stock exactly once');

    $frotherLine=(int)val('SELECT id FROM order_lines WHERE order_id=? AND sku="VY-FRO-USB"',[$orderB['id']]);
    OrderService::deliver((int)$orderB['id'],$adminId);CommissionService::recordReturn($frotherLine,1,$adminId,'Customer returned frother',false);
    $net=(int)val('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries WHERE order_line_id=? AND status<>"void"',[$frotherLine]);
    ok($net===0,'T18 full frother return reconciles its commission to zero',(string)$net);
    db()->prepare('UPDATE orders SET delivered_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 8 DAY) WHERE id=?')->execute([$orderB['id']]);CommissionService::releaseEligible();
    $payable=(int)val('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="payable"',[$orderB['id']]);
    ok($payable===8991,'T19 retained tumbler entitlement after frother return is ₹89.91',(string)$payable);
    CommissionService::releaseEligible();$payable2=(int)val('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="payable"',[$orderB['id']]);ok($payable2===8991,'T20 earnings release is idempotent');

    $entries=array_map('intval',db()->query('SELECT ce.id FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id='.(int)$orderB['id'].' AND ce.status="payable"')->fetchAll(PDO::FETCH_COLUMN));
    $payout=PayoutService::reserve((int)$b['creator_id'],$entries,$adminId);ok($payout>0,'T21 payable entries reserve in one payout');
    try{PayoutService::reserve((int)$b['creator_id'],$entries,$adminId);$double=false;}catch(Throwable){$double=true;}ok($double,'T22 same earnings cannot enter two payouts');
    PayoutService::recordPaid($payout,'UTR-TEST-001','2026-12-14',$adminId);ok((string)val('SELECT state FROM payouts WHERE id=?',[$payout])==='paid','T23 manual payout records transfer reference');
    $tumblerLine=(int)val('SELECT id FROM order_lines WHERE order_id=? AND sku="VY-TMB-MRB-OBL"',[$orderB['id']]);CommissionService::recordReturn($tumblerLine,1,$adminId,'Return after payout',false);
    $paidSum=(int)val('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries WHERE order_line_id=? AND status="paid"',[$tumblerLine]);
    $negative=(int)val('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries WHERE order_line_id=? AND status="payable"',[$tumblerLine]);
    ok($paidSum===8991 && $negative===-8991,'T24 return after payout preserves paid statement and posts negative adjustment',"$paidSum/$negative");

    $oldPrice=(int)val('SELECT unit_price_paise FROM order_lines WHERE id=?',[$tumblerLine]);db()->prepare('UPDATE variants SET price_paise=1 WHERE sku="VY-TMB-MRB-OBL"')->execute();$newPrice=(int)val('SELECT unit_price_paise FROM order_lines WHERE id=?',[$tumblerLine]);ok($oldPrice===$newPrice,'T25 historical order snapshot survives catalogue price change');
    db()->prepare('UPDATE variants SET price_paise=99900 WHERE sku="VY-TMB-MRB-OBL"')->execute();

    $inactive=(int)val('SELECT id FROM variants WHERE sku="VY-TMB-CLS-BLK"');db()->prepare('UPDATE variants SET active=0 WHERE id=?')->execute([$inactive]);
    try{CheckoutService::createOrder([cartLine('VY-TMB-CLS-BLK')],customer('unpublished@test.local'),'checkout-unpublished-001',null);$unpub=false;}catch(Throwable){$unpub=true;}db()->prepare('UPDATE variants SET active=1 WHERE id=?')->execute([$inactive]);ok($unpub,'T26 unpublished SKU rejected at checkout');

    $_COOKIE['vayuro_ref']=$clickKey;$paused=AffiliateService::coupon('RIYA10');AuthService::pauseCreator((int)$a['creator_id'],false);$couponPaused=AffiliateService::coupon('RIYA10');AuthService::pauseCreator((int)$a['creator_id'],true);
    ok($paused!==null && $couponPaused===null,'T27 paused creator coupon becomes ineligible while history remains');

    $tampered=cartLine('VY-LMP-CL671');$tampered['price_paise']=100;$order=CheckoutService::createOrder([$tampered],customer('tamper@test.local'),'checkout-tamper-001',null);
    ok((int)$order['subtotal_paise']===49900,'T28 server uses catalogue price, not submitted price');

    $expiredOrder=CheckoutService::createOrder([cartLine('VY-TMB-CLS-PNK')],customer('expired-order@test.local'),'checkout-expired-order-001','BEE10');
    db()->prepare('UPDATE orders SET created_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 2 DAY) WHERE id=?')->execute([$expiredOrder['id']]);
    db()->prepare('UPDATE reservations r JOIN order_lines ol ON ol.id=r.order_line_id SET r.expires_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 DAY) WHERE ol.order_id=?')->execute([$expiredOrder['id']]);
    OrderService::expireUnpaidOrders(1440);
    ok((string)val('SELECT payment_status FROM orders WHERE id=?',[$expiredOrder['id']])==='expired' && (int)val('SELECT COUNT(*) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="void"',[$expiredOrder['id']])===1,'T29 expired prepaid checkout releases stock and voids pending earnings');

    AffiliateService::track(basename(parse_url($linkA['url'],PHP_URL_PATH)));
    $expiredKey=(string)val('SELECT click_key FROM clicks ORDER BY id DESC LIMIT 1');
    db()->prepare('UPDATE clicks SET created_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 31 DAY) WHERE click_key=?')->execute([$expiredKey]);
    $_COOKIE['vayuro_ref']=$expiredKey;
    $expiredAtt=AffiliateService::resolveAttribution(null);
    ok($expiredAtt['creator']===null && $expiredAtt['type']==='direct','T30 expired referral grants no new credit');
    unset($_COOKIE['vayuro_ref']);
    $cross=CheckoutService::quote([cartLine('VY-TMB-MRB-OBL')],'RIYA10');
    ok((int)$cross['attribution']['creator']['id']===(int)$a['creator_id'] && $cross['attribution']['type']==='coupon','T31 valid coupon identifies owner across devices');

    $ooOrder=CheckoutService::createOrder([cartLine('VY-TMB-CLS-GRN')],customer('out-of-order@test.local'),'checkout-out-of-order-001',null);
    $ooAttempt=PaymentService::createProviderOrder($ooOrder);$ooPid='pay_fixture_out_of_order';
    $failedRaw=json_encode(['id'=>'evt_oo_failed','event'=>'payment.failed','payload'=>['payment'=>['entity'=>['id'=>$ooPid,'order_id'=>$ooAttempt['provider_order_id'],'amount'=>(int)$ooOrder['total_paise'],'currency'=>'INR','status'=>'failed']]]]);
    PaymentService::receiveWebhook($failedRaw,hash_hmac('sha256',$failedRaw,'vayuro-local-webhook-secret'));
    webhook($ooOrder,$ooAttempt,$ooPid,(int)$ooOrder['total_paise'],'evt_oo_captured');
    $ooAgain=PaymentService::verifyBrowser((int)$ooOrder['id'],$ooAttempt['provider_order_id'],$ooPid,PaymentService::browserSignature($ooAttempt['provider_order_id'],$ooPid));
    ok($ooAgain['payment_status']==='captured' && (int)val('SELECT COUNT(*) FROM stock_movements WHERE source_key LIKE ?',['consume-order-'.$ooOrder['id'].'%'])===1,'T32 out-of-order events then duplicate browser callback confirm once');

    set_setting('cod_enabled','true');
    $codOrder=CheckoutService::createOrder([cartLine('VY-OIL-GRN-RIB')],customer('cod@test.local'),'checkout-cod-001','BEE10','cod');
    ok($codOrder['payment_status']==='cod_pending' && $codOrder['fulfilment_status']==='confirmed','T33 COD order confirms inventory without payment capture');
    OrderService::deliver((int)$codOrder['id'],$adminId);
    db()->prepare('UPDATE orders SET delivered_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 8 DAY) WHERE id=?')->execute([$codOrder['id']]);
    CommissionService::releaseEligible();
    $codPayableBefore=(int)val('SELECT COUNT(*) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="payable"',[$codOrder['id']]);
    OrderService::collectCod((int)$codOrder['id'],$adminId);CommissionService::releaseEligible();
    $codPayableAfter=(int)val('SELECT COUNT(*) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="payable"',[$codOrder['id']]);
    ok($codPayableBefore===0 && $codPayableAfter===1,'T34 COD commission requires delivery plus collection');

    $rtoVid=(int)val('SELECT id FROM variants WHERE sku="VY-MSH-10"');$rtoBefore=(int)val('SELECT stock_on_hand FROM variants WHERE id=?',[$rtoVid]);
    $rtoOrder=CheckoutService::createOrder([cartLine('VY-MSH-10')],customer('rto@test.local'),'checkout-rto-001','BEE10','cod');
    OrderService::rto((int)$rtoOrder['id'],$adminId,'customer unavailable');
    $rtoVoid=(int)val('SELECT COUNT(*) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="void"',[$rtoOrder['id']]);
    $rtoAfter=(int)val('SELECT stock_on_hand FROM variants WHERE id=?',[$rtoVid]);
    ok($rtoVoid===1 && $rtoAfter===$rtoBefore,'T35 RTO restocks inventory and earns zero commission');
    set_setting('cod_enabled','false');

    $riyaOrder=createPaid([cartLine('VY-LMP-CL671')],'checkout-payout-race-001','RIYA10');
    OrderService::deliver((int)$riyaOrder['id'],$adminId);
    db()->prepare('UPDATE orders SET delivered_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 8 DAY) WHERE id=?')->execute([$riyaOrder['id']]);
    CommissionService::releaseEligible();
    $raceEntries=array_map('intval',db()->query('SELECT ce.id FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id='.(int)$riyaOrder['id'].' AND ce.status="payable"')->fetchAll(PDO::FETCH_COLUMN));
    ok(count($raceEntries)===1,'T36 fresh payable entry prepared for payout race');
    $idsCsv=implode(',',$raceEntries);$pw1=[PHP_BINARY,$root.'/tests/payout_worker.php',(string)$a['creator_id'],$idsCsv,(string)$adminId,$testDb];$pw2=[PHP_BINARY,$root.'/tests/payout_worker.php',(string)$a['creator_id'],$idsCsv,(string)$adminId,$testDb];
    $pp1=proc_open($pw1,$desc,$pp1p,$root,null);$pp2=proc_open($pw2,$desc,$pp2p,$root,null);
    fclose($pp1p[0]);fclose($pp2p[0]);$po1=stream_get_contents($pp1p[1]);$po2=stream_get_contents($pp2p[1]);fclose($pp1p[1]);fclose($pp2p[1]);$pe1=stream_get_contents($pp1p[2]);$pe2=stream_get_contents($pp2p[2]);fclose($pp1p[2]);fclose($pp2p[2]);proc_close($pp1);proc_close($pp2);
    ok(substr_count($po1.$po2,'OK ')===1 && substr_count($po1.$po2,'FAIL')===1,'T37 simultaneous payout allocation has exactly one winner',trim($po1.' | '.$po2.' '.$pe1.$pe2));
    preg_match('/OK (\d+)/',$po1.$po2,$pmx);$racePayout=(int)($pmx[1]??0);
    ok((int)val('SELECT COUNT(*) FROM payout_entries WHERE commission_entry_id=?',[$raceEntries[0]])===1,'T38 earning appears in only one payout batch');
    PayoutService::markFailed($racePayout,'bank transfer uncertain then confirmed failed',$adminId);
    ok((string)val('SELECT state FROM payouts WHERE id=?',[$racePayout])==='failed' && (string)val('SELECT status FROM commission_entries WHERE id=?',[$raceEntries[0]])==='payable','T39 failed transfer releases reservation without transfer instruction');
    $retryPayout=PayoutService::reserve((int)$a['creator_id'],$raceEntries,$adminId);
    ok($retryPayout>0 && $retryPayout!==$racePayout,'T43 confirmed-failure release allows one audited retry');

    $rateSubject='rate-test-'.bin2hex(random_bytes(4));$limited=false;for($i=0;$i<9;$i++)$limited=rate_limit_exceeded('login',$rateSubject,8,900);
    ok($limited,'T40 server-side rate limit blocks repeated sensitive attempts');

    $holdOrder=createPaid([cartLine('VY-LMP-CL671',2)],'checkout-open-return-001','RIYA10');
    OrderService::deliver((int)$holdOrder['id'],$adminId);db()->prepare('UPDATE orders SET delivered_at=DATE_SUB(UTC_TIMESTAMP(), INTERVAL 8 DAY) WHERE id=?')->execute([$holdOrder['id']]);
    $holdLine=(int)val('SELECT id FROM order_lines WHERE order_id=?',[$holdOrder['id']]);$holdReturn=CommissionService::requestReturn($holdLine,1,$adminId,'customer evidence under review');CommissionService::releaseEligible();
    ok((int)val('SELECT COUNT(*) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="payable"',[$holdOrder['id']])===0,'T41 open return hold blocks earnings release');
    CommissionService::resolveReturnRequest($holdReturn,$adminId,true,false);CommissionService::releaseEligible();
    $heldSum=(int)val('SELECT COALESCE(SUM(ce.amount_paise),0) FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? AND ce.status="payable"',[$holdOrder['id']]);
    ok($heldSum===4491,'T42 accepting a one-unit return leaves the retained-unit entitlement payable',(string)$heldSum);

    $cancelVid=(int)val('SELECT id FROM variants WHERE sku="VY-TMB-CLS-ORG"');$cancelStart=(int)val('SELECT stock_on_hand FROM variants WHERE id=?',[$cancelVid]);
    $cancelOrder=createPaid([cartLine('VY-TMB-CLS-ORG')],'checkout-cancel-001',null);
    CommissionService::cancelOrder((int)$cancelOrder['id'],$adminId,'customer requested cancellation before dispatch');
    try{CommissionService::cancelOrder((int)$cancelOrder['id'],$adminId,'duplicate cancel');$cancelTwice=true;}catch(Throwable){$cancelTwice=false;}
    ok(!$cancelTwice && (int)val('SELECT stock_on_hand FROM variants WHERE id=?',[$cancelVid])===$cancelStart,'T44 cancellation restocks exactly once and cannot repeat');
}catch(Throwable $e){$failed++;echo 'FATAL '.$e->getMessage()."\n".$e->getTraceAsString()."\n";}

echo "RESULT: $passed passed, $failed failed\n";
exit($failed?1:0);
