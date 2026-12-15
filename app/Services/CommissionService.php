<?php
declare(strict_types=1);

final class CommissionService
{
    public static function releaseEligible(): int
    {
        $days=max(0,(int)setting('return_window_days',(int)env('RETURN_WINDOW_DAYS',7)));
        $st=db()->prepare('SELECT DISTINCT o.id FROM orders o JOIN order_lines ol ON ol.order_id=o.id JOIN commission_entries ce ON ce.order_line_id=ol.id
          WHERE ce.status="pending" AND o.fulfilment_status IN ("delivered","partially_returned","returned") AND o.delivered_at IS NOT NULL AND DATE_ADD(o.delivered_at, INTERVAL '.(int)$days.' DAY)<=UTC_TIMESTAMP()
          AND (o.payment_status="captured" OR (o.payment_method="cod" AND o.cod_collected_at IS NOT NULL))
          AND NOT EXISTS (SELECT 1 FROM return_lines open_r JOIN order_lines open_ol ON open_ol.id=open_r.order_line_id WHERE open_ol.order_id=o.id AND open_r.state="requested")');
        $st->execute();$orders=$st->fetchAll(PDO::FETCH_COLUMN);$n=0;
        foreach($orders as $oid){
            db()->beginTransaction();
            $q=db()->prepare('UPDATE commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id SET ce.status="payable",ce.eligibility_at=UTC_TIMESTAMP() WHERE ol.order_id=? AND ce.status="pending"');
            $q->execute([(int)$oid]);$n+=$q->rowCount();
            audit(null,'earnings_released','order',(string)$oid,['entries'=>$q->rowCount()]);
            db()->commit();
        }
        return $n;
    }

    public static function requestReturn(int $orderLineId,int $quantity,?int $adminId,string $reason=''): int
    {
        if($quantity<1) throw new InvalidArgumentException('Return quantity must be positive');
        db()->beginTransaction();
        $st=db()->prepare('SELECT ol.*,o.id order_id,o.fulfilment_status FROM order_lines ol JOIN orders o ON o.id=ol.order_id WHERE ol.id=? FOR UPDATE');
        $st->execute([$orderLineId]);$l=$st->fetch();
        if(!$l){db()->rollBack();throw new RuntimeException('Order line not found');}
        if(!in_array($l['fulfilment_status'],['delivered','partially_returned'],true)){
            db()->rollBack();throw new InvalidArgumentException('Only delivered items can be returned.');
        }
        $q=db()->prepare('SELECT COALESCE(SUM(quantity),0) FROM return_lines WHERE order_line_id=? AND state="requested"');$q->execute([$orderLineId]);$open=(int)$q->fetchColumn();
        if((int)$l['quantity_returned']+$open+$quantity>(int)$l['quantity']){db()->rollBack();throw new InvalidArgumentException('Return quantity exceeds delivered quantity');}
        db()->prepare('INSERT INTO return_lines(order_line_id,quantity,state,reason,created_by) VALUES(?,?,"requested",?,?)')->execute([$orderLineId,$quantity,$reason,$adminId]);
        $id=(int)db()->lastInsertId();
        OrderUpdates::record((int)$l['order_id'],'return-request-'.$id,'Return requested',$quantity.' × '.$l['title'].' is under review.');
        audit($adminId,'return_requested','order_line',(string)$orderLineId,['quantity'=>$quantity,'reason'=>$reason,'return_id'=>$id]);
        db()->commit();return $id;
    }

    public static function recordReturn(int $orderLineId,int $quantity,?int $adminId,string $reason='',bool $restock=false): int
    {
        if($quantity<1) throw new InvalidArgumentException('Return quantity must be positive');
        db()->beginTransaction();
        $st=db()->prepare('SELECT ol.*,o.id order_id,o.creator_id,o.status order_status,o.fulfilment_status FROM order_lines ol JOIN orders o ON o.id=ol.order_id WHERE ol.id=? FOR UPDATE');
        $st->execute([$orderLineId]);$l=$st->fetch();
        if(!$l){db()->rollBack();throw new RuntimeException('Order line not found');}
        if(!in_array($l['fulfilment_status'],['delivered','partially_returned'],true)){
            db()->rollBack();throw new InvalidArgumentException('Only delivered items can be returned.');
        }
        self::assertReturnQuantityAvailable($l,$quantity);
        db()->prepare('INSERT INTO return_lines(order_line_id,quantity,state,reason,created_by,resolved_at) VALUES(?,?,"received",?,?,UTC_TIMESTAMP())')->execute([$orderLineId,$quantity,$reason,$adminId]);
        $returnId=(int)db()->lastInsertId();
        self::applyAcceptedReturn($l,$returnId,$quantity,$restock);
        audit($adminId,'return_recorded','order_line',(string)$orderLineId,['quantity'=>$quantity,'reason'=>$reason]);
        db()->commit();return $returnId;
    }

    public static function resolveReturnRequest(int $returnId,?int $adminId,bool $accept,bool $restock=false): void
    {
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM return_lines WHERE id=? FOR UPDATE');$st->execute([$returnId]);$r=$st->fetch();
        if(!$r || $r['state']!=='requested'){db()->rollBack();throw new RuntimeException('Return request is not open');}
        if(!$accept){
            db()->prepare('UPDATE return_lines SET state="rejected",resolved_at=UTC_TIMESTAMP() WHERE id=?')->execute([$returnId]);
            $item=store_query('SELECT order_id,title FROM order_lines WHERE id=?',[$r['order_line_id']])->fetch();
            OrderUpdates::record((int)$item['order_id'],'return-decision-'.$returnId,'Return declined','Your return request for '.$item['title'].' was declined. Contact us if you need help.');
            audit($adminId,'return_rejected','return_line',(string)$returnId,[]);
            db()->commit();return;
        }
        $st=db()->prepare('SELECT ol.*,o.id order_id,o.creator_id,o.status order_status,o.fulfilment_status FROM order_lines ol JOIN orders o ON o.id=ol.order_id WHERE ol.id=? FOR UPDATE');
        $st->execute([(int)$r['order_line_id']]);$l=$st->fetch();
        if(!$l){db()->rollBack();throw new RuntimeException('Order line not found');}
        if(!in_array($l['fulfilment_status'],['delivered','partially_returned'],true)){
            db()->rollBack();throw new InvalidArgumentException('Only delivered items can be returned.');
        }
        self::assertReturnQuantityAvailable($l,(int)$r['quantity'],$returnId);
        db()->prepare('UPDATE return_lines SET state="received",resolved_at=UTC_TIMESTAMP() WHERE id=?')->execute([$returnId]);
        self::applyAcceptedReturn($l,$returnId,(int)$r['quantity'],$restock);
        audit($adminId,'return_accepted','return_line',(string)$returnId,['restock'=>$restock]);
        db()->commit();
    }

    private static function assertReturnQuantityAvailable(array $l,int $quantity,?int $excludingReturnId=null): void
    {
        $sql='SELECT COALESCE(SUM(quantity),0) FROM return_lines WHERE order_line_id=? AND state="requested"';$args=[(int)$l['id']];
        if($excludingReturnId){$sql.=' AND id<>?';$args[]=$excludingReturnId;}
        $st=db()->prepare($sql);$st->execute($args);$open=(int)$st->fetchColumn();
        if((int)$l['quantity_returned']+$open+$quantity>(int)$l['quantity']) throw new InvalidArgumentException('Return quantity exceeds delivered quantity');
    }

    private static function applyAcceptedReturn(array $l,int $returnId,int $quantity,bool $restock): void
    {
        $orderLineId=(int)$l['id'];
        db()->prepare('UPDATE order_lines SET quantity_returned=quantity_returned+? WHERE id=?')->execute([$quantity,$orderLineId]);
        $returned=(int)$l['quantity_returned']+$quantity;$retained=(int)$l['quantity']-$returned;
        $entitlement=round_half_up(((int)$l['commission_base_paise']*$retained/max(1,(int)$l['quantity']))*((int)$l['commission_rate_bps'])/10000);
        if($l['creator_id']){
            $st=db()->prepare('SELECT status,COALESCE(SUM(amount_paise),0) total,COUNT(*) cnt FROM commission_entries WHERE order_line_id=? AND status<>"void" GROUP BY status');
            $st->execute([$orderLineId]);$by=[];foreach($st as $r)$by[$r['status']]=(int)$r['total'];
            $current=array_sum($by);$delta=$current-$entitlement;
            if($delta!==0){
                $status=(isset($by['paid'])||isset($by['reserved'])||isset($by['payable']))?'payable':'pending';
                db()->prepare('INSERT INTO commission_entries(creator_id,order_line_id,amount_paise,status,event_type,source_key) VALUES(?,?,?,?,?,?)')
                  ->execute([(int)$l['creator_id'],$orderLineId,-$delta,$status,'return_adjustment','return-'.$returnId.'-line-'.$orderLineId]);
            }
        }
        if($restock) InventoryService::restockLine($orderLineId,$quantity,'Approved returned quantity restocked');
        $st=db()->prepare('SELECT SUM(quantity) q,SUM(quantity_returned) r FROM order_lines WHERE order_id=?');$st->execute([(int)$l['order_id']]);$tot=$st->fetch();
        $fs=(int)$tot['r']>0 ? ((int)$tot['r']>=(int)$tot['q']?'returned':'partially_returned') : $l['fulfilment_status'];
        OrderUpdates::record((int)$l['order_id'],'return-decision-'.$returnId,'Return received','We received '.$quantity.' × '.$l['title'].'. Refund updates are sent separately.');
        db()->prepare('UPDATE orders SET fulfilment_status=? WHERE id=?')->execute([$fs,(int)$l['order_id']]);
    }

    public static function voidLine(int $orderLineId,string $sourceKey): void
    {
        $st=db()->prepare('SELECT ol.*,o.creator_id FROM order_lines ol JOIN orders o ON o.id=ol.order_id WHERE ol.id=? FOR UPDATE');
        $st->execute([$orderLineId]);$line=$st->fetch();if(!$line||!$line['creator_id'])return;
        $st=db()->prepare('SELECT status,COALESCE(SUM(amount_paise),0) amount FROM commission_entries WHERE order_line_id=? AND status<>"void" GROUP BY status');
        $st->execute([$orderLineId]);$by=[];foreach($st as $r)$by[$r['status']]=(int)$r['amount'];
        db()->prepare('UPDATE commission_entries SET status="void" WHERE order_line_id=? AND status IN ("pending","payable")')->execute([$orderLineId]);
        $protected=($by['reserved']??0)+($by['paid']??0);
        if($protected!==0){
            db()->prepare('INSERT INTO commission_entries(creator_id,order_line_id,amount_paise,status,event_type,source_key) VALUES(?,?,?,?,?,?)')
              ->execute([(int)$line['creator_id'],$orderLineId,-$protected,'payable','void_adjustment',$sourceKey.'-line-'.$orderLineId]);
        }
    }

    public static function cancelOrder(int $orderId,?int $adminId,string $reason): void
    {
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM orders WHERE id=? FOR UPDATE');$st->execute([$orderId]);$o=$st->fetch();
        if(!$o){db()->rollBack();throw new RuntimeException('Order not found');}
        if(in_array($o['fulfilment_status'],['shipped','delivered','returned','partially_returned'],true)){db()->rollBack();throw new RuntimeException('Shipped or delivered orders require return/RTO processing');}
        if(in_array($o['status'],['cancelled','expired','rto'],true) || in_array($o['fulfilment_status'],['cancelled','rto'],true)){db()->rollBack();throw new RuntimeException('Order is already closed');}
        InventoryService::releaseOrderReservations($orderId);
        foreach(CheckoutService::lines($orderId) as $line){
            $consumeKey='consume-order-'.$orderId.'-line-'.$line['id'];$lateKey='late-capture-order-'.$orderId.'-line-'.$line['id'];
            $mv=db()->prepare('SELECT COALESCE(SUM(quantity_delta),0) FROM stock_movements WHERE source_key IN (?,?)');$mv->execute([$consumeKey,$lateKey]);
            $consumed=max(0,-(int)$mv->fetchColumn());
            if($consumed>0) InventoryService::restockLine((int)$line['id'],min((int)$line['quantity'],$consumed),'Order cancelled before dispatch');
        }
        db()->prepare('UPDATE orders SET status="cancelled",fulfilment_status="cancelled",cancelled_at=UTC_TIMESTAMP(),exception_reason=? WHERE id=?')->execute([$reason,$orderId]);
        $st=db()->prepare('SELECT id FROM order_lines WHERE order_id=?');$st->execute([$orderId]);
        foreach($st->fetchAll(PDO::FETCH_COLUMN) as $lineId) self::voidLine((int)$lineId,'cancel-order-'.$orderId);
        OrderUpdates::record($orderId,'cancelled','Order cancelled','Your order was cancelled. Any applicable refund will be recorded separately.');
        audit($adminId,'order_cancelled','order',(string)$orderId,['reason'=>$reason]);
        db()->commit();
    }
}
