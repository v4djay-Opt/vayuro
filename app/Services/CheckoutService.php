<?php
declare(strict_types=1);

final class CheckoutService
{
    public static function quote(array $cartItems, ?string $couponCode): array
    {
        $attribution=AffiliateService::resolveAttribution($couponCode);
        $lines=[]; $subtotal=0; $vid=1;
        foreach($cartItems as $item){
            $qty=(int)$item['quantity']; $lineSub=(int)$item['price_paise']*$qty; $subtotal+=$lineSub;
            $lines[]=['variant'=>$item,'quantity'=>$qty,'line_subtotal'=>$lineSub,'_sort'=>$vid++];
        }
        $eligibleSubtotal=0;
        foreach($lines as $l) if((int)($l['variant']['coupon_eligible'] ?? 1)) $eligibleSubtotal+=(int)$l['line_subtotal'];
        $discount=0;
        if($attribution['type']==='coupon' && $eligibleSubtotal>0) $discount=round_half_up($eligibleSubtotal*((int)$attribution['discount_bps'])/10000);
        $alloc=[];
        if($discount>0 && $eligibleSubtotal>0){
            $parts=[]; $allocated=0;
            foreach($lines as $i=>$l){
                if(!(int)($l['variant']['coupon_eligible'] ?? 1)) continue;
                $exact=$discount*$l['line_subtotal']/$eligibleSubtotal; $floor=(int)floor($exact); $alloc[$i]=$floor; $allocated+=$floor;
                $parts[]=['i'=>$i,'frac'=>$exact-$floor,'line'=>$l['_sort']];
            }
            usort($parts,fn($a,$b)=>($b['frac']<=> $a['frac']) ?: ($a['line']<=> $b['line']));
            $left=$discount-$allocated;
            for($n=0;$left>0 && $parts;$n=($n+1)%count($parts)){$alloc[$parts[$n]['i']]++;$left--;}
        }
        $merchandise=$subtotal-$discount;
        $flat=(int)setting('shipping_flat_paise',(int)env('SHIPPING_FLAT_PAISE',7900));
        $freeAt=(int)setting('free_shipping_threshold_paise',(int)env('FREE_SHIPPING_THRESHOLD_PAISE',149900));
        $shipping=$subtotal===0?0:($merchandise>=$freeAt?0:$flat);
        foreach($lines as $i=>&$l){
            $l['discount_allocated']=$alloc[$i]??0;
            $l['commission_base']=$l['line_subtotal']-$l['discount_allocated'];
            $rate=0;
            if($attribution['creator'] && (int)($l['variant']['commission_eligible'] ?? 1)) $rate=AffiliateService::rateFor((int)$attribution['creator']['id'],(int)$l['variant']['product_id'],(int)$attribution['creator']['commission_bps']);
            $l['commission_rate']=$rate;
            $l['commission_amount']=$rate?round_half_up($l['commission_base']*$rate/10000):0;
        }
        return ['lines'=>$lines,'subtotal'=>$subtotal,'discount'=>$discount,'shipping'=>$shipping,'total'=>$merchandise+$shipping,'currency'=>'INR','attribution'=>$attribution];
    }
    public static function validateCustomer(array $in): array
    {
        $out=[];
        foreach(['name','email','phone','address_line1','city','state','pincode'] as $f) $out[$f]=trim((string)($in[$f]??''));
        $out['address_line2']=trim((string)($in['address_line2']??''));
        if(strlen($out['name'])<2) throw new InvalidArgumentException('Enter your full name');
        if(!filter_var($out['email'],FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a valid email address');
        if(!preg_match('/^[0-9+\- ]{8,18}$/',$out['phone'])) throw new InvalidArgumentException('Enter a valid phone number');
        foreach(['address_line1','city','state'] as $f) if(strlen($out[$f])<2) throw new InvalidArgumentException('Complete the delivery address');
        if(!preg_match('/^[1-9][0-9]{5}$/',$out['pincode'])) throw new InvalidArgumentException('Enter a valid 6 digit pincode');
        return $out;
    }
    public static function createOrder(array $cartDetails,array $customerInput,string $checkoutKey,?string $couponCode,string $method='prepaid'): array
    {
        if(!$cartDetails) throw new InvalidArgumentException('Your cart is empty');
        if(!preg_match('/^[A-Za-z0-9_-]{12,100}$/',$checkoutKey)) throw new InvalidArgumentException('Invalid checkout key');
        $existing=self::orderByCheckoutKey($checkoutKey); if($existing) return $existing;
        $customer=self::validateCustomer($customerInput);
        $serverCart=[];
        foreach($cartDetails as $item){
            $variantId=(int)($item['id'] ?? $item['variant_id'] ?? 0);$quantity=(int)($item['quantity'] ?? 0);
            $variant=CatalogService::variant($variantId);
            if(!$variant || $quantity<1 || $quantity>20) throw new InvalidArgumentException('A selected product is unavailable');
            $variant['quantity']=$quantity;
            $serverCart[]=$variant;
        }
        $quote=self::quote($serverCart,$couponCode);
        if($quote['attribution']['error']) throw new InvalidArgumentException($quote['attribution']['error']);
        if(!in_array($method,['prepaid','cod'],true) || ($method==='cod'?!PaymentSettings::cod():!PaymentSettings::online()))
            throw new InvalidArgumentException('Choose an available payment method.');
        $minutes=max(1,(int)setting('reservation_minutes',(int)env('RESERVATION_MINUTES',15)));
        $tracking=bin2hex(random_bytes(32)); $public='VYR'.strtoupper(bin2hex(random_bytes(5)));
        $att=$quote['attribution']; $creatorId=$att['creator']?(int)$att['creator']['id']:null;
        try{
          db()->beginTransaction();
          $variantIds=array_map(fn($l)=>(int)$l['variant']['id'],$quote['lines']); sort($variantIds);
          foreach($variantIds as $vid){
            $st=db()->prepare('SELECT v.id,v.sku,v.stock_on_hand,v.active,p.title,p.active product_active FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=? FOR UPDATE');
            $st->execute([$vid]); $v=$st->fetch();
            $rst=db()->prepare('SELECT COALESCE(SUM(quantity),0) FROM reservations WHERE variant_id=? AND state="active" AND expires_at>UTC_TIMESTAMP()');
            $rst->execute([$vid]); $reserved=(int)$rst->fetchColumn();
            $need=0; foreach($quote['lines'] as $l) if((int)$l['variant']['id']===$vid) $need+=(int)$l['quantity'];
            if(!$v || !(int)$v['active'] || !(int)$v['product_active']) throw new InvalidArgumentException('A selected product is unavailable');
            if((int)$v['stock_on_hand']-$reserved < $need) throw new InvalidArgumentException('Only '.max(0,(int)$v['stock_on_hand']-$reserved).' unit(s) remain for '.$v['title'].' '.$v['sku'].'. Please reduce quantity.');
          }
          db()->prepare('INSERT INTO orders(public_ref,checkout_key,tracking_token_hash,customer_name,email,phone,address_line1,address_line2,city,state,pincode,payment_method,status,payment_status,fulfilment_status,subtotal_paise,discount_paise,shipping_paise,total_paise,currency,creator_id,attribution_type,attribution_campaign,link_id,coupon_code,rules_version) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$public,$checkoutKey,hash('sha256',$tracking),$customer['name'],$customer['email'],$customer['phone'],$customer['address_line1'],$customer['address_line2'],$customer['city'],$customer['state'],$customer['pincode'],$method,
              $method==='cod'?'confirmed':'awaiting_payment',$method==='cod'?'cod_pending':'awaiting_payment',$method==='cod'?'confirmed':'awaiting_confirmation',
              $quote['subtotal'],$quote['discount'],$quote['shipping'],$quote['total'],'INR',$creatorId,$att['type'],$att['campaign'],$att['link_id'],$att['coupon_code'],'demo-v1']);
          $orderId=(int)db()->lastInsertId();
          if(!empty($_SESSION['shopper_id'])){
              db()->prepare('INSERT INTO shopper_orders(order_id,shopper_id) VALUES(?,?)')->execute([$orderId,(int)$_SESSION['shopper_id']]);
          }
          foreach($quote['lines'] as $l){
            $v=$l['variant'];
            db()->prepare('INSERT INTO order_lines(order_id,variant_id,sku,title,options_json,quantity,unit_price_paise,line_subtotal_paise,discount_allocated_paise,commission_base_paise,commission_rate_bps,commission_amount_paise) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
              ->execute([$orderId,(int)$v['id'],$v['sku'],$v['product_title'],json_encode([$v['option_name']=>$v['option_value']]),(int)$l['quantity'],(int)$v['price_paise'],(int)$l['line_subtotal'],(int)$l['discount_allocated'],(int)$l['commission_base'],(int)$l['commission_rate'],(int)$l['commission_amount']]);
            $lineId=(int)db()->lastInsertId();
            db()->prepare('INSERT INTO reservations(order_line_id,variant_id,quantity,expires_at) VALUES(?,?,?,DATE_ADD(UTC_TIMESTAMP(), INTERVAL '.(int)$minutes.' MINUTE))')->execute([$lineId,(int)$v['id'],(int)$l['quantity']]);
            if($creatorId && (int)$l['commission_amount']!==0){
              db()->prepare('INSERT INTO commission_entries(creator_id,order_line_id,amount_paise,status,event_type,source_key) VALUES(?,?,?,?,?,?)')
                ->execute([$creatorId,$lineId,(int)$l['commission_amount'],'pending','order_placed','order-line-'.$lineId.'-initial']);
            }
          }
          if($method==='cod'){
              InventoryService::consumeReservationsForOrder($orderId);
              OrderUpdates::record($orderId,'confirmed','Order confirmed','Your cash on delivery order is confirmed. We will let you know when it ships.');
          }
          db()->commit();
        }catch(Throwable $e){ if(db()->inTransaction())db()->rollBack(); if(str_contains($e->getMessage(),'Duplicate')) { $ex=self::orderByCheckoutKey($checkoutKey); if($ex)return $ex; } throw $e; }
        $order=self::orderByCheckoutKey($checkoutKey); $order['tracking_token']=$tracking; $_SESSION['order_tokens'][$order['public_ref']]=$tracking;

        return $order;
    }
    public static function orderByCheckoutKey(string $key): ?array
    {
        $st=db()->prepare('SELECT * FROM orders WHERE checkout_key=?'); $st->execute([$key]); $o=$st->fetch(); if(!$o)return null;
        $o['lines']=self::lines((int)$o['id']); return $o;
    }
    public static function order(int $id): ?array
    {
        $st=db()->prepare('SELECT * FROM orders WHERE id=?'); $st->execute([$id]); $o=$st->fetch(); if(!$o)return null; $o['lines']=self::lines($id); return $o;
    }
    public static function orderByPublic(string $ref): ?array
    {
        $st=db()->prepare('SELECT * FROM orders WHERE public_ref=?'); $st->execute([$ref]); $o=$st->fetch(); if(!$o)return null; $o['lines']=self::lines((int)$o['id']); return $o;
    }
    public static function lines(int $orderId): array
    {
        $st=db()->prepare('SELECT ol.*,v.image_path FROM order_lines ol LEFT JOIN variants v ON v.id=ol.variant_id WHERE ol.order_id=? ORDER BY ol.id'); $st->execute([$orderId]); return $st->fetchAll();
    }
    public static function trackingOrder(string $token): ?array
    {
        if(!preg_match('/^[a-f0-9]{64}$/',$token)) return null;
        $st=db()->prepare('SELECT * FROM orders WHERE tracking_token_hash=?'); $st->execute([hash('sha256',$token)]); $o=$st->fetch(); if(!$o)return null; $o['lines']=self::lines((int)$o['id']); return $o;
    }
}
