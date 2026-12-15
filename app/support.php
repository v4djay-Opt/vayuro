<?php
declare(strict_types=1);
require_once __DIR__.'/store_pages.php';

function shipping_text():string
{
    $flat=(int)setting('shipping_flat_paise',7900);
    $at=(int)setting('free_shipping_threshold_paise',149900);
    return $at && $flat?money($flat).' shipping · Free from '.money($at).' after discounts.':'Free shipping on all orders.';
}
function return_text():string
{
    return '7 days for damaged or incorrect items. Customer pays return shipping, subject to law.';
}
function pin_result(string $pin):array
{
    if(!preg_match('/^[1-9]\d{5}$/D',$pin))return [false,'Enter a six-digit PIN code.'];
    $zones=trim(setting('store_zones',''));
    if($zones==='')return [null,'Estimated delivery in 2–3 days after dispatch.'];
    foreach(preg_split('/\R/',$zones) as $line){
        [$prefix,$days]=array_pad(explode(' ',trim($line),2),2,'');
        if($prefix!=='' && str_starts_with($pin,$prefix))return [true,'Estimated delivery in '.$days.' days.'];
    }
    return [false,'We do not currently deliver to this PIN code.'];
}
function pin_check():string
{
    return '<div class="pin"><b>Delivery</b><p class="small">'.shipping_text().'</p>'.
      (trim(setting('store_zones',''))!==''?'<form action="/delivery"><input name="pin" inputmode="numeric" required pattern="[1-9][0-9]{5}" placeholder="Enter PIN code" aria-label="Delivery PIN"><button class="secondary">Check</button></form><p data-pin-info role="status"></p>':'<a class="under small" href="/policies/shipping">Same-day dispatch · Delivery in 2–3 days on average</a>').'</div>';
}
function ticket_number(int $id):string
{
    return 'VY-'.str_pad((string)$id,6,'0',STR_PAD_LEFT);
}

function inbox(string $kind,string $name,string $email,string $message):string
{
    enforce_rate_limit('store_inbox','form',8,900);
    if(strlen($name)<2||strlen($name)>160||strlen($email)>190||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($message)<4||strlen($message)>6000)
        throw new InvalidArgumentException('Enter a name, valid email and message.');
    store_query('INSERT INTO store_inbox(kind,name,email,message) VALUES(?,?,?,?)',[$kind,$name,$email,$message]);
    return ticket_number((int)db()->lastInsertId());
}

function rating_summary(int $id):string
{
    static $ratings=null;
    if($ratings===null)$ratings=array_column(db()->query("SELECT v.product_id, COUNT(*) AS n, AVG(r.rating) AS stars FROM shop_reviews r JOIN order_lines l ON r.order_line_id=l.id JOIN variants v ON l.variant_id=v.id WHERE r.status='approved' GROUP BY v.product_id")->fetchAll(),null,'product_id');
    $r=$ratings[$id]??null;
    return $r?'<div class="stars">★ '.number_format((float)$r['stars'],1).' · '.(int)$r['n'].' verified</div>':'';
}
function reviews(int $id=0):string
{
    $rows=store_query("SELECT r.rating,r.body,p.title FROM shop_reviews r JOIN order_lines l ON r.order_line_id=l.id JOIN variants v ON l.variant_id=v.id JOIN products p ON v.product_id=p.id WHERE p.active=1 AND r.status='approved' ".($id?'AND p.id=?':'').' ORDER BY r.id DESC LIMIT 6',$id?[$id]:[])->fetchAll();
    if(!$rows)return '';
    $out='<section class="section-v2"><h2>From our customers</h2><div class="tiles">';
    foreach($rows as $r)$out.='<article class="card"><b>'.e($r['title']).'</b><p class="stars">'.str_repeat('★',(int)$r['rating']).' · Verified purchase</p><p>'.e($r['body']).'</p></article>';
    return $out.'</div></section>';
}
function store_admin():string
{
    AuthService::requireAdmin();
    $fields=['about'=>'Our story (optional, replaces the text beside the kitchen photo)','email'=>'Support email','hours'=>'Support hours','phone'=>'Support phone and WhatsApp','grievance'=>'Grievance contacts','address'=>'Business address','zones'=>'Delivery zones, one PIN prefix and estimated days per line (e.g. 122 2-4). Only listed prefixes will be accepted. Leave blank to disable coverage checks.','instagram'=>'Instagram profile URL'];
    foreach(policy_topics() as $slug=>[$label])$fields[$slug]=$label.' (additional information)';
    if($_SERVER['REQUEST_METHOD']==='POST'){
        post_only();
        $action=str_post('action');
        if($action==='invoice'){
            $order=CheckoutService::orderByPublic(strtoupper(str_post('reference')));
            $pdf=$_FILES['invoice']??[];
            if(!$order || ($pdf['error']??1)!==UPLOAD_ERR_OK || $pdf['size']>2000000 || !is_uploaded_file($pdf['tmp_name']) ||
                (new finfo(FILEINFO_MIME_TYPE))->file($pdf['tmp_name'])!=='application/pdf')
                throw new InvalidArgumentException('Check the order reference and attach a PDF under 2 MB.');
            $content=file_get_contents($pdf['tmp_name']);
            if(!str_starts_with($content,'%PDF-'))throw new InvalidArgumentException('Invalid PDF document.');
            if(!store_query('SELECT order_id FROM shopper_orders WHERE order_id=?',[$order['id']])->fetch())
                throw new InvalidArgumentException('This is a guest order. Only account orders support invoice download.');
            if(store_query('SELECT order_id FROM shop_invoices WHERE order_id=?',[$order['id']])->fetch())
                throw new InvalidArgumentException('An invoice already exists for that order.');
            store_query('INSERT INTO shop_invoices(order_id,pdf) VALUES(?,?)',[$order['id'],$content]);
            flash('success','Invoice attached to '.$order['public_ref']);
        }elseif($action==='settings'){
            $values=[];
            foreach($fields as $key=>$label){
                if(!array_key_exists($key,$_POST))continue;
                $v=str_post($key);
                if($key==='phone' && $v!=='' && !preg_match('/^(?:91)?[6-9][0-9]{9}$/D',preg_replace('/[+ ()-]/','',$v)))throw new InvalidArgumentException('Check the India phone number.');
                if(strlen($v)>20000)throw new InvalidArgumentException('Shorten the text for '.$label);
                if($key==='email' && $v && !filter_var($v,FILTER_VALIDATE_EMAIL))throw new InvalidArgumentException('Check the email.');
                if($key==='instagram' && $v && !preg_match('~^https://(www\.)?instagram\.com/[a-z0-9_.]+/?$~iD',$v))throw new InvalidArgumentException('Use an Instagram profile URL.');
                if($key==='zones' && $v!=='')foreach(preg_split('/\R/',$v) as $line)if(!preg_match('/^[1-9]\d{0,5} [1-9]\d?(?:-[1-9]\d?)?$/D',trim($line)))throw new InvalidArgumentException('Check PIN prefixes and days.');
                $values['store_'.$key]=$v;
            }
            foreach($values as $k=>$v)set_setting($k,$v);
        }elseif($action==='close')store_query("UPDATE store_inbox SET status='closed' WHERE id=?",[int_post('id')]);
        elseif(in_array($action,['approved','hidden'],true))store_query('UPDATE shop_reviews SET status=? WHERE id=?',[$action,int_post('id')]);
        redirect('/admin/store');
    }
    $out='<h1>Store &amp; support</h1><h2>Inbox</h2><p>Handle requests here. Closing a request does not issue a refund.</p>';
    foreach(['store_inbox'=>'Open requests','shop_reviews'=>'Review moderation'] as $table=>$label){
        $out.='<h3>'.$label.'</h3>';
        $isInbox=$table==='store_inbox';
        foreach(db()->query('SELECT * FROM '.$table.($isInbox?" WHERE status='open'":'').' ORDER BY id DESC') as $r){
            $out.='<form class="card" method="post">'.csrf_field().'<input name="id" type="hidden" value="'.(int)$r['id'].'"><p>'.
                ($isInbox?e(ticket_number((int)$r['id']).' · '.$r['kind'].' · '.$r['name'].' · '.$r['email']).'<br>'.e($r['message']):e($r['status'].' · '.$r['rating'].'/5 · '.$r['body'])).'</p>';
            $out.=$isInbox?'<button name="action" value="close">Close request</button>':'<button name="action" value="approved">Publish</button> <button name="action" value="hidden">Hide</button>';
            $out.='</form>';
        }
    }
    $out.='<h2>Customer invoice</h2><form class="card" method="post" enctype="multipart/form-data">'.csrf_field().'<label>Order reference<input name="reference" required></label><label>Issued invoice PDF (up to 2 MB)<input type="file" accept="application/pdf" name="invoice" required></label><p>Check the order reference before attaching the invoice. The customer will be able to download it.</p><button name="action" value="invoice">Attach invoice</button></form>';
    $out.='<h2>Store information</h2><form class="card" method="post">'.csrf_field();
    foreach($fields as $k=>$label)$out.='<label>'.e($label).'<textarea name="'.$k.'">'.e(setting('store_'.$k,'')).'</textarea></label>';
    return $out.'<button name="action" value="settings">Save</button></form>';
}

function help_routes(string $path,string $method):void
{
    if($path==='/admin/store'){page('Support',store_admin(),'admin');exit;}
    if($path==='/delivery'){
        header('Content-Type: text/plain; charset=utf-8');
        echo pin_result(get_text('pin'))[1];exit;
    }
    if($path==='/account'){
        $u=shopper();
        if($method==='POST'){
            try{account_action($u);}catch(InvalidArgumentException $e){flash('error',$e->getMessage());}
            redirect('/account');
        }
        page('My account',account_view($u));exit;
    }
    if($path==='/account/invoice'){
        $u=shopper();
        if(!$u)redirect('/account');
        $o=owned_order((int)get_text('id'),(int)$u['id']);
        $pdf=store_query('SELECT pdf FROM shop_invoices WHERE order_id=?',[$o['id']])->fetchColumn();
        if(!$pdf){http_response_code(404);exit;}
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="Vayuro-'.(int)$o['id'].'.pdf"');
        header('X-Content-Type-Options: nosniff');
        echo $pdf;exit;
    }
    if($path==='/account/receipt'){
        $u=shopper();
        if(!$u)redirect('/account');
        $o=owned_order((int)get_text('id'),(int)$u['id']);
        page('Order summary','<h1>Order '.e($o['public_ref']).'</h1><p>'.e($o['created_at']).' · '.e($o['payment_status']).'</p>'.order_lines_html($o,true).'<button data-print>Print or save PDF</button>');exit;
    }
    if($path==='/about'){
        page('Our story',store_about_page());exit;
    }
    if($path==='/stock-request' && $method==='POST'){
        post_only();
        $v=CatalogService::variant(int_post('variant_id'));
        if(!$v || !$v['active'] || !$v['product_active'])throw new InvalidArgumentException('Item unavailable.');
        inbox('Stock request','Shopper',str_post('email'),'Please notify me when available · '.$v['sku']);
        flash('success','Your restock request has been sent to the store team.');
        redirect('/p/'.$v['slug'].'?variant='.(int)$v['id']);
    }
    if($path==='/contact'){
        if($method==='POST'){
            post_only();
            $ticket=inbox('Contact',str_post('name'),str_post('email'),str_post('message'));
            flash('success','Message received. Your ticket is '.$ticket.'. Keep it for follow-up.');
            header('Location: /contact',true,303);exit;
        }
        page('Contact us',store_help_page());exit;
    }
    if($path==='/policies'){
        page('Store policies',policy_overview());exit;
    }
    if(preg_match('~^/policies/([a-z]+)$~D',$path,$m) && isset(policy_topics()[$m[1]])){
        page(policy_topics()[$m[1]][0],policy_detail($m[1]));exit;
    }
}
