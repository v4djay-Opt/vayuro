<?php
declare(strict_types=1);

function store_query(string $sql,array $params=[]):PDOStatement
{
    $st=db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function shopper(): ?array
{
    if(empty($_SESSION['shopper_id']))return null;
    return store_query('SELECT id,name,email FROM shoppers WHERE id=?',[$_SESSION['shopper_id']])->fetch()?:null;
}

function addresses(int $id):array
{
    $items=store_query('SELECT * FROM shopper_addresses WHERE shopper_id=? ORDER BY id DESC',[$id])->fetchAll();
    return array_map(fn($a)=>['id'=>$a['id']]+json_decode($a['address_json'],true),$items);
}

function account_action(?array $user):void
{
    post_only();
    $action=str_post('action');
    if(!$user){
        $email=strtolower(str_post('email'));
        $password=(string)($_POST['password']??'');
        enforce_rate_limit('shop_login','account',18,900);
        enforce_rate_limit('shop_email',$email,8,900);
        $record=store_query('SELECT * FROM shoppers WHERE email=?',[$email])->fetch();
        if($action==='join'){
            $name=str_post('name');
            if(strlen($name)<2 || strlen($name)>160 || strlen($email)>190 || !filter_var($email,FILTER_VALIDATE_EMAIL) || strlen($password)<10 || strlen($password)>72)
                throw new InvalidArgumentException('Check your name, email and password (10–72 bytes).');
            if($record)throw new InvalidArgumentException('Unable to register. Try signing in.');
            store_query('INSERT INTO shoppers(email,name,password_hash) VALUES(?,?,?)',[$email,$name,password_hash($password,PASSWORD_DEFAULT)]);
            $id=(int)db()->lastInsertId();
        }elseif($action==='login' && $record && password_verify($password,$record['password_hash'])){
            $id=(int)$record['id'];
        }else throw new InvalidArgumentException('Check your email and password.');
        session_regenerate_id(true);
        unset($_SESSION['checkout_draft'],$_SESSION['checkout_key']);
        $_SESSION['shopper_id']=$id;
        if(str_post('next')==='checkout')redirect('/checkout');
        return;
    }
    $id=(int)$user['id'];
    if($action==='logout'){
        unset($_SESSION['shopper_id'],$_SESSION['checkout_draft'],$_SESSION['order_tokens'],$_SESSION['pending_order_id'],$_SESSION['checkout_key'],$_SESSION['recent']);
        session_regenerate_id(true);
    }elseif($action==='address'){
        if(count(addresses($id))>=10)throw new InvalidArgumentException('Remove an address before adding another.');
        $a=CheckoutService::validateCustomer($_POST);
        store_query('INSERT INTO shopper_addresses(shopper_id,address_json) VALUES(?,?)',[$id,json_encode($a,JSON_THROW_ON_ERROR)]);
    }elseif($action==='remove'){
        store_query('DELETE FROM shopper_addresses WHERE shopper_id=? AND id=?',[$id,int_post('id')]);
    }elseif($action==='profile'){
        $name=str_post('name');
        if(strlen($name)<2||strlen($name)>160)throw new InvalidArgumentException('Please enter your name.');
        store_query('UPDATE shoppers SET name=? WHERE id=?',[$name,$id]);
    }else{
        $order=owned_order(int_post('id'),$id);
        if($action==='return' && $order['delivered_at']){
            $ticket=inbox('Return',$user['name'],$user['email'],$order['public_ref'].' · '.str_post('reason'));
            flash('success','Return request received. Save ticket '.$ticket.' for follow-up. Please wait for shipping instructions.');
        }elseif($action==='again'){
            $original=CartService::items();
            try{foreach($order['lines'] as $line)CartService::add((int)$line['variant_id'],(int)$line['quantity']);}
            catch(Throwable $ex){$_SESSION['cart']=$original;throw $ex;}
            redirect('/cart');
        }elseif($action==='review' && $order['delivered_at']){
            $line=int_post('line');
            $rating=int_post('rating');
            $body=str_post('body');
            if(!in_array($line,array_map('intval',array_column($order['lines'],'id')),true)||$rating<1||$rating>5||strlen($body)<5||strlen($body)>1800)throw new InvalidArgumentException('Check the product, review and rating.');
            if(store_query('SELECT id FROM shop_reviews WHERE order_line_id=?',[$line])->fetch())throw new InvalidArgumentException('This item already has a review.');
            store_query('INSERT INTO shop_reviews(order_line_id,rating,body) VALUES(?,?,?)',[$line,$rating,$body]);
            flash('success','Thanks. Your review is awaiting moderation.');
        }else throw new InvalidArgumentException('That action is unavailable.');
    }
}

function owned_order(int $id,int $uid):array
{
    if(!store_query('SELECT order_id FROM shopper_orders WHERE order_id=? AND shopper_id=?',[$id,$uid])->fetch())
        throw new InvalidArgumentException('Order unavailable.');
    return CheckoutService::order($id);
}

function account_view(?array $u):string
{
    ob_start(); ?>
    <h1>My account</h1>
    <?php if(!$u): ?>
    <p>Looking for a guest purchase? <a class="under" href="/track">Track an order</a></p>
    <div class="grid twocol">
    <?php foreach(['login'=>'Sign in','join'=>'Create account'] as $key=>$label): ?>
    <form class="card" method="post"><?=csrf_field()?><h2><?=$label?></h2>
    <input type="hidden" name="next" value="<?=get_text('next')==='checkout'?'checkout':''?>">
    <?php if($key==='join'): ?><label>Name<input name="name" required autocomplete="name"></label><?php endif ?>
    <label>Email<input type="email" name="email" required autocomplete="username"></label>
    <label>Password (10 characters minimum)<input type="password" name="password" minlength="10" maxlength="72" required autocomplete="<?=$key==='join'?'new':'current'?>-password"></label>
    <p><button name="action" value="<?=$key?>"><?=$label?></button></p></form>
    <?php endforeach ?></div>
    <?php else: ?>
    <div class="actions"><a href="/wishlist">Wishlist</a><form method="post"><?=csrf_field()?><button name="action" value="logout" class="secondary">Sign out</button></form></div>
    <div class="split bag-layout"><section>
    <div id="orders" class="order-head"><h2>My orders</h2><a href="/track" class="under">Track guest order</a></div>
    <?php $page=max(1,min(100000,(int)get_text('page')));
    $list=store_query('SELECT order_id FROM shopper_orders WHERE shopper_id=? ORDER BY order_id DESC LIMIT 11 OFFSET '.(($page-1)*10),[$u['id']])->fetchAll();
    $older=count($list)>10; $list=array_slice($list,0,10);
    if(!$list)echo '<p>Orders placed while signed in will appear here.</p><a class="btn" href="/shop">Shop all</a>';
    foreach($list as $row):
        $order=CheckoutService::order((int)$row['order_id']);$oid=(int)$order['id'];
        $hidden=csrf_field().'<input type="hidden" name="id" value="'.$oid.'">'; ?>
        <details class="history-order">
        <summary>
            <?php if(!empty($order['lines'][0]['image_path'])): ?><img src="<?=e(product_thumb($order['lines'][0]))?>" alt=""><?php endif ?>
            <span class="order-overview"><small><?=e($order['public_ref'])?> · <?=e(date('d M Y',strtotime($order['created_at'].' UTC')))?></small>
            <strong><?=e($order['lines'][0]['title']??'Order')?><?=count($order['lines'])>1?' + '.(count($order['lines'])-1).' more':''?></strong>
            <span><?=badge($order['fulfilment_status'])?> <b><?=money((int)$order['total_paise'])?></b></span></span>
        </summary>
        <?=tracking_html($order,true)?>
        <form class="actions" method="post"><?=$hidden?><button name="action" value="again">Buy again</button>
        <a class="under" href="/account/receipt?id=<?=$oid?>">Print order summary</a>
        <?php if(store_query('SELECT order_id FROM shop_invoices WHERE order_id=?',[$oid])->fetch()): ?><a class="under" href="/account/invoice?id=<?=$oid?>">Download invoice PDF</a><?php endif ?></form>
        <?php if($order['delivered_at']): ?>
        <p class="small"><?=e(return_text())?> No unboxing video required. <a class="under" href="/policies/returns">Return details</a></p>
        <form method="post"><?=$hidden?><label>Item and reason for return<textarea required name="reason" maxlength="1000"></textarea></label><button name="action" value="return">Request return or refund</button></form>
        <?php foreach($order['lines'] as $l): if(store_query('SELECT id FROM shop_reviews WHERE order_line_id=?',[$l['id']])->fetchColumn())continue; ?>
        <form method="post"><?=$hidden?><input type="hidden" name="line" value="<?=(int)$l['id']?>"><label>Rate <?=e($l['title'])?><select name="rating"><?php foreach(range(5,1) as $i)echo '<option value="'.$i.'">'.$i.' / 5</option>';?></select></label>
        <label>Public review, without personal details<textarea name="body" minlength="5" maxlength="600" required></textarea></label><button name="action" value="review">Submit review</button></form>
        <?php endforeach; endif ?></details>
    <?php endforeach ?>
    <div class="actions order-pages"><?php if($page>1): ?><a href="/account?page=<?=$page-1?>#orders">← Newer</a><?php endif ?>
    <?php if($older): ?><a href="/account?page=<?=$page+1?>#orders">Older orders →</a><?php endif ?></div></section>
    <aside class="card"><h2>Profile</h2><p><?=e($u['email'])?></p>
    <form method="post"><?=csrf_field()?><label>Name<input name="name" value="<?=e($u['name'])?>" required></label><button name="action" value="profile">Save name</button></form>
    <h3 id="addresses">Saved addresses</h3>
    <?php foreach(addresses($u['id']) as $a): ?>
    <form method="post"><?=csrf_field()?><input type="hidden" name="id" value="<?=(int)$a['id']?>"><?=e($a['address_line1'].' · '.$a['city'].' '.$a['pincode'])?> <button class="plain under" name="action" value="remove">Remove</button></form>
    <?php endforeach ?>
    <details><summary>Add address</summary><form method="post"><?=csrf_field()?><?=delivery_fields($u)?><button name="action" value="address">Save address</button></form></details>
    </aside></div>
    <?php endif; return ob_get_clean();
}

function tracking_html(array $order,bool $inline=false):string
{
    $id=(int)$order['id'];
    $events=OrderUpdates::history($id);
    $shipment=store_query('SELECT courier,tracking_ref,shipped_at FROM shipments WHERE order_id=? ORDER BY id DESC LIMIT 1',[$id])->fetch();
    $seen=array_column($events,'event_key');
    $earlier=[];
    foreach(['cancelled'=>['Cancelled',$order['cancelled_at']??null],'delivered'=>['Delivered',$order['delivered_at']??null],
             'shipped'=>['Shipped',$shipment['shipped_at']??null],'confirmed'=>['Payment received',$order['paid_at']??$order['cod_collected_at']??null]] as $key=>[$name,$date]){
        if(!$date||in_array($key,$seen,true)||($key==='confirmed'&&in_array('cod_collected',$seen,true)))continue;
        $earlier[]=['headline'=>$name,'created_at'=>$date,'message'=>''];
    }
    $events=array_merge($events,$earlier,[['headline'=>'Order placed','created_at'=>$order['created_at'],'message'=>'']]);
    usort($events,fn($a,$b)=>strcmp($b['created_at'],$a['created_at']));
    ob_start(); ?>
    <section class="order-view">
        <?php if(!$inline): ?><h1>Order <?=e($order['public_ref'])?></h1><?php endif ?>
        <p>Payment <?=badge($order['payment_status'])?> · Delivery <?=badge($order['fulfilment_status'])?></p>
        <?php if(in_array($order['status'],['payment_exception','paid_stock_exception'],true)): ?><p class="warning">Our team is reviewing your order. <a href="/contact">Get help</a></p><?php endif ?>
        <?php if($shipment && ($shipment['tracking_ref']||$shipment['courier'])): ?>
        <div class="shipment"><?=icon('truck')?><div><b><?=e($shipment['courier'])?></b><br>Tracking ID · <?=e($shipment['tracking_ref'])?></div></div>
        <?php endif ?>
        <h3>Order history</h3>
        <ol class="order-log">
        <?php foreach($events as $event): ?>
            <li><b><?=e($event['headline'])?></b><small><?=e(display_datetime($event['created_at']))?> IST</small>
            <?php if($event['message'] && ($event['event_key']??'')!=='shipped'): ?><div><?=nl2br(e($event['message']))?></div><?php endif ?></li>
        <?php endforeach ?>
        </ol>
        <h3>Items</h3>
        <?php foreach($order['lines'] as $line): ?>
            <div class="bag-item"><img src="<?=e(product_thumb($line))?>" alt="">
            <div><?=e($line['title'])?><div class="small muted"><?=e(option_text($line['options_json']))?> × <?=(int)$line['quantity']?></div>
            <?php if($line['quantity_returned']): ?><small>Returned · <?=(int)$line['quantity_returned']?></small><?php endif ?></div>
            <b><?=money((int)$line['line_subtotal_paise'])?></b></div>
        <?php endforeach ?>
        <dl class="bill"><dt>Subtotal</dt><dd><?=money((int)$order['subtotal_paise'])?></dd>
        <?php if($order['discount_paise']): ?><dt>Discount</dt><dd>−<?=money((int)$order['discount_paise'])?></dd><?php endif ?>
        <dt>Shipping</dt><dd><?=money((int)$order['shipping_paise'])?></dd>
        <dt>Order total</dt><dd><?=money((int)$order['total_paise'])?></dd></dl>
        <?php $refunds=store_query('SELECT COALESCE(SUM(amount_paise),0) FROM refunds WHERE order_id=?',[$id])->fetchColumn();
        if($refunds): ?><p class="saved">Recorded refunds · <?=money((int)$refunds)?></p><?php endif ?>
    </section>
    <?php return ob_get_clean();
}
