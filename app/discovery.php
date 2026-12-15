<?php
declare(strict_types=1);
const COLLECTIONS=['tumblers'=>'Tumblers','kitchen-essentials'=>'Kitchen Essentials','home-living'=>'Home & Living'];

function catalog_categories(bool $publishedOnly=false):array
{
    $names=COLLECTIONS;
    $sql="SELECT setting_key,setting_value FROM settings WHERE setting_key LIKE 'catalog_category_%'";
    if($publishedOnly)$sql.=" AND SUBSTR(setting_key,18) IN (SELECT DISTINCT family FROM products WHERE active=1)";
    foreach(db()->query($sql) as $row){
        if(str_starts_with($row['setting_key'],'catalog_category_'))$names[substr($row['setting_key'],17)]=$row['setting_value'];
    }
    return $names;
}

function shopLinks(bool $expanded=false): array
{
    $links=['/shop'=>'Shop All'];
    foreach(($expanded?catalog_categories(true):COLLECTIONS) as $slug=>$label)$links['/collection/'.$slug]=$label;
    return $links;
}

function card_image(array $v): string
{
    $url=product_image($v);
    if(preg_match('~^/assets/products/B0[A-Z0-9]{8}-1\.webp$~',$url))return str_replace('-1.webp','-2.webp',$url);
    return $v['sku']==='VY-OIL-500-BLK'?'/assets/products/oil-500-spray-pour.webp':$url;
}

function product_card(array $p,array $variants): string
{
    $v=$variants[0];
    foreach($variants as $opt)if($opt['available_stock']>0){$v=$opt;break;}
    $url='/p/'.e($p['slug']);
    $target=$url.'?variant='.(int)$v['id'];
    $sold=$v['available_stock']<1;
    ob_start(); ?>
    <article class="product" data-slug="<?=e($p['slug'])?>">
      <div class="photo">
        <a href="<?=$target?>"><img loading="lazy" src="<?=e(product_image($v))?>" alt="<?=e($p['title'].' · '.$v['option_value'])?>">
        <img class="alternate" loading="lazy" src="<?=e(card_image($v))?>" alt=""></a>
        <?=save_button($p)?>
        <?php if($sold): ?><span class="sold">Sold out</span><?php endif ?>
        <a class="peek" href="<?=$target?>" data-peek aria-label="Quick view <?=e($p['title'])?>"><?=icon('search')?></a>
      </div>
      <h3><a href="<?=$target?>"><?=e($p['title'])?></a></h3>
      <div class="small muted"><?=e($p['subtitle']??'')?></div>
      <?=rating_summary((int)$p['id'])?>
      <div class="swatches">
        <?php if(count($variants)>1)foreach($variants as $opt): ?>
          <a class="swatch" href="<?=$url?>?variant=<?=(int)$opt['id']?>" title="<?=e($opt['option_value'])?>" aria-pressed="<?=$opt['id']==$v['id']?'true':'false'?>"
             data-choice="<?=e(json_encode(['id'=>$opt['id'],'photo'=>product_image($opt),'alternate'=>card_image($opt),'price'=>money((int)$opt['price_paise']),'saving'=>price_saving($opt),'sold'=>$opt['available_stock']<1]))?>">
             <img loading="lazy" src="<?=e(product_thumb($opt))?>" alt="<?=e($opt['option_value'])?>">
          </a>
        <?php endforeach ?>
      </div>
      <div class="product-meta"><strong><?=money((int)$v['price_paise'])?></strong><div class="saving"><?=price_saving($v)?></div></div>
      <form method="post" action="/cart/add"><?=csrf_field()?><input type="hidden" name="variant_id" value="<?=(int)$v['id']?>">
        <button class="wide" <?=$sold?'disabled':''?>><?=$sold?'Unavailable':'Add to bag'?></button>
      </form>
    </article>
    <?php return ob_get_clean();
}

function get_text(string $name):string
{
    return is_string($_GET[$name]??null)?trim($_GET[$name]):'';
}

function browse(array $products,string $title,bool $home=false,bool $wishlist=false):string
{
    $query=$title==='Shop all'?get_text('q'):'';
    $sort=$home?'':get_text('sort');
    $limit=$home?0:(int)get_text('max');
    $colour=$home?'':get_text('colour');
    $cards=[];$colours=[];$groups=[];$spots=[];$oilLink=null;$marblePhoto=null;$blackOil=false;$hasTumblers=false;
    $terms=preg_split('/[\s×-]+/u',$query,-1,PREG_SPLIT_NO_EMPTY)?:[];
    foreach($products as $p){
        $opts=CatalogService::variants((int)$p['id']);
        if(!$opts)continue;
        $keywords=implode(' ',[$p['title'],$p['subtitle'],$p['family'],$p['specifications']??'']);
        $matched=[];
        foreach($opts as $opt){
            $v=$opt['option_value'];
            if(in_array(strtolower($opt['option_name']),['colour','color','finish']))$colours[$v]=$v;
            if($colour!=='' && $v!==$colour)continue;
            if($limit>0 && $opt['price_paise']>$limit*100)continue;
            if(!$home && get_text('stock') && !$opt['available_stock'])continue;
            foreach($terms as $term)if(stripos($keywords.' '.$v.' '.$opt['sku'],$term)===false)continue 2;
            $matched[]=$opt;
        }
        if(!$matched)continue;
        $cards[]=['price'=>min(array_column($matched,'price_paise')),'html'=>product_card($p,$matched)];
        if(!$home)continue;
        foreach($opts as $opt){
            if(!$opt['available_stock'])continue;
            $groups[$p['family']]=true;
            $link='/p/'.e($p['slug']).'?variant='.(int)$opt['id'];
            if($p['family']==='tumblers')$hasTumblers=true;
            if($opt['sku']==='VY-OIL-500-BLK'){$oilLink=$link;$blackOil=true;}
            if($opt['sku']==='VY-TMB-MRB-PUR' && $opt['image_path']==='assets/products/B0HQ729NH6-1.webp'){
                $marblePhoto=card_image($opt);
                $spots['marble']='<a class="spot marble" href="'.$link.'" aria-label="Shop purple tumbler">'.icon('plus').'<span>Shop purple</span></a>';
            }
        }
    }
    if(in_array($sort,['asc','desc']))usort($cards,fn($a,$b)=>($a['price']<=>$b['price'])*($sort==='asc'?1:-1));
    $count=count($cards);
    $cards=implode('',array_column($cards,'html'));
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
                <div class="actions"><a class="btn" href="/collection/tumblers">Shop Tumblers <?=icon('right')?></a><a class="under" href="/shop">Shop all</a></div>
            </div>
        </div>
    </section>
    <?php endif ?>
    <?php if($home && $groups): ?>
    <section class="collections section-v2">
        <div class="heading"><h2>Shop by category</h2><a class="under" href="/shop?max=499">₹499 &amp; under ↗</a></div>
        <div class="tiles">
        <?php foreach(COLLECTIONS as $key=>$label): if(!isset($groups[$key]))continue; ?>
            <a href="/collection/<?=$key?>">
                <img loading="lazy" decoding="async" alt="" src="/assets/category-<?=$key?>.webp"
                     srcset="/assets/category-<?=$key?>-sm.webp 480w, /assets/category-<?=$key?>.webp 1080w"
                     sizes="(max-width:760px) 31vw, (max-width:1680px) 30vw, 490px">
                <span><?=e($label)?> <?=icon('right')?></span>
            </a>
        <?php endforeach ?>
        </div>
    </section>
    <?php endif ?>
    <section class="catalogue section-v2" <?=$wishlist?'data-wishlist':''?>>
        <?php if($home): ?>
        <div class="heading"><h2>Everyday picks</h2><a class="under" href="/shop">Shop all ↗</a></div>
        <?php else: ?>
        <h1><?=$query!==''?'Results for “'.e($query).'”':e($title)?></h1>
        <?php if(!$wishlist): ?>
        <nav class="filters"><?=nav_links(shopLinks(true))?></nav>
        <div class="heading sortrow"><span><?=$count?> <?=$count===1?'product':'products'?></span>
        <button class="secondary" data-dialog="filter">Filter &amp; sort</button></div>
        <dialog id="filter" aria-label="Filter products"><div class="heading"><h2>Filter &amp; sort</h2><button class="plain" data-close aria-label="Close filters"><?=icon('close')?></button></div>
        <form method="get">
        <?php if($query!==''): ?><input type="hidden" name="q" value="<?=e($query)?>"><?php endif ?>
        <label>Sort<select name="sort"><option value="">Featured</option><option value="asc" <?=selected($sort==='asc')?>>Price · Low to high</option><option value="desc" <?=selected($sort==='desc')?>>Price · High to low</option></select></label>
        <label>Budget<select name="max"><option value="">All prices</option><?php foreach([249,499,999] as $max): ?><option value="<?=$max?>" <?=selected($max===$limit)?>>Up to ₹<?=$max?></option><?php endforeach ?></select></label>
        <label>Colour or finish<select name="colour"><option value="">All finishes</option><?php foreach($colours as $val): ?><option <?=selected($val===$colour)?>><?=e($val)?></option><?php endforeach ?></select></label>
        <label><input type="checkbox" name="stock" value="1" <?=checked(get_text('stock')==='1')?>> In stock only</label>
        <p class="actions"><button>Apply filters</button><a href="?">Clear all</a></p></form></dialog>
        <?php if($limit||$sort||$colour||get_text('stock')): ?><p><a class="under" href="?">Clear filters ×</a></p><?php endif; endif; endif ?>
        <div class="products"><?=$cards?></div>
        <?php if($wishlist || !$cards): ?><div class="empty" <?=$wishlist?'hidden':''?>><p><?=$wishlist?'Save a favourite with the heart on any product.':'No matches. Try a different finish or clear filters.'?></p><a href="/shop" class="btn">Shop all</a></div><?php endif ?>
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
    if($home) echo stories($products).reviews().social_gallery().confidence();
    if(!$wishlist) echo recent();
    return ob_get_clean();
}

function recent():string
{
    $html='';
    foreach(array_slice($_SESSION['recent']??[],0,5) as $slug){
        $p=CatalogService::productBySlug($slug);
        if(!$p || empty($p['variants']))continue;
        $v=$p['variants'][0];
        $html.='<a href="/p/'.e($slug).'"><img loading="lazy" src="'.e(product_thumb($v)).'" alt=""><span>'.e($p['title']).'<br><strong>'.money((int)$v['price_paise']).'</strong></span></a>';
    }
    return $html?'<section class="section-v2"><h2>Recently viewed</h2><div class="history">'.$html.'</div></section>':'';
}

function pairing(array $exclude):string
{
    $products=CatalogService::products();
    $preferred=match($exclude[0]??''){
        'spray-pour-oil-dispenser'=>'mesh-dishwashing-cloth-10',
        'mesh-dishwashing-cloth-10'=>'spray-pour-oil-dispenser',
        'usb-milk-frother','cl-671-lamp-speaker'=>'tumblers-classic',
        default=>'usb-milk-frother'
    };
    usort($products,fn($a,$b)=>($b['slug']===$preferred)<=>($a['slug']===$preferred));
    foreach($products as $p){
        if(in_array($p['slug'],$exclude,true)||$p['available_stock']<1)continue;
        foreach(CatalogService::variants((int)$p['id']) as $v)if($v['available_stock']>0){
            return '<div class="pair"><div class="eyebrow">Pairs well with</div><div class="bag-item">
            <img loading="lazy" src="'.e(product_thumb($v)).'" alt=""><a href="/p/'.e($p['slug']).'?variant='.(int)$v['id'].'">'.e($p['title']).'<br><small>'.e($v['option_value']).' · '.money((int)$v['price_paise']).'</small></a>
            <form action="/cart/add" method="post">'.csrf_field().'<input name="variant_id" type="hidden" value="'.(int)$v['id'].'"><button aria-label="Add '.e($p['title']).'">'.icon('plus').'</button></form></div></div>';
        }
    }
    return '';
}

function stories(array $products):string
{
    $links=[];
    foreach($products as $p){
        $slug=$p['slug'];
        if(!preg_match('/^[a-z0-9-]+$/D',$slug) || !is_file(dirname(__DIR__).'/public/assets/videos/'.$slug.'.mp4'))continue;
        $links[]='<div><video controls muted playsinline preload="metadata" src="/assets/videos/'.$slug.'.mp4"></video><a href="/p/'.$slug.'">'.e($p['title']).' ↗</a></div>';
    }
    return $links?'<section class="section-v2"><h2>In action</h2><div class="tiles">'.implode('',$links).'</div></section>':'';
}

function confidence():string
{
    return '<section class="section-v2"><h2>Shopping with Vayuro</h2><div class="confidence">
    <a href="/policies/shipping">'.icon('truck').'<b>Shipping</b><small>'.shipping_text().'</small></a>
    <a href="/track">'.icon('box').'<b>Track your order</b><small>Check your latest order status</small></a>
    <a href="/policies/returns">'.icon('return').'<b>Returns</b><small>'.e(return_text()).'</small></a>
    <a href="/contact">'.icon('heart').'<b>Need help?</b><small>Contact the Vayuro team</small></a></div></section>';
}

function extras(array $p,array $v):string
{
    $id=(int)$p['id'];
    $html=pairing([$p['slug']]);
    $gallery=array_values(array_filter(CatalogService::media($id),fn($m)=>$m['variant_id']==$v['id'] || $m['variant_id']===null));
    if(count($gallery)>3){
        $html.='<section class="section-v2 detail-photos"><h2>Take a closer look</h2><div class="tiles">';
        foreach(array_slice($gallery,1,3) as $m)$html.='<img loading="lazy" src="/'.e(ltrim($m['path'],'/')).'" alt="'.e($m['alt']).'">';
        $html.='</div></section>';
    }
    $html.=stories([$p]);
    if(!empty($p['box_contents'])){
        $html.='<section class="section-v2"><h2>Good to know</h2><details><summary>What comes in the box?</summary><p>'.e($p['box_contents']).'</p></details>';
        foreach(explode("\n",$p['specifications']??'') as $line){
            [$label,$answer]=array_pad(explode('|',$line,2),2,'');
            $ask=['care'=>'How should I clean it?','charging'=>'How do I charge it?','capacity'=>'How much does it hold?','materials'=>'What is it made of?','size'=>'What are its dimensions?'][strtolower(trim($label))]??null;
            if($ask)$html.='<details><summary>'.$ask.'</summary><p>'.e(trim($answer)).'</p></details>';
        }
        $html.='</section>';
    }
    $html.=reviews($id);
    $more=[];
    foreach(CatalogService::products() as $other){
        if($other['id']==$id)continue;
        $more[]=$other;
    }
    usort($more,fn($a,$b)=>($b['family']===$p['family'])<=>($a['family']===$p['family']));
    if($more){
        $html.='<section class="section-v2"><h2>You may also like</h2><div class="products">';
        foreach(array_slice($more,0,4) as $other)$html.=product_card($other,CatalogService::variants((int)$other['id']));
        $html.='</div></section>';
    }
    return $html.recent();
}

function social_gallery():string
{
    $profile=setting('store_instagram','');
    if(!preg_match('~^https://(www\.)?instagram\.com/[a-z0-9_.]+/?$~iD',$profile))return '';
    $html='';
    foreach(range(1,6) as $i){
        $asset='/assets/social/'.$i.'.webp';
        if(is_file(dirname(__DIR__).'/public'.$asset))$html.='<a href="'.e($profile).'"><img alt="Vayuro on Instagram" src="'.$asset.'" loading="lazy"></a>';
    }
    return '<section class="section-v2"><h2><a href="'.e($profile).'">Vayuro on Instagram ↗</a></h2><div class="tiles">'.$html.'</div></section>';
}
