<?php
declare(strict_types=1);

function vquote(array $items): array
{
    return CheckoutService::quote($items, $_SESSION['promo'] ?? '');
}

function promo_form(array $q, bool $checkout): string
{
    $code = $_SESSION['promo'] ?? '';
    $error = $q['attribution']['error'];
    $message = $error ? 'That code is invalid or inactive. Try another code or remove it.' :
        ($code!=='' ? 'Code '.$code.' applied'.($q['discount']?' · Saved '.money($q['discount']):'') : '');
    return '<form class="promo" action="/cart/code" method="post">'.csrf_field().
        '<input type="hidden" name="return" value="'.($checkout?'checkout':'cart').'">
        <input name="coupon" aria-label="Coupon code" maxlength="80" placeholder="Coupon code" value="'.e($code).'">
        <button class="secondary">Apply</button>'.($code!==''?'<button class="plain" name="clear" value="1">Remove</button>':'').
        '</form><div class="small" role="status">'.e($message).'</div>';
}

function bag_stamp(array $q):string
{
    return hash('sha256',json_encode([CartService::items(),$q['subtotal'],$q['discount'],$q['shipping'],$q['total'],$_SESSION['promo']??'']));
}

function totals(array $q,bool $checkout=false): string
{
    $net=$q['subtotal']-$q['discount'];
    $threshold=(int)setting('free_shipping_threshold_paise',149900);
    $mrp=0;
    foreach($q['lines'] as $l) $mrp+=max($l['variant']['mrp_paise'],$l['variant']['price_paise'])*$l['quantity'];
    ob_start(); ?>
    <?php if($checkout): ?><input form="delivery" type="hidden" name="reviewed" value="<?=bag_stamp($q)?>"><?php endif ?>
    <div class="delivery-bar">
        <?=icon('truck')?> <?=$q['shipping'] && $threshold>$net?'Add '.money($threshold-$net).' more for free shipping':'Free shipping on this order'?>
        <progress max="<?=max(1,$threshold)?>" value="<?=min($net,max(1,$threshold))?>"></progress>
    </div>
    <?=promo_form($q,$checkout)?>
    <dl class="bill"><dt>Subtotal</dt><dd><?=money($q['subtotal'])?></dd>
    <?php if($q['discount']): ?><dt>Coupon savings</dt><dd>−<?=money($q['discount'])?></dd><?php endif ?>
    <dt>Shipping</dt><dd><?=$q['shipping']?money($q['shipping']):'Free'?></dd>
    <dt>Total payable</dt><dd><?=money($q['total'])?></dd></dl>
    <?php if($mrp>$net): ?><p class="saved">You save <?=money($mrp-$net)?> on products compared with MRP</p><?php endif ?>
    <?php if(!$q['attribution']['error']): ?>
        <?php if($checkout): ?><button class="wide" form="delivery" type="submit" data-pay><?=PaymentSettings::cod()?'Review order':'Review and pay'?> · <?=money($q['total'])?></button>
        <?php else: ?><a class="btn wide" href="/checkout">Checkout · <?=money($q['total'])?> <?=icon('right')?></a><?php endif ?>
    <?php endif ?>
    <?php return ob_get_clean();
}

function basket(array $items,bool $drawer=false): string
{
    if(!$items) return '<div class="empty">'.icon('bag').'<h2>Your bag is empty</h2><a href="/shop" class="btn">Discover Vayuro</a></div>';
    $q=vquote($items);
    ob_start(); ?>
    <div class="<?=$drawer?'drawer-body':'split bag-layout'?>">
    <section>
    <?php foreach($items as $v): ?>
        <article class="bag-item" data-sku="<?=e($v['sku'])?>" data-image="<?=e($v['image_path']??'')?>">
            <a href="/p/<?=e($v['slug'])?>?variant=<?=(int)$v['id']?>"><img src="<?=e(product_thumb($v))?>" alt="<?=e($v['option_value'])?>"></a>
            <div><b><?=e($v['product_title'])?></b><div class="muted small"><?=e($v['option_value'])?></div>
            <form action="/cart/update" method="post"><?=csrf_field()?>
                <input type="hidden" name="variant_id" value="<?=(int)$v['id']?>">
                <div class="counter">
                <button class="plain" name="quantity" value="<?=$v['quantity']-1?>" aria-label="Decrease quantity">−</button>
                <data value="<?=$v['quantity']?>"><?=$v['quantity']?></data>
                <button class="plain" name="quantity" value="<?=$v['quantity']+1?>" aria-label="Increase quantity" <?=$v['quantity']>=20?'disabled':''?>>+</button>
                </div>
                <button class="plain small" name="quantity" value="0">Remove</button>
            </form></div><strong><?=money($v['line_total'])?></strong>
        </article>
    <?php endforeach ?>
    <?=pairing(array_column($items,'slug'))?>
    </section>
    <aside class="card"><h2>Order summary</h2><?=totals($q)?>
        <?=$drawer?'<button class="plain continue" data-dismiss>Keep shopping</button>':'<a class="continue" href="/shop">Continue shopping</a>'?>
    </aside></div>
    <?php return ob_get_clean();
}

function delivery_fields(array $data=[]): string
{
    $fields=['name'=>['Full name','name',160],'phone'=>['Mobile number','tel',18],'email'=>['Email','email',190],
        'pincode'=>['PIN code','postal-code',6],'city'=>['City','address-level2',100],'state'=>['State','address-level1',100],
        'address_line1'=>['House, flat and street','address-line1',255],'address_line2'=>['Area or landmark (optional)','address-line2',255]];
    $html='<div class="address-grid">';
    foreach($fields as $name=>[$label,$auto,$size]){
        $type=in_array($auto,['email','tel'])?$auto:'text';
        $html.='<label>'.$label.'<input name="'.$name.'" type="'.$type.'" autocomplete="'.$auto.'" maxlength="'.$size.'" value="'.e($data[$name]??'').'" '.
            ($name==='address_line2'?'':'required ').($name==='pincode'?'inputmode="numeric" pattern="[1-9][0-9]{5}"':'').'></label>';
    }
    return $html.'</div>';
}

function checkout_view(array $items): string
{
    if(!PaymentSettings::online() && !PaymentSettings::cod())return '<div class="empty"><h1>Checkout is temporarily unavailable</h1><p>Your items are still in your bag. Please try again later or <a href="/contact">contact us</a>.</p><a href="/cart">Back to bag</a></div>';
    $q=vquote($items);
    $profile=shopper();
    $addresses=$profile?addresses($profile['id']):[];
    $prefill=$_SESSION['checkout_draft']??($addresses[0]??['name'=>$profile['name']??'','email'=>$profile['email']??'']);
    $_SESSION['checkout_key']??=bin2hex(random_bytes(24));
    ob_start(); ?>
    <div class="crumbs"><a href="/cart">Bag</a> / Delivery / Payment</div>
    <h1>Checkout</h1>
    <div class="split bag-layout">
    <section class="card">
    <h2>Delivery details</h2>
    <?php if(!$profile): ?><p class="small">Continue as a guest or <a class="under" href="/account?next=checkout">sign in for saved addresses</a>.</p><?php endif ?>
    <?php if($addresses): ?><label>Saved addresses<select data-address><option value="">Choose an address</option>
    <?php foreach($addresses as $a): ?><option value="<?=e(json_encode($a))?>"><?=e($a['address_line1'].' · '.$a['city'])?></option><?php endforeach ?></select></label><?php endif ?>
    <form id="delivery" method="post" action="/checkout" data-once>
    <?=csrf_field()?><input type="hidden" name="checkout_key" value="<?=e($_SESSION['checkout_key'])?>">
    <?=delivery_fields($prefill)?>
    <label>Payment method<select name="payment_method"><?php if(PaymentSettings::online()): ?><option value="prepaid">Pay online with Razorpay</option><?php endif ?>
    <?php if(PaymentSettings::cod()): ?><option value="cod" <?=($prefill['payment_method']??'')==='cod'?'selected':''?>>Cash on delivery</option><?php endif ?></select></label>
    <p class="small">Same-day dispatch across India. Most orders arrive in 2–3 days after dispatch.</p>
    <div class="small" data-pin-info aria-live="polite"></div>
    <?php if(PaymentSettings::online() && PaymentSettings::mode()!=='live'): ?><p class="warning small">Test checkout · No real payment will be collected.</p><?php endif ?>
    <p class="small"><a class="under" href="/policies/shipping">Shipping</a> · <a class="under" href="/policies/returns">Returns</a> · <a class="under" href="/policies/refunds">Refunds</a> · <a class="under" href="/policies/cancellation">Cancellation</a> · <a class="under" href="/policies/payments">Payments</a> · <a class="under" href="/policies/terms">Terms</a> · <a class="under" href="/policies/privacy">Privacy</a></p>
    </form></section>
    <aside class="card"><h2>Your order</h2>
    <?php foreach($items as $v): ?>
        <div class="bag-item"><img src="<?=e(product_thumb($v))?>" alt=""><div><?=e($v['product_title'])?><div class="small muted"><?=e($v['option_value'])?> × <?=$v['quantity']?></div></div><b><?=money($v['line_total'])?></b></div>
    <?php endforeach ?>
    <div data-totals><?=totals($q,true)?></div></aside>
    </div>
    <?php return ob_get_clean();
}

function basket_routes(string $path,string $method): void
{
    $partial=($_SERVER['HTTP_X_VAYURO']??'')==='fragment';
    if($method==='POST' && in_array($path,['/cart/add','/cart/update','/cart/code'],true)){
        post_only();
        $return='/cart';
        try {
            if($path==='/cart/code'){
                $_SESSION['promo']=isset($_POST['clear'])?'':substr(str_post('coupon'),0,80);
                if(str_post('return')==='checkout') $return='/checkout';
            } elseif($path==='/cart/update'){
                CartService::set(int_post('variant_id'),int_post('quantity'));
            } else {
                CartService::add(int_post('variant_id'),int_post('quantity',1));
                if(isset($_POST['buy'])) $return='/checkout';
            }
        }catch(InvalidArgumentException $error){
            if($partial){http_response_code(422);echo e($error->getMessage());exit;}
            flash('error',$error->getMessage());
        }
        if(!$partial) redirect($return);
    } elseif(!($path==='/cart' && $method==='GET')) return;
    $items=CartService::detailed();
    if($partial){
        header('Cache-Control: no-store');
        header('X-Bag-Count: '.array_sum(CartService::items()));
        if(($return??'')==='/checkout' && $items) echo totals(vquote($items),true);
        else echo basket($items,($_SERVER['HTTP_X_DRAWER']??'')==='yes');
    }else page('Your bag','<h1>Your bag</h1><div data-basket>'.basket($items).'</div>');
    exit;
}
