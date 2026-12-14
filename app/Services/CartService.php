<?php
declare(strict_types=1);

final class CartService
{
    public static function items(): array { return $_SESSION['cart'] ?? []; }
    public static function add(int $variantId,int $qty=1): void
    {
        if($qty<1||$qty>20) throw new InvalidArgumentException('Quantity must be between 1 and 20');
        $v=CatalogService::variant($variantId);
        if(!$v || !(int)$v['active'] || !(int)$v['product_active']) throw new InvalidArgumentException('This product is unavailable');
        $_SESSION['cart'][$variantId]=min(20,($_SESSION['cart'][$variantId]??0)+$qty);
    }
    public static function set(int $variantId,int $qty): void
    {
        if($qty<=0) unset($_SESSION['cart'][$variantId]); else $_SESSION['cart'][$variantId]=min(20,$qty);
    }
    public static function clear(): void { unset($_SESSION['cart']); }
    public static function detailed(): array
    {
        $out=[]; foreach(self::items() as $vid=>$qty){$v=CatalogService::variant((int)$vid); if($v) {$v['quantity']=(int)$qty; $v['line_total']=(int)$v['price_paise']*(int)$qty; $out[]=$v;}}
        return $out;
    }
}
