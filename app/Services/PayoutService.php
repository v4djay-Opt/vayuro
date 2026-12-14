<?php
declare(strict_types=1);

final class PayoutService
{
    public static function payableEntries(int $creatorId): array
    {
        $st=db()->prepare('SELECT ce.*,ol.sku,ol.title,o.public_ref FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id JOIN orders o ON o.id=ol.order_id WHERE ce.creator_id=? AND ce.status="payable" ORDER BY ce.id');
        $st->execute([$creatorId]);return $st->fetchAll();
    }
    public static function reserve(int $creatorId,array $entryIds,int $adminId): int
    {
        $entryIds=array_values(array_unique(array_map('intval',$entryIds)));
        if(!$entryIds) throw new InvalidArgumentException('Select at least one payable entry');
        db()->beginTransaction();
        $in=implode(',',array_fill(0,count($entryIds),'?'));
        $st=db()->prepare('SELECT * FROM commission_entries WHERE creator_id=? AND status="payable" AND id IN ('.$in.') FOR UPDATE');
        $st->execute(array_merge([$creatorId],$entryIds));$rows=$st->fetchAll();
        if(count($rows)!==count($entryIds)){db()->rollBack();throw new RuntimeException('One or more entries are no longer payable');}
        $amount=array_sum(array_map(fn($r)=>(int)$r['amount_paise'],$rows));
        if($amount<=0){db()->rollBack();throw new RuntimeException('Selected entries do not produce a positive payable amount; carry negative adjustments forward');}
        db()->prepare('INSERT INTO payouts(creator_id,state,amount_paise,created_by) VALUES(?,"reserved",?,?)')->execute([$creatorId,$amount,$adminId]);
        $pid=(int)db()->lastInsertId();
        foreach($rows as $r){
            db()->prepare('INSERT INTO payout_entries(payout_id,commission_entry_id,amount_paise) VALUES(?,?,?)')->execute([$pid,(int)$r['id'],(int)$r['amount_paise']]);
            db()->prepare('UPDATE commission_entries SET status="reserved" WHERE id=? AND status="payable"')->execute([(int)$r['id']]);
        }
        audit($adminId,'payout_reserved','payout',(string)$pid,['creator'=>$creatorId,'amount'=>$amount]);
        db()->commit();return $pid;
    }
    public static function recordPaid(int $payoutId,string $reference,string $date,int $adminId): void
    {
        if(strlen(trim($reference))<4) throw new InvalidArgumentException('Transfer reference is required');
        if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/',$date,$dm) || !checkdate((int)$dm[2],(int)$dm[3],(int)$dm[1])) throw new InvalidArgumentException('Transfer date must be a valid YYYY-MM-DD date');
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM payouts WHERE id=? FOR UPDATE');$st->execute([$payoutId]);$p=$st->fetch();
        if(!$p) {db()->rollBack();throw new RuntimeException('Payout not found');}
        if($p['state']==='paid'){db()->commit();return;}
        if($p['state']!=='reserved'){db()->rollBack();throw new RuntimeException('Only a reserved payout can be recorded');}
        $dup=db()->prepare('SELECT id FROM payouts WHERE paid_reference=? AND id<>?');$dup->execute([trim($reference),$payoutId]);if($dup->fetch()){db()->rollBack();throw new InvalidArgumentException('Transfer reference has already been recorded');}
        db()->prepare('UPDATE payouts SET state="paid",paid_reference=?,transfer_date=?,paid_at=UTC_TIMESTAMP() WHERE id=?')->execute([trim($reference),$date,$payoutId]);
        db()->prepare('UPDATE commission_entries ce JOIN payout_entries pe ON pe.commission_entry_id=ce.id SET ce.status="paid" WHERE pe.payout_id=?')->execute([$payoutId]);
        audit($adminId,'payout_recorded_manual','payout',(string)$payoutId,['reference'=>$reference]);
        db()->commit();
    }

    public static function markFailed(int $payoutId,string $reason,int $adminId): void
    {
        if(trim($reason)==='') throw new InvalidArgumentException('A confirmed failed-transfer reason is required');
        db()->beginTransaction();
        $st=db()->prepare('SELECT * FROM payouts WHERE id=? FOR UPDATE');$st->execute([$payoutId]);$p=$st->fetch();
        if(!$p||$p['state']!=='reserved'){db()->rollBack();throw new RuntimeException('Only a reserved payout can be marked failed');}
        $entries=db()->prepare('SELECT commission_entry_id FROM payout_entries WHERE payout_id=?');$entries->execute([$payoutId]);$entryIds=array_map('intval',$entries->fetchAll(PDO::FETCH_COLUMN));
        db()->prepare('UPDATE payouts SET state="failed",paid_reference=? WHERE id=?')->execute(['FAILED: '.$reason,$payoutId]);
        db()->prepare('UPDATE commission_entries ce JOIN payout_entries pe ON pe.commission_entry_id=ce.id SET ce.status="payable" WHERE pe.payout_id=?')->execute([$payoutId]);
        db()->prepare('DELETE FROM payout_entries WHERE payout_id=?')->execute([$payoutId]);
        audit($adminId,'payout_failed_released','payout',(string)$payoutId,['reason'=>$reason,'released_entries'=>$entryIds]);
        db()->commit();
    }
}
