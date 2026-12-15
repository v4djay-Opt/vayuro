<?php
declare(strict_types=1);

require_once __DIR__.'/discovery.php';
require_once __DIR__.'/basket.php';
require_once __DIR__.'/customers.php';
require_once __DIR__.'/support.php';

function icon(string $name): string
{
    $paths = [
        'account'=>'<circle cx="12" cy="7" r="4"/><path d="M4 22v-3a8 7 0 0 1 16 0v3"/>',
        'home'=>'<path d="M3 11 12 3l9 8v10h-6v-7H9v7H3Z"/>',
        'grid'=>'<path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/>',
        'search'=>'<circle cx="10.5" cy="10.5" r="7.5"/><path d="m16 16 5 5"/>',
        'heart'=>'<path d="M12 21 3.6 12.6C-2 6.4 6.7-.7 12 5.9 17.3-.7 26 6.4 20.4 12.6Z"/>',
        'bag'=>'<path d="M4.5 7.5h15l1.3 14H3.2zM8 9V6a4 4 0 0 1 8 0v3"/>',
        'right'=>'<path d="M3 12h18m-7-7 7 7-7 7"/>',
        'menu'=>'<path d="M2 6h20M2 12h20M2 18h14"/>',
        'close'=>'<path d="m5 5 14 14M19 5 5 19"/>',
        'plus'=>'<path d="M5 12h14M12 5v14"/>',
        'truck'=>'<path d="M3 17H1V5h13v12H7m7-9h5l4 5v4h-2m-7 0h3M2 9h5m-6 4h4"/><circle cx="5" cy="17" r="2"/><circle cx="19" cy="17" r="2"/>',
        'box'=>'<path d="m2 7 10-5 10 5v10l-10 5-10-5V7l10 5 10-5M12 12v10M7 4.5l10 5v4"/>',
        'return'=>'<path d="m8 4-5 5 5 5M3 9h13a5 5 0 0 1 0 10H9"/>',
    ];
    return '<svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round">'.$paths[$name].'</svg>';
}

function nav_links(array $links): string
{
    $path=rtrim(parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH),'/') ?: '/';
    $html='';
    foreach($links as $url=>$label){
        $current=$path===$url ? ' aria-current="page"' : '';
        $html.='<a href="'.e($url).'"'.$current.'>'.e($label).'</a>';
    }
    return $html;
}

function page(string $title, string $body, string $area='public', ?array $product=null): void
{
    $user=AuthService::user();
    if($area==='admin'){
        require_once __DIR__.'/shop_admin.php';
        desk_page($title,$body,$user);
        return;
    }
    $logo='<a class="logo" href="/" aria-label="Vayuro home"><img src="/assets/vayuro-burgundy.webp" width="800" height="160" alt="VAYURO"></a>';
    $count=(int)array_sum(CartService::items());
    $shop=shopLinks();
    $links=$shop+['/track'=>'Track Order'];
    $account=['/account'=>'My account','/wishlist'=>'Wishlist','/track'=>'Track order','/login/creator'=>'Creator portal'];
    if($user)$account+=[$user['role']==='admin'?'/admin':'/creator'=>'Dashboard','/logout'=>'Sign out'];
    $portal=match($area){
        'creator'=>['/creator'=>'Overview','/creator/links'=>'Links & code','/creator/orders'=>'Orders & earnings','/creator/payouts'=>'Payouts','/creator/account'=>'Account'],
        default=>[]
    };
    $path=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH);
    $narrow=preg_match('~^/(login/|invite/)~',$path);
    $info=preg_match('~^/(about|contact|track|policies(?:/[a-z]+)?)/?$~',$path);
    $shipping=(int)setting('free_shipping_threshold_paise',env('FREE_SHIPPING_THRESHOLD_PAISE',149900));
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    ?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?=e($title)?> | VAYURO</title>
    <?php if($product): ?>
    <meta name="description" content="<?=e($product['description'])?>">
    <link rel="canonical" href="<?=e(app_url('/p/'.$product['slug']))?>">
    <meta property="og:image" content="<?=e(app_url(product_image($product['cover'])))?>">
    <?php endif ?>
    <link rel="stylesheet" href="/assets/app.css?v=8">
    <script defer src="/assets/app.js?v=8"></script>
    <link rel="stylesheet" href="/assets/shop.css?v=3">
    <?php if($info): ?><link rel="stylesheet" href="/assets/pages.css?v=3"><?php endif ?>
    <script defer src="/assets/shop.js?v=3"></script>
</head>
<body id="top" class="<?=$portal?'portal':'store'?>">
<?php if(!$portal): ?>
<a class="announcement" href="/policies/shipping"><?=icon('truck')?> Free shipping on all orders<?=$shipping>0?' of '.money($shipping).' and above':''?></a>
<?php endif ?>
<header class="top">
    <div class="nav wrap">
        <?php if(!$portal): ?><button class="plain burger" data-dialog="menu" aria-label="Open menu"><?=icon('menu')?></button><?php endif ?>
        <?=$logo?>
        <?php if($portal): ?>
            <div class="tools"><a href="/shop">View shop</a><a href="/logout">Sign out</a></div>
        <?php else: ?>
            <nav class="desktop" aria-label="Main"><?=nav_links($links)?></nav>
            <div class="tools">
                <button class="plain" data-dialog="search" aria-label="Search products"><?=icon('search')?></button>
                <a href="/account" class="account-link" aria-label="My account"><?=icon('account')?></a>
                <a href="/wishlist" aria-label="Wishlist" class="saved-link"><?=icon('heart')?></a>
                <a href="/cart" aria-label="Cart, <?=$count?> items"><?=icon('bag')?><span class="count"><?=$count?></span></a>
            </div>
        <?php endif ?>
    </div>
    <?php if($portal): ?><nav class="wrap portalnav"><?=nav_links($portal)?></nav><?php endif ?>
</header>
<?php if(!$portal): ?>
<dialog id="menu" aria-label="Main menu">
    <div class="heading"><?=$logo?><button class="plain" data-close aria-label="Close menu"><?=icon('close')?></button></div>
    <nav><?=nav_links($links+['/account'=>'My account','/wishlist'=>'Wishlist','/contact'=>'Contact us'])?></nav>
</dialog>
<dialog id="search" aria-labelledby="search-title">
    <div class="heading"><h2 id="search-title">Search Vayuro</h2><button class="plain" data-close aria-label="Close search"><?=icon('close')?></button></div>
    <form class="searchbar" action="/shop" method="get"><input type="search" name="q" aria-label="Search products" placeholder="Try marble tumbler or oil dispenser" autofocus required><button aria-label="Search"><?=icon('search')?></button></form>
    <div class="actions"><?=nav_links($shop)?></div>
</dialog>
<?php endif ?>
<?php if(!$portal): ?>
<dialog id="bag" aria-label="Shopping bag"><div class="heading"><h2>Your bag</h2><button class="plain" data-close aria-label="Close bag"><?=icon('close')?></button></div><div data-drawer></div></dialog>
<dialog id="quick" aria-label="Quick view"><button class="plain" data-close aria-label="Close product"><?=icon('close')?></button><div data-preview></div></dialog>
<div id="feedback" role="status" hidden></div>
<?php if(!preg_match('~^/(p/|checkout|pay/|cart|login/)~',$path)): ?>
<nav class="mobile-tabs" aria-label="Shopping">
<?php foreach(['/' => ['home','Home'],'/shop'=>['grid','Shop'],'/wishlist'=>['heart','Saved'],'/account'=>['account','Account'],'/cart'=>['bag','Bag']] as $href=>[$symbol,$text]): ?>
<a href="<?=$href?>" <?=$path===$href?'aria-current="page"':''?>><?=icon($symbol)?><?=$text?><?php if($href==='/cart'): ?><span class="count"><?=$count?></span><?php endif ?></a>
<?php endforeach ?></nav>
<?php endif; endif ?>
<main class="wrap <?=$narrow?'narrow':($info?'info-wrap':'')?>">
<?php
    foreach(['success','error','warning','notice'] as $k){
        if($message=flash($k)) echo '<div class="'.$k.'" role="status">'.e($message).'</div>';
    }
    echo $body;
?>
</main>
<?php if($portal): ?>
<footer class="portal-end"><div class="wrap legal"><span>© <?=date('Y')?> Vayuro</span><a href="/shop">View storefront ↗</a></div></footer>
<?php else: ?>
<footer class="brand-end">
    <div class="wrap">
        <div class="end-top">
            <div><?=$logo?><p>Drinkware, kitchen tools and little comforts for home.</p></div>
            <div class="end-actions">
                <a href="/track"><?=icon('truck')?> Track order</a>
                <a href="/contact"><?=icon('heart')?> Get help</a>
            </div>
        </div>
        <div class="end-cols">
            <nav aria-label="Shop collections"><b>Shop</b><?=nav_links($shop)?></nav>
            <nav aria-label="Customer care"><b>Customer care</b><?=nav_links(['/policies/shipping'=>'Shipping','/policies/returns'=>'Returns','/policies/refunds'=>'Refunds','/policies/faq'=>'FAQs','/contact'=>'Contact us'])?></nav>
            <nav aria-label="Account shortcuts"><b>My account</b><?=nav_links(['/account#orders'=>'My orders','/account#addresses'=>'Addresses','/wishlist'=>'Wishlist'])?></nav>
            <nav aria-label="About Vayuro"><b>Vayuro</b><?=nav_links(['/about'=>'Our story','/policies/terms'=>'Terms & conditions','/login/creator'=>'Creator portal'])?>
            <?php $ig=setting('store_instagram',''); if(preg_match('~^https://(www\.)?instagram\.com/[a-z0-9_.]+/?$~iD',$ig)): ?><a href="<?=e($ig)?>">Instagram ↗</a><?php endif ?>
            <a class="end-email" href="mailto:<?=e(care_email())?>"><?=e(care_email())?></a></nav>
        </div>
    </div>
    <div class="end-base"><div class="wrap"><span>© <?=date('Y')?> Vayuro</span>
        <a href="/policies/privacy">Privacy</a><a href="/policies">Store policies</a>
        <a href="#top" aria-label="Back to top">↑</a>
    </div></div>
</footer>
<?php endif ?>
</body>
</html>
<?php
}

// Prefer the new catalogue artwork only for the bundled placeholders.
function product_image(array $v): string
{
    $file=$v['image_path'] ?? '';
    if(preg_match('~^assets/products/([a-z0-9-]+)\.svg$~D',$file,$match)){
        $webp='assets/products/'.$match[1].'.webp';
        if(is_file(dirname(__DIR__).'/public/'.$webp)) return '/'.$webp;
    }
    return $file!=='' ? '/'.ltrim($file,'/') : '/assets/placeholder.svg';
}

function save_button(array $p): string
{
    return '<button type="button" class="plain save" data-save="'.e($p['slug']).'" aria-label="Save '.e($p['title']).' to wishlist" aria-pressed="false">'.icon('heart').'</button>';
}

function product_thumb(array $variant): string
{
    $src=product_image($variant);
    return preg_replace('~^(/assets/products/B0[A-Z0-9]{8}-[1-6])\.webp$~D','$1-sm.webp',$src);
}

function price_saving(array $variant): string
{
    $price=(int)$variant['price_paise'];
    $mrp=(int)$variant['mrp_paise'];
    if($mrp<=$price) return '';
    return '<s aria-label="MRP '.money($mrp).'">'.money($mrp).'</s> <span>'.round(100*($mrp-$price)/$mrp).'% off</span>';
}

function product_detail(array $p,array $first): string
{
    $available=(int)$first['available_stock']>0;
    $description=str_replace([
        ' Colour photography shown here is labelled staging artwork until owner photography is supplied.',
        ' Touch control, colour modes, model details and box contents require owner validation before launch.',
        ' Whisk and box contents require owner validation before launch.',
        ' Confirmed finish and lid combinations only.',
        ' Pack quantity is explicit on the product and cart.'
    ],'', $p['description']??'');
    $demo=str_ends_with($first['image_path']??'','.svg');
    $media=CatalogService::media((int)$p['id']);
    $galleries=[];
    foreach($p['variants'] as $variant){
        $cover=product_image($variant);
        $gallery=[$cover=>$p['title'].' – '.$variant['option_value']];
        foreach($media as $item){
            if($item['variant_id']!==null && (int)$item['variant_id']!==(int)$variant['id']) continue;
            $gallery['/'.ltrim($item['path'],'/')]=$item['alt'];
        }
        $galleries[$variant['id']]=$gallery;
    }
    $selected=$galleries[$first['id']];
    ob_start(); ?>
    <nav class="crumbs"><a href="/">Home</a> / <a href="/shop">Shop</a> / <a href="/collection/<?=e($p['family'])?>"><?=e(catalog_categories()[$p['family']]??$p['family'])?></a></nav>
    <section class="producthero" data-product data-viewed="<?=e($p['slug'])?>">
        <div class="gallery" data-galleries="<?=e(json_encode($galleries,JSON_THROW_ON_ERROR))?>">
            <div class="stage">
                <button type="button" class="plain enlarge" aria-label="Enlarge product photo">
                    <img data-main-image src="<?=e(array_key_first($selected))?>" alt="<?=e(reset($selected))?>">
                    <span><?=icon('search')?></span>
                </button>
                <?=save_button($p)?>
            </div>
            <div class="thumbs" role="group" aria-label="Product photos" hidden></div>
            <dialog class="viewer" aria-label="Enlarged product photos">
                <div class="zoom-area"><img alt=""></div>
                <button type="button" class="plain zoom-toggle" aria-pressed="false" aria-label="Double image size">2×</button>
                <button type="button" class="plain" data-close aria-label="Close photo"><?=icon('close')?></button>
                <div class="viewer-controls">
                    <button type="button" class="plain" data-change="-1" aria-label="Previous photo"><?=icon('right')?></button>
                    <span aria-live="polite"></span>
                    <button type="button" class="plain" data-change="1" aria-label="Next photo"><?=icon('right')?></button>
                </div>
            </dialog>
        </div>
        <div class="details">
            <p class="eyebrow"><?=e(str_replace('-',' ',$p['family']))?></p>
            <h1><?=e($p['title'])?></h1>
            <div class="price-row"><strong class="price" data-price><?=money((int)$first['price_paise'])?></strong>
                <div class="saving" data-saving><?=price_saving($first)?></div>
            </div>
            <?=rating_summary((int)$p['id'])?>
            <p class="description"><?=nl2br(e($description))?></p>
            <b><?=e($first['option_name'])?></b> · <span data-option><?=e($first['option_value'])?></span>
            <div class="variants" role="group" aria-label="Choose option">
            <?php foreach($p['variants'] as $v): $sold=$v['available_stock']<1; ?>
                <button type="button" class="variantbtn" aria-pressed="<?=$first['id']===$v['id']?'true':'false'?>"
                    data-id="<?=(int)$v['id']?>" data-price="<?=(int)$v['price_paise']?>" data-mrp="<?=(int)$v['mrp_paise']?>"
                    data-avail="<?=(int)$v['available_stock']?>" data-sku="<?=e($v['sku'])?>" data-option="<?=e($v['option_value'])?>" <?=$sold?'disabled':''?>>
                    <img src="<?=e(product_thumb($v))?>" alt=""><?=e($v['option_value'])?><?=$sold?' · Sold out':''?>
                </button>
            <?php endforeach ?>
            </div>
            <p class="small muted" aria-live="polite"><span data-stock><?=$available?(int)$first['available_stock'].' available':'Unavailable'?></span> · SKU <span data-sku><?=e($first['sku'])?></span></p>
            <form method="post" action="/cart/add" class="stickybuy">
                <?=csrf_field()?><input type="hidden" name="variant_id" value="<?=(int)$first['id']?>">
                <div class="selection"><span><?=e($first['option_value'])?></span><strong><?=money((int)$first['price_paise'])?></strong></div>
                <div class="stepper">
                    <button class="plain" type="button" data-step="-1" aria-label="Decrease quantity">−</button>
                    <input id="qty" aria-label="Quantity" name="quantity" type="number" min="1" max="<?=max(1,min(20,(int)$first['available_stock']))?>" value="1" required>
                    <button class="plain" type="button" data-step="1" aria-label="Increase quantity">+</button>
                </div>
                <button data-add type="submit" <?=$available?'':'disabled'?>>Add to bag</button>
                <button type="submit" name="buy" value="1" class="secondary" <?=$available?'':'disabled'?>>Buy now</button>
            </form>
            <?php if(!$available): ?>
            <form method="post" action="/stock-request" data-restock><?=csrf_field()?><input type="hidden" name="variant_id" value="<?=(int)$first['id']?>"><label>Request a restock update<input type="email" name="email" placeholder="Your email" required></label><button>Notify me</button></form>
            <?php endif ?>
            <?=pin_check()?>
            <?php if(!empty($p['specifications']) || !empty($p['box_contents'])): ?>
            <details open><summary><?=icon('box')?>Product details</summary>
                <dl class="specs">
                    <?php foreach(preg_split('/\R/',trim((string)$p['specifications'])) as $line):
                        if(trim($line)==='')continue;
                        [$key,$value]=array_pad(explode('|',$line,2),2,''); ?>
                        <dt><?=e(trim($key))?></dt><dd><?=e(trim($value))?></dd>
                    <?php endforeach ?>
                    <?php if(!empty($p['box_contents'])): ?><dt>In the box</dt><dd><?=e($p['box_contents'])?></dd><?php endif ?>
                </dl>
            </details>
            <?php endif ?>
            <details><summary><?=icon('truck')?>Shipping & delivery</summary><p><?=shipping_text()?> <a href="/policies/shipping">View shipping policy</a></p></details>
            <details><summary><?=icon('return')?>Returns & refunds</summary><p><?=e(return_text())?> <a href="/policies/returns">Return terms</a> · <a href="/policies/refunds">Refunds</a> · <a href="/policies/warranty">Warranty</a></p></details>
            <?php if($demo): ?><p class="small muted">Preview · Illustrative images, demo pricing and provisional terms.</p><?php endif ?>
        </div>
    </section>
    <?=extras($p,$first)?>
    <?php return ob_get_clean();
}

