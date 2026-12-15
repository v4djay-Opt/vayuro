<?php
declare(strict_types=1);
final class CartService
{
    public static function items(): array {return $_SESSION['cart']??[];}
    public static function add(int $id,int $qty=1): void
    {
        if($qty<1) throw new InvalidArgumentException('Choose a positive quantity.');
        self::set($id,(self::items()[$id]??0)+$qty);
    }
    public static function set(int $id,int $qty): void
    {
        if($qty<=0){unset($_SESSION['cart'][$id]);return;}
        $v=CatalogService::variant($id);
        if(!$v || !$v['active'] || !$v['product_active']) throw new InvalidArgumentException('This item is unavailable.');
        foreach(CatalogService::variants((int)$v['product_id']) as $option){
            if($option['id']!=$id)continue;
            $limit=min(20,(int)$option['available_stock']);
            if($qty>$limit) throw new InvalidArgumentException('You can add up to '.$limit.' of this item in total.');
            $_SESSION['cart'][$id]=$qty;
            return;
        }
        throw new InvalidArgumentException('This option is unavailable.');
    }
    public static function clear(): void {unset($_SESSION['cart'],$_SESSION['promo'],$_SESSION['checkout_draft']);}
    public static function detailed(): array
    {
        $out=[];
        foreach(self::items() as $vid=>$qty){
            $v=CatalogService::variant((int)$vid);
            if(!$v || !$v['active'] || !$v['product_active']) {unset($_SESSION['cart'][$vid]);continue;}
            $v['quantity']=(int)$qty;
            $v['line_total']=(int)$v['price_paise']*$qty;
            $out[]=$v;
        }
        return $out;
    }
}
