<?php
declare(strict_types=1);

final class OrderService
{
    public static function ship(int $orderId,string $courier,string $tracking,int $adminId): void
    {
        $courier=trim($courier);$tracking=trim($tracking);
        if(!$courier || !$tracking || strlen($courier)>120 || strlen($tracking)>120 || preg_match('/[[:cntrl:]]/',$courier.$tracking))
            throw new InvalidArgumentException('Enter a valid courier and tracking reference.');
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$st->execute([$orderId]);$o=$st->fetch();
        if(!$o){db()->rollBack();throw new RuntimeException('Order not found');}
        if($o['fulfilment_status']!=='confirmed'){db()->rollBack();throw new RuntimeException('Only confirmed orders can be shipped');}
        db()->prepare('INSERT INTO shipments(order_id,courier,tracking_ref,shipped_at,created_by) VALUES(?,?,?,UTC_TIMESTAMP(),?)')->execute([$orderId,$courier,$tracking,$adminId]);
        db()->prepare('UPDATE orders SET fulfilment_status="shipped",status="shipped" WHERE id=?')->execute([$orderId]);
        OrderUpdates::record($orderId,'shipped','Order shipped',"Your parcel is on its way.\nCourier: ".$courier."\nTracking reference: ".$tracking);
        audit($adminId,'order_shipped','order',(string)$orderId,['courier'=>$courier,'tracking'=>$tracking]);
        db()->commit();
    }

    public static function deliver(int $orderId,int $adminId): void
    {
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$st->execute([$orderId]);$o=$st->fetch();
        if(!$o){db()->rollBack();throw new RuntimeException('Order not found');}
        if(!in_array($o['fulfilment_status'],['confirmed','shipped'],true)){db()->rollBack();throw new RuntimeException('Only confirmed or shipped orders can be marked delivered');}
        db()->prepare('UPDATE shipments SET delivered_at=UTC_TIMESTAMP() WHERE order_id=? AND delivered_at IS NULL')->execute([$orderId]);
        db()->prepare('UPDATE orders SET fulfilment_status="delivered",status="delivered",delivered_at=UTC_TIMESTAMP() WHERE id=?')->execute([$orderId]);
        OrderUpdates::record($orderId,'delivered','Order delivered','Your order was marked delivered. Please contact us if you did not receive it.');
        audit($adminId,'order_delivered','order',(string)$orderId,[]);
        db()->commit();
    }

    public static function collectCod(int $orderId,int $adminId): void
    {
        db()->beginTransaction();
        $changed=store_query("UPDATE orders SET payment_status='cod_collected',cod_collected_at=UTC_TIMESTAMP() WHERE id=? AND payment_method='cod' AND payment_status='cod_pending' AND fulfilment_status='delivered'",[$orderId]);
        if(!$changed->rowCount()){db()->rollBack();throw new InvalidArgumentException('Only delivered, unpaid COD orders can be collected.');}
        OrderUpdates::record($orderId,'cod_collected','Payment received','Cash on delivery payment was recorded for your order.');
        audit($adminId,'cod_collection_recorded','order',(string)$orderId,[]);
        db()->commit();
    }

    public static function rto(int $orderId,int $adminId,string $reason): void
    {
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$st->execute([$orderId]);$o=$st->fetch();
        if(!$o){db()->rollBack();throw new RuntimeException('Order not found');}
        if(!in_array($o['fulfilment_status'],['confirmed','shipped'],true)){db()->rollBack();throw new RuntimeException('RTO applies to undelivered confirmed/shipped orders');}
        foreach(CheckoutService::lines($orderId) as $line) InventoryService::restockLine((int)$line['id'],(int)$line['quantity'],'RTO received and inspected');
        self::reconcileLineEntitlements($orderId);
        db()->prepare('UPDATE orders SET status="rto",fulfilment_status="rto",exception_reason=? WHERE id=?')->execute([$reason,$orderId]);
        OrderUpdates::record($orderId,'rto','Returned to sender','The parcel has been returned to us. Contact support for the next steps.');
        audit($adminId,'order_rto','order',(string)$orderId,['reason'=>$reason]);
        db()->commit();
    }


    public static function expireUnpaidOrders(int $olderThanMinutes=1440): int
    {
        $st=db()->prepare('SELECT id FROM orders WHERE payment_method="prepaid" AND payment_status="awaiting_payment" AND created_at<=DATE_SUB(UTC_TIMESTAMP(), INTERVAL '.max(1,$olderThanMinutes).' MINUTE) ORDER BY id LIMIT 100');
        $st->execute();$ids=$st->fetchAll(PDO::FETCH_COLUMN);$count=0;
        foreach($ids as $orderId){
            db()->beginTransaction();
            $q=db()->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$q->execute([(int)$orderId]);$o=$q->fetch();
            if(!$o || $o['payment_status']!=='awaiting_payment' || $o['payment_method']!=='prepaid'){db()->rollBack();continue;}
            InventoryService::releaseOrderReservations((int)$orderId);
            db()->prepare('UPDATE orders SET status="expired",payment_status="expired",fulfilment_status="cancelled",exception_reason="Prepaid checkout expired without confirmed capture" WHERE id=?')->execute([(int)$orderId]);
            $lines=db()->prepare('SELECT id FROM order_lines WHERE order_id=?');$lines->execute([(int)$orderId]);
            foreach($lines->fetchAll(PDO::FETCH_COLUMN) as $lineId) CommissionService::voidLine((int)$lineId,'expire-order-'.$orderId);
            OrderUpdates::record((int)$orderId,'expired','Checkout expired','The payment window closed without a confirmed payment. Contact us if you were charged.');
            audit(null,'prepaid_order_expired','order',(string)$orderId,['older_than_minutes'=>$olderThanMinutes]);
            db()->commit();$count++;
        }
        return $count;
    }

    public static function recordRefund(int $orderId,int $amount,string $providerId,string $status,string $reason,int $adminId): void
    {
        if($amount<=0) throw new InvalidArgumentException('Refund amount must be positive');
        db()->beginTransaction();
        $o=store_query('SELECT total_paise,payment_status FROM orders WHERE id=? FOR UPDATE',[$orderId])->fetch();
        if(!$o || !in_array($o['payment_status'],['captured','partially_refunded','cod_collected'],true) || trim($providerId)===''){
            db()->rollBack();throw new InvalidArgumentException('An eligible payment and unique refund reference are required.');
        }
        $total=(int)$o['total_paise'];
        $st=db()->prepare('SELECT COALESCE(SUM(amount_paise),0) FROM refunds WHERE order_id=?');$st->execute([$orderId]);$used=(int)$st->fetchColumn();
        if($used+$amount>$total){db()->rollBack();throw new InvalidArgumentException('Refund exceeds captured order amount');}
        db()->prepare('INSERT INTO refunds(order_id,provider_refund_id,amount_paise,status,reason) VALUES(?,?,?,?,?)')->execute([$orderId,$providerId!==''?$providerId:null,$amount,$status,$reason]);
        $refundId=(int)db()->lastInsertId();
        OrderUpdates::record($orderId,'refund-'.$refundId,'Refund recorded','A refund of '.money($amount).' was recorded for this order. Bank credit may take additional time.');
        $newTotal=$used+$amount;
        $paymentStatus=$newTotal>=$total?'refunded':'partially_refunded';
        db()->prepare('UPDATE orders SET payment_status=? WHERE id=?')->execute([$paymentStatus,$orderId]);
        audit($adminId,'refund_recorded','order',(string)$orderId,['amount'=>$amount,'provider'=>$providerId,'status'=>$status]);
        db()->commit();
    }

    public static function resolveException(int $orderId,int $adminId,string $note): void
    {
        db()->beginTransaction();
        $row=store_query('SELECT * FROM orders WHERE id=? FOR UPDATE',[$orderId])->fetch();
        if(!$row || $row['status']!=='payment_exception' || $row['payment_status']!=='captured'){
            db()->rollBack();throw new InvalidArgumentException('Verify payment with the provider before resolving this exception.');
        }
        $next=$row['fulfilment_status']==='awaiting_resolution'?'confirmed':$row['fulfilment_status'];
        store_query('UPDATE orders SET status=?,fulfilment_status=?,exception_reason=NULL WHERE id=?',[$next,$next,$orderId]);
        if($next==='confirmed')OrderUpdates::record($orderId,'confirmed','Order confirmed','Your order is confirmed.');
        audit($adminId,'exception_resolved','order',(string)$orderId,['note'=>$note]);
        db()->commit();
    }

    private static function reconcileLineEntitlements(int $orderId): void
    {
        $st=db()->prepare('SELECT id FROM order_lines WHERE order_id=?');$st->execute([$orderId]);
        foreach($st->fetchAll(PDO::FETCH_COLUMN) as $lineId) CommissionService::voidLine((int)$lineId,'rto-order-'.$orderId);
    }
}
