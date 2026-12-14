<?php
declare(strict_types=1);

final class PaymentService
{
    public static function fixtureMode(): bool { return env('APP_ENV')==='local' && env('RAZORPAY_MODE','fixture')==='fixture'; }
    public static function createProviderOrder(array $order): array
    {
        $st=db()->prepare('SELECT * FROM payment_attempts WHERE order_id=? AND status IN ("created","authorized") ORDER BY id DESC LIMIT 1'); $st->execute([(int)$order['id']]); $existing=$st->fetch();
        if($existing) return $existing;
        if(self::fixtureMode()){
            $pid='order_fixture_'.$order['id'].'_'.bin2hex(random_bytes(5));
        }else{
            $res=self::apiRequest('POST','/orders',['amount'=>(int)$order['total_paise'],'currency'=>'INR','receipt'=>$order['public_ref'],'payment_capture'=>1]);
            $pid=$res['id']??throw new RuntimeException('Razorpay did not return an order ID');
        }
        db()->beginTransaction();
        db()->prepare('INSERT INTO payment_attempts(order_id,provider_order_id,amount_paise,currency,status) VALUES(?,?,?,?,?)')
          ->execute([(int)$order['id'],$pid,(int)$order['total_paise'],'INR','created']);
        db()->prepare('UPDATE orders SET razorpay_order_id=? WHERE id=? AND razorpay_order_id IS NULL')->execute([$pid,(int)$order['id']]);
        db()->commit();
        $st=db()->prepare('SELECT * FROM payment_attempts WHERE provider_order_id=?'); $st->execute([$pid]); return $st->fetch();
    }
    public static function browserSignature(string $providerOrderId,string $paymentId): string
    {
        $secret=(string)env('RAZORPAY_KEY_SECRET','');
        if($secret==='' && self::fixtureMode()) $secret='vayuro-local-fixture-secret';
        return hash_hmac('sha256',$providerOrderId.'|'.$paymentId,$secret);
    }
    public static function verifyBrowser(int $orderId,string $providerOrderId,string $paymentId,string $signature): array
    {
        $st=db()->prepare('SELECT * FROM payment_attempts WHERE order_id=? AND provider_order_id=?'); $st->execute([$orderId,$providerOrderId]); $attempt=$st->fetch();
        if(!$attempt) throw new RuntimeException('Payment does not belong to this order');
        if(!hash_equals(self::browserSignature($providerOrderId,$paymentId),$signature)) throw new RuntimeException('Invalid payment signature');
        if(self::fixtureMode()){
            if(!str_starts_with($paymentId,'pay_fixture_')) throw new RuntimeException('Invalid fixture payment identity');
            return self::confirmCaptured($providerOrderId,$paymentId,(int)$attempt['amount_paise'],'INR','browser-fixture');
        }
        $payment=self::apiRequest('GET','/payments/'.rawurlencode($paymentId));
        if(($payment['order_id']??null)!==$providerOrderId) throw new RuntimeException('Payment/order mismatch');
        $status=(string)($payment['status']??'');
        if($status==='authorized'){
            db()->prepare('UPDATE payment_attempts SET provider_payment_id=?,status="authorized" WHERE id=?')->execute([$paymentId,(int)$attempt['id']]);
            db()->prepare('UPDATE orders SET payment_status="authorized" WHERE id=?')->execute([(int)$attempt['order_id']]);
            return CheckoutService::order((int)$attempt['order_id']);
        }
        if($status!=='captured') throw new RuntimeException('Payment has not been captured');
        return self::confirmCaptured($providerOrderId,$paymentId,(int)$payment['amount'],(string)($payment['currency']??''), 'browser');
    }
    public static function receiveWebhook(string $raw,?string $signature): array
    {
        $secret=(string)env('RAZORPAY_WEBHOOK_SECRET','');
        if($secret==='' && self::fixtureMode()) $secret='vayuro-local-webhook-secret';
        $expected=hash_hmac('sha256',$raw,$secret);
        if(!$signature || !hash_equals($expected,$signature)) return ['ok'=>false,'status'=>400,'message'=>'invalid signature'];
        $data=json_decode($raw,true); if(!is_array($data)) return ['ok'=>false,'status'=>400,'message'=>'invalid json'];
        $eventId=(string)($data['id']??hash('sha256',$raw)); $type=(string)($data['event']??'unknown');
        try{
            db()->prepare('INSERT INTO provider_events(event_id,event_type,signature_valid,payload) VALUES(?,?,1,?)')->execute([$eventId,$type,$raw]);
        }catch(PDOException $e){ /* durable duplicate: safe no-op */ }
        self::processStoredEvents(10);
        return ['ok'=>true,'status'=>200,'message'=>'accepted'];
    }
    public static function processStoredEvents(int $limit=50): int
    {
        $st=db()->prepare('SELECT * FROM provider_events WHERE processed=0 AND signature_valid=1 ORDER BY id LIMIT ?');
        $st->bindValue(1,$limit,PDO::PARAM_INT); $st->execute(); $events=$st->fetchAll(); $count=0;
        foreach($events as $event){
            try{
                $data=json_decode((string)$event['payload'],true);
                if(($event['event_type']==='payment.captured' || $event['event_type']==='payment.authorized') && isset($data['payload']['payment']['entity'])){
                    $p=$data['payload']['payment']['entity'];
                    if($event['event_type']==='payment.captured') self::confirmCaptured((string)$p['order_id'],(string)$p['id'],(int)$p['amount'],(string)$p['currency'],'webhook:'.$event['event_id']);
                }
                db()->prepare('UPDATE provider_events SET processed=1,processed_at=UTC_TIMESTAMP(),attempts=attempts+1,last_error=NULL WHERE id=?')->execute([(int)$event['id']]); $count++;
            }catch(Throwable $e){
                db()->prepare('UPDATE provider_events SET attempts=attempts+1,last_error=? WHERE id=?')->execute([substr($e->getMessage(),0,490),(int)$event['id']]);
            }
        }
        return $count;
    }
    public static function confirmCaptured(string $providerOrderId,string $paymentId,int $amount,string $currency,string $source): array
    {
        for($try=0;$try<3;$try++){
          try{
            db()->beginTransaction();
            $st=db()->prepare('SELECT * FROM payment_attempts WHERE provider_order_id=? FOR UPDATE'); $st->execute([$providerOrderId]); $attempt=$st->fetch();
            if(!$attempt) throw new RuntimeException('Unknown Razorpay order');
            $order=CheckoutService::order((int)$attempt['order_id']);
            $st=db()->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE'); $st->execute([(int)$attempt['order_id']]); $locked=$st->fetch();
            if(!$order || !$locked) throw new RuntimeException('Local order missing');
            if((int)$order['total_paise']!==$amount || strtoupper($currency)!=='INR' || (int)$attempt['amount_paise']!==$amount) {
                db()->prepare('UPDATE orders SET status="payment_exception",payment_status="exception",exception_reason=? WHERE id=?')->execute(['Captured payment amount or currency mismatch',(int)$order['id']]);
                db()->commit(); throw new RuntimeException('Payment amount or currency mismatch');
            }
            $dup=db()->prepare('SELECT pa.order_id FROM payment_attempts pa WHERE pa.provider_payment_id=? AND pa.status="captured" LIMIT 1'); $dup->execute([$paymentId]); $existing=$dup->fetch();
            if($existing && (int)$existing['order_id']===(int)$order['id']){ db()->commit(); return CheckoutService::order((int)$order['id']); }
            if($existing){ db()->prepare('UPDATE orders SET status="payment_exception",payment_status="exception",exception_reason="Duplicate provider payment identity" WHERE id=?')->execute([(int)$order['id']]); db()->commit(); throw new RuntimeException('Duplicate payment identity'); }
            if($order['payment_status']==='captured'){
                if(($attempt['provider_payment_id']??null)===$paymentId){db()->commit();return CheckoutService::order((int)$order['id']);}
                db()->prepare('UPDATE orders SET status="payment_exception",exception_reason="Second successful payment requires refund review" WHERE id=?')->execute([(int)$order['id']]);
                db()->commit(); return CheckoutService::order((int)$order['id']);
            }
            db()->prepare('UPDATE payment_attempts SET provider_payment_id=?,status="captured" WHERE id=?')->execute([$paymentId,(int)$attempt['id']]);
            $activeReservations=(int)db()->query('SELECT COUNT(*) FROM reservations r JOIN order_lines ol ON ol.id=r.order_line_id WHERE ol.order_id='.(int)$order['id'].' AND r.state="active"')->fetchColumn();
            $expired=(int)db()->query('SELECT COUNT(*) FROM reservations r JOIN order_lines ol ON ol.id=r.order_line_id WHERE ol.order_id='.(int)$order['id'].' AND r.state="active" AND r.expires_at<=UTC_TIMESTAMP()')->fetchColumn();
            try{
                if($activeReservations>0 && $expired===0){
                    InventoryService::consumeReservationsForOrder((int)$order['id']);
                }else{
                    InventoryService::releaseOrderReservations((int)$order['id']);
                    self::allocateLateStock((int)$order['id']);
                }
                db()->prepare('UPDATE orders SET status="confirmed",payment_status="captured",fulfilment_status="confirmed",paid_at=COALESCE(paid_at,UTC_TIMESTAMP()),exception_reason=NULL WHERE id=?')->execute([(int)$order['id']]);
            }catch(Throwable $stockError){
                db()->prepare('UPDATE orders SET status="paid_stock_exception",payment_status="captured",fulfilment_status="awaiting_resolution",paid_at=COALESCE(paid_at,UTC_TIMESTAMP()),exception_reason=? WHERE id=?')->execute(['Captured payment needs stock reconciliation: '.$stockError->getMessage(),(int)$order['id']]);
            }
            audit(null,'payment_captured','order',(string)$order['id'],['source'=>$source,'payment'=>$paymentId]);
            db()->commit(); return CheckoutService::order((int)$order['id']);
          }catch(PDOException $e){ if(db()->inTransaction())db()->rollBack(); if($try===2 || !str_contains($e->getMessage(),'Deadlock')) throw $e; }
          catch(Throwable $e){ if(db()->inTransaction())db()->rollBack(); throw $e; }
        }
        throw new RuntimeException('Unable to confirm payment');
    }
    private static function allocateLateStock(int $orderId): void
    {
        $lines=CheckoutService::lines($orderId);
        foreach($lines as $l){
            $key='late-capture-order-'.$orderId.'-line-'.$l['id'];
            $chk=db()->prepare('SELECT id FROM stock_movements WHERE source_key=?'); $chk->execute([$key]); if($chk->fetch()) continue;
            $st=db()->prepare('SELECT stock_on_hand FROM variants WHERE id=? FOR UPDATE'); $st->execute([(int)$l['variant_id']]); $stock=(int)$st->fetchColumn();
            $st=db()->prepare('SELECT COALESCE(SUM(r.quantity),0) FROM reservations r JOIN order_lines ol ON ol.id=r.order_line_id WHERE r.variant_id=? AND r.state="active" AND r.expires_at>UTC_TIMESTAMP() AND ol.order_id<>?');
            $st->execute([(int)$l['variant_id'],$orderId]); $reserved=(int)$st->fetchColumn();
            if($stock-$reserved < (int)$l['quantity']) throw new RuntimeException('variant '.$l['sku'].' is sold out');
            db()->prepare('UPDATE variants SET stock_on_hand=stock_on_hand-? WHERE id=?')->execute([(int)$l['quantity'],(int)$l['variant_id']]);
            db()->prepare('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes) VALUES(?,?,?,?,?)')->execute([(int)$l['variant_id'],-(int)$l['quantity'],'late_capture',$key,'Late capture reallocation']);
        }
    }
    public static function reconcilePending(int $limit=50): int
    {
        if(self::fixtureMode()) return 0;
        $st=db()->prepare('SELECT DISTINCT pa.* FROM payment_attempts pa JOIN orders o ON o.id=pa.order_id WHERE pa.status IN ("created","authorized") AND o.payment_status NOT IN ("captured","failed") ORDER BY pa.id LIMIT ?');
        $st->bindValue(1,$limit,PDO::PARAM_INT);$st->execute();$rows=$st->fetchAll();$n=0;
        foreach($rows as $a){
            try{
                $payments=self::apiRequest('GET','/orders/'.rawurlencode($a['provider_order_id']).'/payments');
                foreach(($payments['items']??[]) as $p) if(($p['status']??'')==='captured') self::confirmCaptured($a['provider_order_id'],$p['id'],(int)$p['amount'],$p['currency'],'reconciliation');
                $n++;
            }catch(Throwable $e){ audit(null,'reconcile_error','payment_attempt',(string)$a['id'],['error'=>$e->getMessage()]); }
        }
        return $n;
    }

    public static function resolvePaidStock(int $orderId,int $adminId,string $note=''): void
    {
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$st->execute([$orderId]);$o=$st->fetch();
        if(!$o || $o['status']!=='paid_stock_exception'){db()->rollBack();throw new RuntimeException('Order is not waiting for stock resolution');}
        self::allocateLateStock($orderId);
        db()->prepare('UPDATE orders SET status="confirmed",fulfilment_status="confirmed",exception_reason=NULL WHERE id=?')->execute([$orderId]);
        audit($adminId,'paid_stock_resolved','order',(string)$orderId,['note'=>$note]);
        db()->commit();
    }
    private static function apiRequest(string $method,string $path,?array $body=null): array
    {
        $key=(string)env('RAZORPAY_KEY_ID','');$secret=(string)env('RAZORPAY_KEY_SECRET','');
        if(!$key||!$secret||str_contains($key,'REPLACE')) throw new RuntimeException('Razorpay API credentials are not configured');
        $ch=curl_init('https://api.razorpay.com/v1'.$path);
        curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_USERPWD=>$key.':'.$secret,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_TIMEOUT=>20,CURLOPT_HTTPHEADER=>['Content-Type: application/json']]);
        if($body!==null) curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($body));
        $raw=curl_exec($ch);$code=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);$err=curl_error($ch);curl_close($ch);
        if($raw===false) throw new RuntimeException('Razorpay connection failed: '.$err);
        $data=json_decode((string)$raw,true);
        if($code>=400) throw new RuntimeException('Razorpay API error '.$code.': '.(is_array($data)?json_encode($data):(string)$raw));
        return is_array($data)?$data:[];
    }
}
