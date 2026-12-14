<?php
declare(strict_types=1);

final class AffiliateService
{
    public static function createLink(int $creatorId, int $productId, ?int $variantId, string $campaign): array
    {
        $campaign=trim($campaign);
        if ($campaign==='' || strlen($campaign)>120) throw new InvalidArgumentException('Campaign label is required');
        $st=db()->prepare('SELECT * FROM products WHERE id=? AND active=1'); $st->execute([$productId]); if(!$st->fetch()) throw new InvalidArgumentException('Published product required');
        if ($variantId) {
            $st=db()->prepare('SELECT id FROM variants WHERE id=? AND product_id=? AND active=1'); $st->execute([$variantId,$productId]); if(!$st->fetch()) throw new InvalidArgumentException('Variant does not belong to product');
        }
        $token=rtrim(strtr(base64_encode(random_bytes(18)),'+/','-_'),'=');
        db()->prepare('INSERT INTO links(token,creator_id,product_id,variant_id,campaign) VALUES(?,?,?,?,?)')->execute([$token,$creatorId,$productId,$variantId,$campaign]);
        return ['token'=>$token,'url'=>app_url('/r/'.$token)];
    }
    public static function track(string $token): ?array
    {
        $st=db()->prepare('SELECT l.*,p.slug product_slug,p.active product_active,c.active creator_active FROM links l JOIN products p ON p.id=l.product_id JOIN creators c ON c.id=l.creator_id WHERE l.token=? AND l.active=1');
        $st->execute([$token]); $link=$st->fetch();
        if(!$link || !(int)$link['product_active'] || !(int)$link['creator_active']) return null;
        $key=hash('sha256',random_bytes(32));
        db()->prepare('INSERT INTO clicks(click_key,link_id,creator_id) VALUES(?,?,?)')->execute([$key,(int)$link['id'],(int)$link['creator_id']]);
        $days=max(1,(int)setting('attribution_window_days',(int)env('ATTRIBUTION_WINDOW_DAYS',30)));
        if(PHP_SAPI!=='cli') setcookie('vayuro_ref',$key,['expires'=>time()+$days*86400,'path'=>'/','httponly'=>true,'samesite'=>'Lax','secure'=>env('SESSION_SECURE','false')==='true']);
        else $_COOKIE['vayuro_ref']=$key;
        return $link;
    }
    public static function coupon(string $code): ?array
    {
        $code=strtoupper(preg_replace('/[^A-Z0-9_-]/','',trim($code)));
        if($code==='') return null;
        $st=db()->prepare('SELECT * FROM creators WHERE code_norm=? AND active=1'); $st->execute([$code]); $c=$st->fetch();
        return $c?:null;
    }
    public static function resolveAttribution(?string $enteredCode): array
    {
        $direct=['creator'=>null,'type'=>'direct','campaign'=>null,'link_id'=>null,'coupon_code'=>null,'discount_bps'=>0,'error'=>null];
        if ($enteredCode!==null && trim($enteredCode)!=='') {
            $c=self::coupon($enteredCode);
            if(!$c) {$direct['error']='This influencer code is invalid or inactive. Correct it or remove it.'; return $direct;}
            return ['creator'=>$c,'type'=>'coupon','campaign'=>null,'link_id'=>null,'coupon_code'=>$c['code_norm'],'discount_bps'=>(int)$c['discount_bps'],'error'=>null];
        }
        $key=$_COOKIE['vayuro_ref']??'';
        if (!preg_match('/^[a-f0-9]{64}$/',$key)) return $direct;
        $days=max(1,(int)setting('attribution_window_days',(int)env('ATTRIBUTION_WINDOW_DAYS',30)));
        $st=db()->prepare('SELECT c.*,l.id link_id,l.campaign,l.active link_active,p.active product_active,cl.created_at clicked_at FROM clicks cl JOIN links l ON l.id=cl.link_id JOIN creators c ON c.id=cl.creator_id JOIN products p ON p.id=l.product_id WHERE cl.click_key=? AND cl.created_at>=DATE_SUB(UTC_TIMESTAMP(), INTERVAL ? DAY) ORDER BY cl.id DESC LIMIT 1');
        $st->bindValue(1,$key); $st->bindValue(2,$days,PDO::PARAM_INT); $st->execute(); $row=$st->fetch();
        if(!$row || !(int)$row['active'] || !(int)$row['link_active'] || !(int)$row['product_active']) return $direct;
        return ['creator'=>$row,'type'=>'link','campaign'=>$row['campaign'],'link_id'=>(int)$row['link_id'],'coupon_code'=>null,'discount_bps'=>0,'error'=>null];
    }
    public static function rateFor(int $creatorId,int $productId,int $default): int
    {
        $st=db()->prepare('SELECT rate_bps FROM creator_product_rates WHERE creator_id=? AND product_id=?'); $st->execute([$creatorId,$productId]);
        $r=$st->fetchColumn(); return $r===false?$default:(int)$r;
    }
    public static function creatorOverview(int $creatorId): array
    {
        $one=function(string $sql) use ($creatorId): int { $st=db()->prepare($sql);$st->execute([$creatorId]);return (int)$st->fetchColumn(); };
        return [
          'clicks'=>$one('SELECT COUNT(*) FROM clicks WHERE creator_id=?'),
          'orders'=>$one('SELECT COUNT(*) FROM orders WHERE creator_id=?'),
          'delivered_value'=>$one('SELECT COALESCE(SUM(FLOOR(ol.commission_base_paise*(ol.quantity-ol.quantity_returned)/ol.quantity)),0) FROM order_lines ol JOIN orders o ON o.id=ol.order_id WHERE o.creator_id=? AND o.fulfilment_status IN ("delivered","partially_returned")'),
          'pending'=>$one('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries WHERE creator_id=? AND status="pending"'),
          'payable'=>$one('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries WHERE creator_id=? AND status="payable"'),
          'paid'=>$one('SELECT COALESCE(SUM(amount_paise),0) FROM commission_entries WHERE creator_id=? AND status="paid"'),
        ];
    }
}
