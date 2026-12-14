<?php
declare(strict_types=1);

function icon(string $name): string
{
    $paths = [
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
    $logo='<a class="logo" href="/" aria-label="Vayuro home"><img src="/assets/vayuro-burgundy.webp" width="800" height="160" alt="VAYURO"></a>';
    $count=(int)array_sum(CartService::items());
    $shop=['/shop'=>'Shop All','/collection/tumblers'=>'Tumblers','/collection/kitchen-essentials'=>'Kitchen Essentials'];
    $links=['/'=>'Home']+$shop+['/track'=>'Track Order'];
    $account=$user ? ($user['role']==='admin'?['/admin'=>'Owner dashboard']:['/creator'=>'Creator dashboard'])+['/logout'=>'Sign out']
                   : ['/login/admin'=>'Owner sign in','/login/creator'=>'Creator sign in'];
    $portal=match($area){
        'admin'=>['/admin'=>'Dashboard','/admin/products'=>'Catalogue','/admin/orders'=>'Orders','/admin/creators'=>'Influencers','/admin/payouts'=>'Payouts','/admin/reports'=>'Reports','/admin/reconciliation'=>'Reconciliation','/admin/settings'=>'Settings'],
        'creator'=>['/creator'=>'Overview','/creator/links'=>'Links & code','/creator/orders'=>'Orders & earnings','/creator/payouts'=>'Payouts','/creator/account'=>'Account'],
        default=>[]
    };
    $path=parse_url($_SERVER['REQUEST_URI'] ?? '/',PHP_URL_PATH);
    $narrow=preg_match('~^/(login/|invite/|contact/?$|track/?$|policies)~',$path);
    $demo=env('APP_ENV')==='local' || setting('demo_prices','false')==='true';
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
    <link rel="stylesheet" href="/assets/app.css?v=7">
    <script defer src="/assets/app.js?v=7"></script>
</head>
<body class="<?=$portal?'portal':'store'?>">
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
    <nav><?=nav_links($links+['/wishlist'=>'Wishlist','/contact'=>'Contact us'])?></nav>
</dialog>
<dialog id="search" aria-labelledby="search-title">
    <div class="heading"><h2 id="search-title">Search Vayuro</h2><button class="plain" data-close aria-label="Close search"><?=icon('close')?></button></div>
    <form class="searchbar" action="/shop" method="get"><input type="search" name="q" aria-label="Search products" placeholder="Try pink tumbler or oil dispenser" autofocus required><button aria-label="Search"><?=icon('search')?></button></form>
    <div class="actions"><?=nav_links($shop)?></div>
</dialog>
<?php endif ?>
<main class="wrap <?=$narrow?'narrow':''?>">
<?php
    foreach(['success','error','warning','notice'] as $k){
        if($message=flash($k)) echo '<div class="'.$k.'" role="status">'.e($message).'</div>';
    }
    echo $body;
?>
</main>
<footer>
    <div class="wrap">
        <div class="footlinks">
            <div><?=$logo?><p>Drinkware & home essentials</p></div>
            <div><b>Shop</b><?=nav_links($shop)?></div>
            <div><b>Help</b><?=nav_links(['/track'=>'Track order','/contact'=>'Contact us','/policies'=>'Store policies'])?></div>
            <div><b>Account</b><?=nav_links($account)?></div>
        </div>
        <div class="legal"><span>© <?=date('Y')?> Vayuro</span><?php if($demo): ?><span>Store preview · Delivery terms are provisional</span><?php endif ?></div>
    </div>
</footer>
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

function product_card(array $p, array $variants): string
{
    $first=$variants[0];
    foreach($variants as $v){
        if((int)$v['available_stock']>0){
            $first=$v;
            break;
        }
    }
    $url='/p/'.e($p['slug']);
    $target=$url.(count($variants)>1?'?variant='.(int)$first['id']:'');
    $price=money((int)$p['min_price']);
    if($p['min_price']!=$p['max_price'])$price.=' – '.money((int)$p['max_price']);
    $stock=(int)$p['available_stock']>0?'':'<span class="sold">Sold out</span>';
    $swatches='';
    if(count($variants)>1){
        foreach($variants as $v){
            $img=e(product_thumb($v));
            $swatches.='<a class="swatch" href="'.$url.'?variant='.(int)$v['id'].'" title="'.e($v['option_value']).'"><img loading="lazy" src="'.$img.'" alt="'.e($v['option_value']).'"></a>';
        }
    }
    $samePrice=$p['min_price']===$p['max_price'] && count(array_unique(array_column($variants,'mrp_paise')))===1;
    return '<article class="product" data-slug="'.e($p['slug']).'">
        <div class="photo"><a href="'.$target.'"><img loading="lazy" src="'.e(product_image($first)).'" alt="'.e($p['title'].' – '.$first['option_value']).'"></a>'.$stock.save_button($p).'</div>
        <h3><a href="'.$target.'">'.e($p['title']).'</a></h3>
        <div class="muted small">'.e($p['subtitle']??'').'</div>
        <div class="product-meta"><strong>'.$price.'</strong>'.($samePrice?'<div class="saving">'.price_saving($first).'</div>':'').'<div class="swatches">'.$swatches.'</div></div>
    </article>';
}

function browse(array $products, string $title, bool $home=false, bool $wishlist=false): string
{
    $query=!$home && is_string($_GET['q']??null) && $title==='Shop all' ? trim($_GET['q']) : '';
    $cards='';
    $spots=[];
    $marblePhoto=null;
    $hasTumblers=false;
    $oilLink=null;
    foreach($products as $p){
        $variants=CatalogService::variants((int)$p['id']);
        if(!$variants) continue;
        if($query!==''){
            $terms=preg_split('/\s+/',str_replace(['-','×'],' ',$query),-1,PREG_SPLIT_NO_EMPTY);
            $keywords=implode(' ',[$p['title'],$p['subtitle'],$p['family'],$p['specifications']??'']);
            $matches=array_filter($variants,static function($v) use ($terms,$keywords){
                $text=$keywords.' '.$v['option_value'].' '.$v['sku'];
                foreach($terms as $word)if(stripos($text,$word)===false)return false;
                return true;
            });
            if(!$matches)continue;
            $variants=$matches+$variants;
        }
        if($p['family']==='tumblers')$hasTumblers=true;
        foreach($variants as $v){
            if($v['sku']==='VY-OIL-500-BLK' || ($v['sku']==='VY-OIL-GRN-RIB' && !$oilLink && $v['available_stock']>0)){
                $oilLink='/p/'.$p['slug'].'?variant='.(int)$v['id'];
                $blackOil=$v['sku']==='VY-OIL-500-BLK';
            }
            $key=match($v['sku']){'VY-TMB-CLS-PNK'=>'classic','VY-TMB-MRB-PUR'=>'marble',default=>null};
            if($home && $v['image_path']==='assets/products/B0HQ729NH6-1.webp'){
                $marblePhoto='/assets/products/B0HQ729NH6-2.webp';
            }
            if($key)$spots[$key]='<a class="spot '.$key.'" href="/p/'.e($p['slug']).'?variant='.(int)$v['id'].'" aria-label="View '.e($v['option_value']).' tumbler">'.icon('plus').'<span>'.e($v['option_value']).'</span></a>';
        }
        $cards.=product_card($p,$variants);
    }
    ob_start();
    if($home && $hasTumblers): ?>
    <section class="hero">
        <?php if($marblePhoto): ?>
        <div class="scene lifestyle">
            <img src="<?=e($marblePhoto)?>" alt="Royal Purple Gold Marble tumbler with a reusable straw at a desk" fetchpriority="high">
            <?=$spots['marble']?>
        </div>
        <?php else: ?>
        <div class="scene">
            <img src="/assets/tumbler-edit.webp" alt="Pink Classic and purple Marble insulated tumblers" fetchpriority="high">
            <?=implode('',$spots)?>
        </div>
        <?php endif ?>
        <div class="wrap">
            <div class="hero-copy">
                <div class="eyebrow">The tumbler collection</div>
                <h1>Everyday sips,<br><em>elevated.</em></h1>
                <p>Meet our 1.2 L insulated tumblers with a handle and straw, in Classic and Marble finishes.</p>
                <a class="btn" href="/collection/tumblers">Shop Tumblers <?=icon('right')?></a>
            </div>
        </div>
    </section>
    <?php endif ?>
    <section class="catalogue" <?=$wishlist?'data-wishlist':''?>>
        <div class="heading">
            <?php if($home && $hasTumblers): ?>
            <h2>The Everyday Edit</h2>
            <div class="rail-tools">
                <a class="text-link" href="/shop">View all <?=icon('right')?></a>
                <button type="button" class="plain prev" aria-label="Previous products"><?=icon('right')?></button>
                <button type="button" class="plain next" aria-label="Next products"><?=icon('right')?></button>
            </div>
            <?php else: ?>
            <h1><?=$query!==''?'Results for “'.e($query).'”':e($title)?></h1>
            <?php endif ?>
        </div>
        <?php if(!$home && !$wishlist): ?>
        <nav class="filters"><?=nav_links(['/shop'=>'All products','/collection/tumblers'=>'Tumblers','/collection/kitchen-essentials'=>'Kitchen essentials'])?></nav>
        <?php endif ?>
        <div class="products <?=$home && $hasTumblers?'rail':''?>"><?=$cards?></div>
        <?php if($wishlist || !$cards): ?>
        <div class="empty" <?=$wishlist?'hidden':''?>>
            <p><?=$wishlist?'Your wishlist is empty. Tap the heart on any product to save it here.':($query!==''?'No matches found. Try a different product or colour.':'No products available right now.')?></p>
            <a href="/shop" class="btn">Browse shop <?=icon('right')?></a>
        </div>
        <?php endif ?>
    </section>
    <?php if($home && $oilLink): ?>
    <section class="kitchen">
        <div>
            <?php if($blackOil): ?>
            <img loading="lazy" width="1254" height="1254" src="/assets/products/oil-500-spray-pour.webp" alt="Black Vayuro dispenser pouring over salad and misting a grill">
            <?php else: ?>
            <img loading="lazy" width="1216" height="810" src="/assets/oil-edit.webp" alt="Ribbed green oil dispenser on a kitchen counter">
            <?php endif ?>
            <div>
                <p class="eyebrow">Kitchen essentials</p>
                <h2>Spray or <em>pour.</em></h2>
                <p>Mist a hot pan or drizzle oil over a salad. Our 500 ml glass dispenser does both with one lid.</p>
                <a class="btn" href="<?=e($oilLink)?>">Shop Oil Dispenser <?=icon('right')?></a>
            </div>
        </div>
    </section>
    <?php endif;
    return ob_get_clean();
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
    <nav class="crumbs"><a href="/">Home</a> / <a href="/shop">Shop</a> / <?=e(ucfirst(str_replace('-',' ',$p['family'])))?></nav>
    <section class="producthero" data-product>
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
            <p class="description"><?=e($description)?></p>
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
                <button data-add type="submit" <?=$available?'':'disabled'?>><?=icon('bag')?>Add to cart</button>
            </form>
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
            <details><summary><?=icon('truck')?>Shipping & delivery</summary><p>Shipping is calculated at checkout. <a href="/policies/shipping">View shipping policy</a></p></details>
            <details><summary><?=icon('return')?>Returns & refunds</summary><p>Current return window — <?=e((string)setting('return_window_days','7'))?> days. <a href="/policies/returns">See return terms</a></p></details>
            <?php if($demo): ?><p class="small muted">Preview · Illustrative images, demo pricing and provisional terms.</p><?php endif ?>
        </div>
    </section>
    <?php return ob_get_clean();
}

function cart_view(array $items): string
{
    ob_start(); ?>
    <h1>Your cart</h1>
    <?php if(!$items): ?>
        <div class="empty"><?=icon('bag')?><p>Your cart is empty.</p><a class="btn" href="/shop">Start shopping <?=icon('right')?></a></div>
    <?php else: ?>
    <div class="split cart">
        <section>
        <?php foreach($items as $v): ?>
            <article class="cartline">
                <a href="/p/<?=e($v['slug'])?>?variant=<?=(int)$v['id']?>">
                    <picture>
                        <?php if(str_ends_with(product_image($v),'.webp')): ?><source type="image/webp" srcset="<?=e(product_image($v))?>"><?php endif ?>
                        <img src="/<?=e($v['image_path']?:'assets/placeholder.svg')?>" alt="<?=e($v['option_value'])?>">
                    </picture>
                </a>
                <div>
                    <h3><?=e($v['product_title'])?></h3>
                    <span class="small muted"><?=e($v['option_value'])?> · <?=e($v['sku'])?></span>
                    <form method="post" action="/cart/update" class="actions">
                        <?=csrf_field()?><input type="hidden" name="variant_id" value="<?=(int)$v['id']?>">
                        <input class="qty" aria-label="Quantity" type="number" min="0" max="20" name="quantity" value="<?=(int)$v['quantity']?>" required>
                        <button class="secondary">Update</button>
                        <button class="plain remove" name="quantity" value="0" formnovalidate>Remove</button>
                    </form>
                </div>
                <strong><?=money((int)$v['line_total'])?></strong>
            </article>
        <?php endforeach ?>
        </section>
        <aside class="card">
            <h2>Order summary</h2>
            <div class="heading">Subtotal <strong><?=money(array_sum(array_column($items,'line_total')))?></strong></div>
            <p class="muted">Shipping and discounts are calculated at checkout.</p>
            <a class="btn" href="/checkout">Guest checkout <?=icon('right')?></a>
            <a class="text-link" href="/shop">Continue shopping</a>
        </aside>
    </div>
    <?php endif;
    return ob_get_clean();
}
