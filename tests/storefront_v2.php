<?php
declare(strict_types=1);
// Offline suite. No credentials, file database, network or production orders.
if(PHP_SAPI!=='cli')exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
function selected(bool $v):string{return $v?' selected':'';}
function checked(bool $v):string{return $v?' checked':'';}
function str_post(string $k):string{return trim($_POST[$k]??'');}
function int_post(string $k):int{return (int)($_POST[$k]??0);}
function post_only():void{require_csrf();}
function verify(bool $condition,string $label):void{
    if(!$condition)throw new RuntimeException('Failed: '.$label);
    echo "OK  $label\n";
}
set_error_handler(function($n,$m,$f,$l){throw new ErrorException($m,0,$n,$f,$l);});
ob_start();
session_start();
$root=dirname(__DIR__);
$_SERVER['REQUEST_URI']='/';
$_SERVER['REQUEST_METHOD']='GET';
$_SESSION=[];$_COOKIE=[];$_GET=[];
$_ENV['APP_ENV']='local';$_ENV['APP_URL']='http://localhost:8090';$_ENV['RAZORPAY_MODE']='fixture';
$_ENV['ORDER_MAIL_MODE']='preview';
require_once $root.'/app/order_admin.php';
class TestConnection extends PDO {
    public function query(string $query,?int $fetchMode=null,mixed ...$args):PDOStatement|false{
        return parent::query(str_replace('UTC_TIMESTAMP()','CURRENT_TIMESTAMP',$query),$fetchMode,...$args);
    }
    public function prepare(string $query,array $options=[]):PDOStatement|false{
        $query=str_replace(['INSERT IGNORE',' FOR UPDATE','DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE)'],['INSERT OR IGNORE','','datetime("now","+15 minutes")'],$query);
        return parent::prepare(str_replace(['GREATEST(','UTC_TIMESTAMP()'],['MAX(','CURRENT_TIMESTAMP'],$query),$options);
    }
}
$mem=new TestConnection('sqlite::memory:',null,null,[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
(new ReflectionProperty(Database::class,'pdo'))->setValue(null,$mem);
$mem->exec("CREATE TABLE settings(setting_key TEXT PRIMARY KEY,setting_value TEXT);
CREATE TABLE products(id INTEGER PRIMARY KEY,slug TEXT,title TEXT,subtitle TEXT,family TEXT,specifications TEXT,box_contents TEXT,description TEXT,active INT DEFAULT 1,coupon_eligible INT DEFAULT 1,commission_eligible INT DEFAULT 1,featured_order INT DEFAULT 1);
CREATE TABLE variants(id INTEGER PRIMARY KEY,product_id INT,sku TEXT,option_name TEXT,option_value TEXT,price_paise INT,mrp_paise INT,stock_on_hand INT,image_path TEXT,active INT DEFAULT 1);
CREATE TABLE media(id INTEGER PRIMARY KEY,product_id INT,variant_id INT,path TEXT,alt TEXT,is_demo INT DEFAULT 0,sort_order INT DEFAULT 1);
CREATE TABLE reservations(id INTEGER PRIMARY KEY,completed_at TEXT,order_line_id INT,variant_id INT,quantity INT,state TEXT DEFAULT 'active',expires_at TEXT);
CREATE TABLE creators(id INTEGER PRIMARY KEY,code_norm TEXT,active INT,discount_bps INT,commission_bps INT);
INSERT INTO creators VALUES (1,'RIYA10',1,1000,1000);
CREATE TABLE stock_movements(id INTEGER PRIMARY KEY,variant_id INT,quantity_delta INT,movement_type TEXT,source_key TEXT UNIQUE,notes TEXT);
CREATE TABLE creator_product_rates(creator_id INT,product_id INT,rate_bps INT);
CREATE TABLE rate_limits(rate_key TEXT PRIMARY KEY,window_started_at TEXT,attempts INT);");
foreach(['orders','order_lines','return_lines','refunds','shipments','payment_attempts','audit_log'] as $table){
    preg_match('/CREATE TABLE IF NOT EXISTS '.$table.' \((.*?)\) ENGINE/s',file_get_contents($root.'/database/migrations/001_schema.sql'),$m);
    $sql=preg_replace('/^  (?:INDEX|UNIQUE KEY|FOREIGN KEY).*$/m','',$m[1]);
    $sql=str_replace('BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','INTEGER PRIMARY KEY',rtrim($sql," ,\n"));
    $sql=str_replace(" ON UPDATE CURRENT_TIMESTAMP","",$sql);
    $mem->exec("CREATE TABLE $table ($sql)");
}
$data=require $root.'/scripts/catalogue_20261214.php';
$data['spray-pour-oil-dispenser']['variants'][]=['oil','VY-OIL-500-BLK','Colour','Black',239,599,[]];
foreach($data as $slug=>$p){
    $specs=[];foreach($p['specs'] as $k=>$val)$specs[]=$k.' | '.$val;
    store_query('INSERT INTO products(slug,title,subtitle,family,specifications,box_contents,description) VALUES(?,?,?,?,?,?,?)',[$slug,$p['title'],$p['subtitle'],str_starts_with($slug,'tumblers')?'tumblers':'kitchen-essentials',implode("\n",$specs),$p['box'],$p['description']]);
    $pid=(int)$mem->lastInsertId();
    foreach($p['variants'] as [$asin,$sku,$key,$choice,$price,$mrp,$photos]){
        $base='assets/products/'.$asin.'-';
        store_query('INSERT INTO variants(product_id,sku,option_name,option_value,price_paise,mrp_paise,stock_on_hand,image_path) VALUES(?,?,?,?,?,?,20,?)',[$pid,$sku,$key,$choice,$price*100,$mrp*100,$asin==='oil'?'assets/products/oil-500-black.webp':$base.'1.webp']);
        $vid=(int)$mem->lastInsertId();
        if($asin==='B0HQ729NH6')$purple=$vid;
        foreach($photos as $i=>$alt)store_query('INSERT INTO media(product_id,variant_id,path,alt) VALUES(?,?,?,?)',[$pid,$vid,$base.($i+1).'.webp',$alt]);
    }
}
$migration=file_get_contents($root.'/database/migrations/007_storefront.sql');
$mem->exec(str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'],['INTEGER PRIMARY KEY',''],$migration));
$events=file_get_contents($root.'/database/migrations/008_order_updates.sql');
$events=str_replace(['BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY','ENGINE=InnoDB DEFAULT CHARSET=utf8mb4','UNIQUE KEY uq_order_update','INDEX idx_mail_state (mail_state,next_at,id),'],['INTEGER PRIMARY KEY','','UNIQUE',''],$events);
$mem->exec($events);
verify(count(CatalogService::products('home-living'))===1 && count(CatalogService::products('kitchen-essentials'))===3,'category migration');
$all=CatalogService::products();
$pages=['home'=>browse($all,'Shop all',true),'shop'=>browse($all,'Shop all'),'login'=>account_view(null)];
verify(substr_count($pages['home'],'<article class="product"')===6,'six products visible');
verify(str_contains($pages['home'],'Shop by category') && str_contains($pages['home'],'Shop Oil Dispenser'),'category tiles and kitchen story');
$_GET=['q'=>'ocean blue'];$match=browse($all,'Shop all');
verify(substr_count($match,'<article')===1 && str_contains($match,'Ocean Blue Gold Marble'),'variant search');
$_GET=['max'=>'499','sort'=>'asc'];$budget=browse($all,'Shop all');
verify(substr_count($budget,'<article')===4 && strpos($budget,'Mesh Dishwashing')<strpos($budget,'Touch LED'),'sort and budget');
$_GET=[];
$p=CatalogService::productBySlug('tumblers-marble');
$pages['product']=product_detail($p,$p['variants'][1]);
verify(str_contains($pages['product'],'Buy now') && str_contains($pages['product'],'Take a closer look'),'product details and buy now');
CartService::add($purple);
$items=CartService::detailed();
verify(vquote($items)['total']===107800,'999 + 79 shipping = 1078');
$pages['cart']=basket($items);
$paymentCart=$items;
$pages['checkout']=checkout_view($items);
verify(strpos($pages['checkout'],'Total payable')<strpos($pages['checkout'],'data-pay'),'total precedes payment');
$_SESSION['promo']='riya10';
verify(vquote($items)['total']===97810,'lowercase creator code discount');
verify(str_contains(totals(vquote($items),true),'Code riya10 applied'),'promo feedback');
$_SESSION['promo']='bad';
verify(!str_contains(totals(vquote($items),true),'data-pay'),'invalid coupon blocks checkout');
unset($_SESSION['promo']);
CartService::set($purple,2);
verify(vquote(CartService::detailed())['shipping']===0,'threshold reached');
try{CartService::set($purple,21);throw new Exception('stock limit ignored');}catch(InvalidArgumentException){}
verify(CartService::items()[$purple]===2,'quantity bound');
verify(pin_result('122001')[0]===null && str_contains(pin_result('122001')[1],'2–3 days'),'delivery estimate without guaranteeing coverage');
verify(str_contains(policy_detail('shipping'),'Send us your PIN code') && !str_contains(policy_detail('shipping'),'/delivery"'),'shipping without configured estimates');
$infoPaths=['about'=>'/about','policies'=>'/policies','contact'=>'/contact','track'=>'/track'];
foreach(policy_topics() as $topic=>[$title])$infoPaths[$topic]='/policies/'.$topic;
foreach($infoPaths as $key=>$url){
    $_SERVER['REQUEST_URI']=$url;
    $body=match($key){
        'about'=>store_about_page(),'policies'=>policy_overview(),
        'contact'=>store_help_page(),'track'=>store_help_page(true),
        default=>policy_detail($key)
    };
    $pages[$key]=$body;
    verify(substr_count($body,'<h1>')===1 && strlen(strip_tags($body))>230,$key.' has one page heading and content');
    if(isset(policy_topics()[$key]))verify(str_contains($body,'href="'.$url.'" aria-current="page"') && str_contains($pages['policies'],'href="'.$url.'"'),'policy navigation '.$key);
}
foreach(array_keys(COLLECTIONS) as $slug)verify(str_contains($pages['about'],'/collection/'.$slug),'story link '.$slug);
verify(str_contains($pages['track'],'action="/track/lookup"') && str_contains($pages['track'],'name="_csrf"') && str_contains($pages['track'],'name="public_ref"') && str_contains($pages['track'],'name="phone"'),'tracking form fields');
verify(str_contains($pages['contact'],'action="/contact"') && str_contains($pages['contact'],'name="_csrf"') && str_contains($pages['contact'],'mailto:order@vayuro.in'),'contact form and fallback email');
verify(str_contains($pages['returns'],'/account#orders') && str_contains($pages['returns'],'guest order'),'account and guest returns');
verify(str_contains($pages['about'],'2020') && str_contains($pages['about'],'Shouryaa Global') && str_contains($pages['about'],'directly'),'brand story and sourcing');
verify(str_contains($pages['contact'],'GLS Crown Avenue, Gurgaon') && str_contains($pages['contact'],'10 AM to 7 PM IST') && str_contains($pages['contact'],'Shruti and Ghanshyam'),'business and contact details');
verify(str_contains($pages['contact'],'tel:+919289120086') && str_contains($pages['contact'],'https://wa.me/919289120086'),'phone and WhatsApp');
verify(count(policy_topics())===9 && count($infoPaths)===13,'complete page set');
verify(str_contains($pages['shipping'],'2–3 days') && str_contains($pages['shipping'],'Blue Dart') && str_contains($pages['shipping'],'DTDC') && str_contains($pages['shipping'],'₹79') && str_contains($pages['shipping'],'₹1,499'),'shipping prices and couriers');
verify(str_contains($pages['returns'],'within 7 days of delivery') && str_contains($pages['returns'],'without an unboxing video') && str_contains($pages['returns'],'You pay the return courier charge'),'return rules');
verify(str_contains($pages['refunds'],'7 working days of approval') && str_contains($pages['cancellation'],'cancel before dispatch'),'refund and cancellation timing');
verify(str_contains($pages['warranty'],'not come with an additional commercial warranty'),'no separate warranty');
verify(str_contains($pages['payments'],'Cash on delivery is currently unavailable') && !str_contains($pages['checkout'],'value="cod"'),'prepaid checkout matches policy');
verify(str_contains($pages['privacy'],'Google Analytics') && str_contains($pages['privacy'],'Meta Pixel') && str_contains($pages['privacy'],'do not send promotional'),'privacy and non-promotional communication');
verify(str_contains($pages['terms'],'48 hours') && str_contains($pages['terms'],'one month'),'complaint handling');
verify(str_contains($pages['checkout'],'/policies/terms') && str_contains($pages['checkout'],'/policies/refunds'),'policy links in checkout');
verify(str_contains($pages['product'],'/policies/warranty') && str_contains($pages['product'],'Customer pays return shipping'),'product page disclosures');
$mem->beginTransaction();
foreach(array_merge(['about'],array_keys(policy_topics())) as $field){
    store_query("INSERT INTO settings VALUES(?,?)",['store_'.$field,"Store text <script>bad()</script>\nNext line"]);
    $output=$field==='about'?store_about_page():policy_detail($field);
    verify(str_contains($output,'Store text &lt;script&gt;bad()&lt;/script&gt;<br') && !str_contains($output,'<script>bad()'),'safe editable '.$field);
}
$mem->exec("INSERT OR REPLACE INTO settings VALUES('shipping_flat_paise','5500'),('free_shipping_threshold_paise','170000')");
verify(str_contains(policy_detail('shipping'),'₹55 shipping') && str_contains(policy_overview(),'₹1,700'),'shipping follows settings');
$mem->exec("UPDATE settings SET setting_value='0' WHERE setting_key='shipping_flat_paise'");
verify(str_contains(policy_detail('shipping'),'Free shipping on all orders.'),'zero shipping rate');
$mem->rollBack();
$_SERVER['REQUEST_URI']='/';
$mem->exec("INSERT INTO settings VALUES('store_zones','122 2-4')");
verify(str_contains(policy_detail('shipping'),'action="/delivery"') && str_contains(policy_detail('shipping'),'data-pin-info'),'shipping PIN lookup enabled');
verify(pin_result('122001')[0]===true && pin_result('400001')[0]===false,'delivery settings');
$_POST=['_csrf'=>csrf_token(),'action'=>'join','name'=>'Shopper','email'=>'test@example.test','password'=>'Test-only-passphrase'];
account_action(null);
verify(shopper()['name']==='Shopper','account creation');
$_POST=['_csrf'=>csrf_token(),'action'=>'logout'];
account_action(shopper());
verify(!shopper(),'sign out');
$_POST=['_csrf'=>csrf_token(),'action'=>'login','email'=>'test@example.test','password'=>'Test-only-passphrase'];
account_action(null);
verify(shopper()['email']==='test@example.test','sign in');
$address=['name'=>'Test Shopper','email'=>'test@example.test','phone'=>'1234567890','address_line1'=>'Test lane','pincode'=>'122001','city'=>'Gurgaon','state'=>'Haryana'];
$_POST=['_csrf'=>csrf_token(),'action'=>'address']+$address;
account_action(shopper());
verify(count(addresses(1))===1,'customer address');
$o=CheckoutService::createOrder($items,$address,bin2hex(random_bytes(16)),null);
verify(owned_order((int)$o['id'],1)['total_paise']===107800,'order ownership');
try{owned_order((int)$o['id'],2);throw new Exception('Order exposed');}catch(InvalidArgumentException){}
verify(true,'other shopper cannot load order');
$mem->exec("UPDATE orders SET payment_status='captured',paid_at=CURRENT_TIMESTAMP,fulfilment_status='confirmed',status='confirmed'");
$oid=(int)$o['id'];
$mem->beginTransaction();
OrderUpdates::record($oid,'confirm-test','Temporary','Test');
$mem->rollBack();
verify(!OrderUpdates::history($oid),'rolled back updates do not generate mail');
$mem->beginTransaction();
OrderUpdates::record($oid,'confirmed','Order confirmed','Payment received.');
OrderUpdates::record($oid,'confirmed','Order confirmed','Payment received.');
$mem->commit();
verify(count(OrderUpdates::history($oid))===1,'repeated confirm creates one event');
$o=CheckoutService::order($oid);
$controls=admin_order_controls($o,[]);
verify(str_contains($controls,'Mark shipped') && !str_contains($controls,'Record COD collection'),'admin offers only relevant actions');
$_POST=['action'=>'ship','submit_key'=>$_SESSION['order_form'][$oid]];
order_guard($o,'ship');
try{order_guard($o,'ship');throw new Exception('Replay allowed');}catch(InvalidArgumentException){}
verify(true,'stale admin form rejected');
OrderService::ship($oid,'Test courier','VYR-123',1);
try{OrderService::ship($oid,'Test courier','VYR-123',1);throw new LogicException('Duplicate ship');}catch(RuntimeException){}
$log=OrderUpdates::history($oid);
verify(count($log)===2 && $log[0]['recipient']==='test@example.test' && str_contains($log[0]['message'],'VYR-123'),'single shipping message for checkout email');
verify(str_contains(tracking_html(CheckoutService::order($oid)),'Test courier'),'customer sees courier');
verify($log[0]['mail_state']==='preview' && OrderUpdates::drain()===0,'preview cannot send mail');
verify(OrderUpdates::FROM==='order@vayuro.in','approved sender');
OrderService::deliver($oid,1);
verify(count(OrderUpdates::history($oid))===3,'delivered event');
verify(!in_array('ship',array_keys(admin_order_actions(CheckoutService::order($oid))),true),'completed order cannot be shipped again');
verify(str_contains(admin_mail_panel(CheckoutService::order($oid)),'Preview only'),'owner mail report');
$mem->exec("UPDATE order_updates SET mail_state='queued'");
$mockCalls=0;
$send=function($r)use(&$mockCalls){
    ++$mockCalls;
    verify(OrderUpdates::drain(1,null,fn()=>['accepted','mock'])===0,'second worker cannot send same or later event');
    return ['accepted','mock'];
};
verify(OrderUpdates::drain(10,null,$send)===1 && $mockCalls===1,'first notification claimed');
verify(OrderUpdates::drain(10,null,fn()=>['retry','mock'])===0,'temporary issue scheduled for retry');
verify(OrderUpdates::drain(10,null,$send)===0,'backoff blocks premature send');
$mem->exec("UPDATE order_updates SET next_at='2000-01-01 00:00:00'");
verify(OrderUpdates::drain(10,null,$send)===1,'retry succeeds once');
OrderUpdates::drain(10,null,fn()=>['review','mock unknown']);
verify(OrderUpdates::drain(10,null,$send)===0 && $mockCalls===2,'ambiguous SMTP response held for review');
$_POST=['_csrf'=>csrf_token(),'action'=>'review','id'=>$o['id'],'line'=>$o['lines'][0]['id'],'rating'=>4,'body'=>'Good tumbler <test>'];
account_action(shopper());
verify(reviews()==='','moderation required');
$mem->exec("UPDATE shop_reviews SET status='approved'");
verify(str_contains(reviews(),'&lt;test&gt;'),'approved reviews escaped');
$_POST=['_csrf'=>csrf_token(),'action'=>'return','id'=>$o['id'],'reason'=>'Test issue'];
account_action(shopper());
verify($mem->query('SELECT count(*) FROM store_inbox')->fetchColumn()===1,'return support inbox');
verify(str_contains(flash('success')??'',ticket_number((int)$mem->query('SELECT id FROM store_inbox')->fetchColumn())),'customer and support share a return ticket');
$helpTicket=inbox('Contact','Test customer','buyer@example.test','Question on delivery');
verify($helpTicket!==ticket_number(1) && $helpTicket===ticket_number((int)$mem->query("SELECT id FROM store_inbox WHERE kind='Contact'")->fetchColumn()),'distinct support ticket');
verify(!str_contains(account_view(shopper()),'Download invoice PDF'),'no placeholder invoice');
$mem->exec("INSERT INTO shop_invoices(order_id,pdf) VALUES(1,'Test PDF')");
verify(str_contains(account_view(shopper()),'Download invoice PDF'),'issued invoice link');
$mem->exec("DELETE FROM shop_invoices");
$pages['account']=account_view(shopper());
$stamp=bag_stamp(vquote($items));
CartService::set($purple,1);
verify($stamp!==bag_stamp(vquote($items)),'stale checkout detected');
$mem->exec("UPDATE variants SET stock_on_hand=0 WHERE id=".$purple);
$sold=CatalogService::productBySlug('tumblers-marble');
verify(str_contains(product_detail($sold,$sold['variants'][1]),'Notify me'),'restock request');
verify(str_contains(basket($items,true),'data-dismiss'),'drawer actions');
verify(str_contains(checkout_view($items),'data-address'),'account address selector');
verify(!str_contains(totals(vquote($items),true),'name="address_line1"'),'coupon fragment excludes delivery inputs');
$o=CheckoutService::order($oid);
$line=(int)$o['lines'][0]['id'];
admin_order_controls($o,[]);
$_POST=['order_line_id'=>'99999','return_mode'=>'requested','reason'=>'Wrong item','submit_key'=>$_SESSION['order_form'][$oid]];
try{order_guard($o,'return');throw new LogicException('Bad order line allowed');}catch(InvalidArgumentException){}
verify(true,'unrelated return item blocked');
$hold=CommissionService::requestReturn($line,1,1,'Test');
CommissionService::resolveReturnRequest($hold,1,false);
verify(OrderUpdates::history($oid)[0]['headline']==='Return declined','return request decision');
CommissionService::recordReturn($line,1,1,'Test');
verify(OrderUpdates::history($oid)[0]['headline']==='Return received','return received');
OrderService::recordRefund($oid,10000,'SAMPLE-REFUND','manual_recorded','Fixture',1);
verify(OrderUpdates::history($oid)[0]['headline']==='Refund recorded','refund event');
verify(str_contains(tracking_html(CheckoutService::order($oid)),'Recorded refunds'),'customer refund history');
verify(str_contains($pages['account'],'Order history'),'signed-in history rendered');
$pages['owner']=admin_mail_panel(CheckoutService::order($oid)).admin_order_controls(CheckoutService::order($oid),[]);
$mem->exec("INSERT INTO settings VALUES('cod_enabled','true')");
verify(str_contains(policy_detail('payments'),'Choose online payment or cash on delivery'),'COD setting drives policy');
$mem->exec("UPDATE variants SET stock_on_hand=10 WHERE id=".$purple);
$cod=CheckoutService::createOrder($items,$address,bin2hex(random_bytes(16)),null,'cod');
$cid=(int)$cod['id'];
verify(OrderUpdates::history($cid)[0]['event_key']==='confirmed','COD confirmation');
try{OrderService::collectCod($cid,1);throw new LogicException('premature COD');}catch(InvalidArgumentException){}
OrderService::deliver($cid,1);
OrderService::collectCod($cid,1);
try{OrderService::collectCod($cid,1);throw new LogicException('duplicate COD');}catch(InvalidArgumentException){}
verify(count(OrderUpdates::history($cid))===3,'COD only once after delivery');
$prepaid=CheckoutService::createOrder($items,$address,bin2hex(random_bytes(16)),null,'prepaid');
$pid=(int)$prepaid['id'];
store_query("INSERT INTO payment_attempts(order_id,provider_order_id,amount_paise,currency,status) VALUES(?, 'mock_order',107800,'INR','created')",[$pid]);
PaymentService::confirmCaptured('mock_order','mock_payment',107800,'INR','offline');
PaymentService::confirmCaptured('mock_order','mock_payment',107800,'INR','offline');
verify(count(OrderUpdates::history($pid))===1,'prepaid callback replay deduplicated');
verify(OrderUpdates::history($pid)[0]['event_key']==='confirmed','prepaid capture notification');
verify(!str_contains(OrderUpdates::message(OrderUpdates::history($pid)[0]+['public_ref'=>$prepaid['public_ref']]),'Test lane'),'email excludes address');
foreach($pages as $key=>$html){
    $_SERVER['REQUEST_URI']=$infoPaths[$key]??'/';
    ob_start();page($key,$html,$key==='owner'?'admin':'public');$render=ob_get_clean();
    if(isset($infoPaths[$key]))verify(str_contains($render,'class="wrap info-wrap"') && str_contains($render,'pages.css?v='),'wide layout '.$key);
    else verify(!str_contains($render,'pages.css?v='),'isolated styles '.$key);
    if($key==='home')verify(str_contains($render,'mailto:order@vayuro.in')&&str_contains($render,'/account#orders'),'footer contact and order shortcut');
    verify(str_contains($render,$key==='owner'?'/assets/desk.js':'/assets/shop.js') && str_contains($render,'</html>'),$key.' template');
    if(isset($argv[1])&&is_dir($argv[1])){
        file_put_contents($argv[1].'/'.$key.'.html',str_replace('"/assets/','"file://'.$root.'/public/assets/',$render));
    }
}
// Exercise the new admin against the isolated test connection.
require_once $root.'/app/shop_admin.php';
$mem->exec("CREATE UNIQUE INDEX test_sku ON variants(sku);
CREATE UNIQUE INDEX test_slug ON products(slug);
CREATE TABLE commission_entries(id INTEGER PRIMARY KEY,status TEXT);");
$_GET=[];
verify(str_contains(desk_home(),'Published products') && str_contains(desk_list(),'Quick edit'),'dashboard and product actions');
verify(str_contains(desk_editor(),'multipart/form-data') && str_contains(desk_editor(1,true),'Duplicate product'),'product upload and duplicate forms');
$writer=new CatalogEditor();
$reject=function(callable $action,string $label){
    try{$action();}catch(InvalidArgumentException){verify(!db()->inTransaction(),$label);return;}
    throw new RuntimeException('Unexpected success for '.$label);
};
$base=['title'=>'Coastal sample','family'=>'tumblers','intent'=>'draft','complete'=>'1'];
$sample=$writer->save(0,$base,[],1);
[$prod,$items,,$stamp]=CatalogEditor::state($sample);
verify(!$prod['active'] && !$items && !CatalogService::productBySlug('coastal-sample'),'draft hidden from storefront');
$base['stamp']=$stamp;
$base['variants']=[['regular'=>'899.95','sale'=>'749.5','sku'=>'TEST-COAST','stock'=>'9','active'=>'1','name'=>'Colour','value'=>'Blue']];
$writer->save($sample,$base,[],1);
[, $items,,$base['stamp']]=CatalogEditor::state($sample);
$row=$items[0];$vid=(int)$row['id'];$base['variants'][0]['id']=$vid;
verify($row['mrp_paise']==89995 && $row['price_paise']==74950 && $row['stock_on_hand']==9,'price and stock saved');
$bad=$base;$bad['variants'][0]['sale']='990';
$reject(fn()=>$writer->save($sample,$bad,[],1),'sale above MRP rejected');
$bad=$base;$bad['intent']='publish';
$reject(fn()=>$writer->save($sample,$bad,[],1),'photo required before publishing');
$reject(fn()=>CatalogEditor::bulk([$sample],'publish',1),'bulk publication needs photo');
$bad=$base;$bad['variants'][0]['id']=1;
$reject(fn()=>$writer->save($sample,$bad,[],1),'foreign variation rejected');
store_query("INSERT INTO reservations(variant_id,quantity,expires_at) VALUES(?,3,'2099-01-01')",[$vid]);
$bad=$base;$bad['variants'][0]['stock']='2';
$reject(fn()=>$writer->save($sample,$bad,[],1),'stock below reservations rejected');
store_query("UPDATE variants SET stock_on_hand=8,image_path='assets/category-tumblers-sm.webp' WHERE id=?",[$vid]);
$reject(fn()=>$writer->save($sample,$base,[],1),'outdated form rejected');
$base['stamp']=CatalogEditor::state($sample)[3];
$base['variants'][0]['stock']='8';
$base['variants'][]=['regular'=>'875','sku'=>'TEST-SECOND','stock'=>'5','active'=>'1','name'=>'Colour','value'=>'Pink'];
$base['intent']='publish';
$writer->save($sample,$base,[],1);
[$prod,$items,,$stamp]=CatalogEditor::state($sample);
verify($prod['active'] && count($items)===2 && $items[1]['image_path']===$items[0]['image_path'],'published variations share cover');
$copy=['title'=>'Coastal replica','duplicate'=>$sample,'stamp'=>$stamp]+$base;
foreach($copy['variants'] as $key=>$item)unset($copy['variants'][$key]['id']);
$reject(fn()=>$writer->save(0,$copy,[],1),'reused SKU rejected');
verify(!CatalogService::productBySlug('coastal-replica',true),'duplicate SKU rolls back new product');
$mem->exec("INSERT INTO settings VALUES('catalog_category_tableware','Tableware')");
verify(!isset(catalog_categories(true)['tableware']),'empty custom category hidden');
$copy['family']='tableware';
$copy['variants'][0]['sku']='TEST-NEW1';$copy['variants'][1]['sku']='TEST-NEW2';
$newId=$writer->save(0,$copy,[],1);
verify(isset(catalog_categories(true)['tableware']) && CatalogEditor::state($newId)[1][1]['image_path']===$items[1]['image_path'],'duplicate with new SKUs and category');
CatalogEditor::bulk([$sample,$newId],'draft',1);
verify(!CatalogService::productBySlug('coastal-sample') && !CatalogService::productBySlug('coastal-replica'),'bulk drafts');
CatalogEditor::bulk([$sample,$newId],'publish',1);
$_GET=['q'=>'TEST-NEW2'];
verify(str_contains(desk_list(),'Coastal replica') && !str_contains(desk_list(),'Coastal sample'),'secondary SKU search');
// Payment settings use synthetic keys and the in-memory connection. No HTTP calls.
require_once $root.'/app/payment_admin.php';
$_ENV['VAYURO_PAYMENT_KEY']=bin2hex(random_bytes(32));
$state=PaymentSettings::overview();
verify($state['ready'] && $state['mode']==='fixture' && $state['enabled'],'demo stays active before first admin save');
verify(str_contains(payment_admin_view(),'/webhooks/razorpay') && str_contains(payment_admin_view(),'Test connection'),'payment admin and webhook address');
$paymentInput=['version'=>$state['version'],'mode'=>'test','action'=>'save'];
$reject(fn()=>PaymentSettings::update($paymentInput,1),'cannot disable both payment methods');
$reject(fn()=>PaymentSettings::update(['action'=>'test']+$paymentInput,1),'test needs keys');
$reject(fn()=>PaymentSettings::update(['mode'=>'live','online'=>'on','confirm_live'=>'on']+$paymentInput,1),'no live checkout on localhost');
$keys=['id'=>'rzp_live_1234567890','secret'=>'not-a-real-api-secret','hook'=>'not-a-real-webhook'];
$reject(fn()=>PaymentSettings::update(['keys'=>['test'=>$keys],'online'=>'on']+$paymentInput,1),'wrong key prefix rejected before API call');
$keys['id']='rzp_test_Sample1234';
$keys['hook']=$keys['secret'];
$reject(fn()=>PaymentSettings::update(['keys'=>['test'=>$keys],'online'=>'on']+$paymentInput,1),'API secret cannot double as a webhook secret');
PaymentSettings::update(['cod'=>'on']+$paymentInput,1);
verify(!PaymentSettings::online() && PaymentSettings::cod(),'COD-only configuration persisted');
verify(!str_contains(checkout_view($paymentCart),'value="prepaid"') && str_contains(checkout_view($paymentCart),'value="cod"'),'checkout hides unavailable prepaid option');
verify(str_contains(payment_text(),'Online payments are currently paused'),'payment policy follows online switch');
$reject(fn()=>CheckoutService::createOrder($paymentCart,$address,bin2hex(random_bytes(16)),null,'prepaid'),'direct prepaid request refused while disabled');
$reject(fn()=>PaymentSettings::update(['cod'=>'on']+$paymentInput,1),'outdated payment form rejected');
$paymentInput['version']=PaymentSettings::overview()['version'];
PaymentSettings::update(['online'=>'on','mode'=>'fixture']+$paymentInput,1);
verify(!PaymentSettings::cod() && PaymentSettings::online(),'demo restored and COD disabled');
$reject(fn()=>CheckoutService::createOrder($paymentCart,$address,bin2hex(random_bytes(16)),null,'cod'),'direct COD request refused when disabled');
$profile=['id'=>'rzp_test_Example123456','secret'=>bin2hex(random_bytes(16)),'hook'=>bin2hex(random_bytes(16)),'checked'=>time()];
$cipher=(new ReflectionMethod(PaymentSettings::class,'seal'))->invoke(null,['enabled'=>true,'mode'=>'test','profiles'=>['test'=>$profile]]);
verify(!str_contains($cipher,$profile['secret']) && !str_contains($cipher,$profile['hook']),'secrets encrypted before storage');
$cache=new ReflectionProperty(PaymentSettings::class,'snapshot');
store_query("UPDATE settings SET setting_value=? WHERE setting_key='vayuro_payment_profiles_v1'",[$cipher]);$cache->setValue(null,null);
$screen=payment_admin_view();
verify(!str_contains($screen,$profile['secret']) && !str_contains($screen,$profile['id']) && !str_contains($screen,$profile['hook']) && str_contains($screen,'3456'),'saved keys redacted in admin');
verify(PaymentSettings::online() && !PaymentService::fixtureMode() && PaymentSettings::profile('test')['secret']===$profile['secret'],'test credentials recovered');
$paymentInput['version']=PaymentSettings::overview()['version'];
PaymentSettings::update(['online'=>'on']+$paymentInput,1);
verify(PaymentSettings::profile('test')['hook']===$profile['hook'],'blank secret fields preserve saved values');
verify(!str_contains(json_encode(db()->query('SELECT * FROM audit_log')->fetchAll()),$profile['secret']),'audit log excludes API secrets');
verify(PaymentService::attemptMode(['provider_order_id'=>'order_seen','payload'=>'{"gateway_mode":"live"}'])==='live','payment attempt retains original mode');
verify(PaymentService::receiveWebhook('{}','bad')['status']===400,'invalid signed webhook refused');
$_ENV['APP_ENV']='production';$_ENV['APP_URL']='https://shop.example.org';
verify(!PaymentSettings::online(),'public checkout cannot use a test profile');
$_ENV['APP_ENV']='local';$_ENV['APP_URL']='http://localhost:8090';
$_ENV['VAYURO_PAYMENT_KEY']=bin2hex(random_bytes(32));$cache->setValue(null,null);
verify(!PaymentSettings::online() && !PaymentSettings::overview()['ready'],'missing or replaced encryption key safely blocks online payment');
session_destroy();
ob_end_flush();
