<?php
declare(strict_types=1);

final class InventoryService
{
    public static function releaseExpiredReservations(): int
    {
        $st=db()->prepare('UPDATE reservations SET state="released", completed_at=UTC_TIMESTAMP() WHERE state="active" AND expires_at<=UTC_TIMESTAMP()');
        $st->execute(); return $st->rowCount();
    }
    public static function activeReserved(int $variantId): int
    {
        $st=db()->prepare('SELECT COALESCE(SUM(quantity),0) FROM reservations WHERE variant_id=? AND state="active" AND expires_at>UTC_TIMESTAMP()');
        $st->execute([$variantId]); return (int)$st->fetchColumn();
    }
    public static function consumeReservationsForOrder(int $orderId): void
    {
        $st=db()->prepare('SELECT ol.id line_id,ol.variant_id,ol.quantity,r.id reservation_id FROM order_lines ol JOIN reservations r ON r.order_line_id=ol.id AND r.state="active" WHERE ol.order_id=? ORDER BY ol.id FOR UPDATE');
        $st->execute([$orderId]); $lines=$st->fetchAll();
        if (!$lines) throw new RuntimeException('No active stock reservations');
        foreach ($lines as $l) {
            $key='consume-order-'.$orderId.'-line-'.$l['line_id'];
            $chk=db()->prepare('SELECT id FROM stock_movements WHERE source_key=?'); $chk->execute([$key]);
            if ($chk->fetch()) continue;
            $upd=db()->prepare('UPDATE variants SET stock_on_hand=stock_on_hand-? WHERE id=? AND stock_on_hand>=?');
            $upd->execute([(int)$l['quantity'],(int)$l['variant_id'],(int)$l['quantity']]);
            if ($upd->rowCount()!==1) throw new RuntimeException('Insufficient stock while consuming reservation');
            db()->prepare('UPDATE reservations SET state="consumed", completed_at=UTC_TIMESTAMP() WHERE id=? AND state="active"')->execute([(int)$l['reservation_id']]);
            db()->prepare('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes) VALUES(?,?,?,?,?)')
              ->execute([(int)$l['variant_id'],-(int)$l['quantity'],'sale_confirm',$key,'Website order confirmed']);
        }
    }
    public static function releaseOrderReservations(int $orderId): void
    {
        db()->prepare('UPDATE reservations r JOIN order_lines ol ON ol.id=r.order_line_id SET r.state="released",r.completed_at=UTC_TIMESTAMP() WHERE ol.order_id=? AND r.state="active"')->execute([$orderId]);
    }
    public static function restockLine(int $orderLineId, int $quantity, string $reason): void
    {
        if ($quantity<=0) return;
        $st=db()->prepare('SELECT variant_id FROM order_lines WHERE id=?'); $st->execute([$orderLineId]); $vid=(int)$st->fetchColumn();
        $key='restock-line-'.$orderLineId.'-'.$quantity.'-'.hash('sha256',$reason.microtime(true));
        db()->prepare('UPDATE variants SET stock_on_hand=stock_on_hand+? WHERE id=?')->execute([$quantity,$vid]);
        db()->prepare('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes) VALUES(?,?,?,?,?)')->execute([$vid,$quantity,'return_restock',$key,$reason]);
    }
    public static function adjust(int $variantId,int $delta,string $reason,int $adminId): void
    {
        if ($delta===0) return;
        db()->beginTransaction();
        $st=db()->prepare('SELECT stock_on_hand FROM variants WHERE id=? FOR UPDATE'); $st->execute([$variantId]); $stock=$st->fetchColumn();
        if($stock===false || (int)$stock+$delta<0){db()->rollBack();throw new RuntimeException('Stock cannot become negative');}
        $key='manual-'.$variantId.'-'.bin2hex(random_bytes(8));
        db()->prepare('UPDATE variants SET stock_on_hand=stock_on_hand+? WHERE id=?')->execute([$delta,$variantId]);
        db()->prepare('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes) VALUES(?,?,?,?,?)')->execute([$variantId,$delta,'manual_adjust',$key,$reason]);
        audit($adminId,'stock_adjusted','variant',(string)$variantId,['delta'=>$delta,'reason'=>$reason]);
        db()->commit();
    }
}
