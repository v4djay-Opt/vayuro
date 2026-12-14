<?php
declare(strict_types=1);

final class CatalogService
{
    public static function products(?string $family = null): array
    {
        $sql = 'SELECT p.*, MIN(v.price_paise) min_price, MAX(v.price_paise) max_price, COUNT(v.id) variant_count,
                COALESCE(SUM(GREATEST(v.stock_on_hand - COALESCE(r.reserved,0),0)),0) available_stock
                FROM products p JOIN variants v ON v.product_id=p.id AND v.active=1
                LEFT JOIN (SELECT variant_id,SUM(quantity) reserved FROM reservations WHERE state="active" AND expires_at>UTC_TIMESTAMP() GROUP BY variant_id) r ON r.variant_id=v.id
                WHERE p.active=1';
        $args=[];
        if ($family) { $sql.=' AND p.family=?'; $args[]=$family; }
        $sql.=' GROUP BY p.id ORDER BY p.family="tumblers" DESC, p.featured_order, p.id';
        $st=db()->prepare($sql); $st->execute($args); return $st->fetchAll();
    }
    public static function productBySlug(string $slug, bool $includeInactive=false): ?array
    {
        $st=db()->prepare('SELECT * FROM products WHERE slug=?'.($includeInactive?'':' AND active=1')); $st->execute([$slug]);
        $p=$st->fetch(); if(!$p) return null;
        $p['variants']=self::variants((int)$p['id'],$includeInactive); return $p;
    }
    public static function variants(int $productId, bool $includeInactive=false): array
    {
        $st=db()->prepare('SELECT v.*, GREATEST(v.stock_on_hand-COALESCE(r.reserved,0),0) available_stock FROM variants v
            LEFT JOIN (SELECT variant_id,SUM(quantity) reserved FROM reservations WHERE state="active" AND expires_at>UTC_TIMESTAMP() GROUP BY variant_id) r ON r.variant_id=v.id
            WHERE v.product_id=?'.($includeInactive?'':' AND v.active=1').' ORDER BY v.id');
        $st->execute([$productId]); return $st->fetchAll();
    }
    public static function variant(int $id, bool $lock=false): ?array
    {
        $st=db()->prepare('SELECT v.*,p.title product_title,p.slug,p.active product_active,p.id product_id,p.coupon_eligible,p.commission_eligible FROM variants v JOIN products p ON p.id=v.product_id WHERE v.id=?'.($lock?' FOR UPDATE':''));
        $st->execute([$id]); $r=$st->fetch(); return $r?:null;
    }
    public static function adminProducts(): array
    {
        return db()->query('SELECT p.*,COUNT(v.id) variants,COALESCE(SUM(v.stock_on_hand),0) stock FROM products p LEFT JOIN variants v ON v.product_id=p.id AND v.active=1 GROUP BY p.id ORDER BY p.id DESC')->fetchAll();
    }

    public static function media(int $productId): array
    {
        $st=db()->prepare('SELECT variant_id,path,alt FROM media WHERE product_id=? AND is_demo=0 ORDER BY sort_order,id');
        $st->execute([$productId]);
        return $st->fetchAll();
    }
}
