<?php
declare(strict_types=1);

function desk_icon(string $name):string
{
    $d=[
        'dashboard'=>'M3 3h7v8H3zM14 3h7v5h-7zM3 15h7v6H3zM14 12h7v9h-7z',
        'list'=>'M8 5h13M8 12h13M8 19h13M3 5h.1M3 12h.1M3 19h.1',
        'chart'=>'M3 3v18h18M8 16V9m5 7V4m5 12v-5',
        'users'=>'M14 21v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M8 3a4 4 0 1 0 .01 0M16 4a4 4 0 0 1 0 7M17 14q5 0 5 7',
        'wallet'=>'M20 8V4H6a3 3 0 1 0 0 6h15v11H6a3 3 0 0 1-3-3V7M21 14h-5v3h5',
        'mail'=>'M3 5h18v14H3zM3 6l9 7 9-7',
        'controls'=>'M3 7h5m4 0h9M3 17h9m4 0h5M8 4h4v6H8zM12 14h4v6h-4z',
        'external'=>'M13 4h7v7M20 4 9 15M9 5H4v15h15v-5',
        'exit'=>'M9 4H4v16h5m-1-8h13m-5-5 5 5-5 5',
        'upload'=>'M12 16V3m-5 5 5-5 5 5M3 15v6h18v-6',
        'check'=>'m4 12 5 5 11-11','fold'=>'M3 4h18v16H3zM9 4v16',
    ];
    if(!isset($d[$name]))return icon($name);
    return '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="'.$d[$name].'"/></svg>';
}

function desk_page(string $title,string $body,?array $user):void
{
    $path=rtrim(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH),'/');
    $nav=[
        'Store'=>['/admin'=>['dashboard','Dashboard'],'/admin/orders'=>['bag','Orders'],'/admin/products'=>['box','Products'],'/admin/customers'=>['users','Customers']],
        'Business'=>['/admin/creators'=>['account','Influencers'],'/admin/payouts'=>['wallet','Payouts'],'/admin/reports'=>['chart','Reports'],'/admin/reconciliation'=>['list','Reconciliation']],
        'Manage'=>['/admin/store'=>['mail','Store & support'],'/admin/settings'=>['controls','Settings']]
    ];
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title><?=e($title)?> · Vayuro Admin</title>
    <link rel="stylesheet" href="/assets/app.css?v=8"><link rel="stylesheet" href="/assets/shop.css?v=3"><link rel="stylesheet" href="/assets/desk.css?v=1">
    <?php if($path==='/admin/settings/payments'): ?><link rel="stylesheet" href="/assets/payments.css?v=1"><script defer src="/assets/payments.js?v=2"></script><?php endif ?>
    <script defer src="/assets/app.js?v=8"></script><script defer src="/assets/desk.js?v=1"></script></head>
    <body class="portal desk"><a class="skip" href="#workspace">Skip navigation</a>
    <button class="shade" aria-label="Close navigation" type="button" data-menu></button>
    <aside id="side">
        <div class="identity"><a href="/admin"><img src="/assets/vayuro-burgundy.webp" alt="Vayuro" width="800" height="160"></a><button aria-label="Close sidebar" type="button" data-menu><?=icon('close')?></button></div>
        <nav aria-label="Store management"><?php foreach($nav as $group=>$links): ?><small><?=e($group)?></small>
        <?php foreach($links as $href=>[$ico,$label]): $on=$href===$path||($href!=='/admin' && str_starts_with($path,$href.'/')); ?>
            <a href="<?=$href?>" title="<?=e($label)?>" class="<?=$on?'is-current':''?>" <?=$href===$path?'aria-current="page"':''?>><?=desk_icon($ico)?><span><?=e($label)?></span></a>
            <?php if($href==='/admin/settings' && $on): ?><div class="subnav"><?=nav_links(['/admin/settings'=>'General','/admin/settings/payments'=>'Payments'])?></div><?php endif ?>
            <?php if($href==='/admin/products' && $on): ?><div class="subnav"><?=nav_links(['/admin/products'=>'All products','/admin/products/new'=>'Add product','/admin/products/categories'=>'Categories'])?></div><?php endif ?>
        <?php endforeach;endforeach ?></nav>
        <div class="side-user"><i>V</i><span><b>Store owner</b><small><?=e($user['email_norm']??'')?></small></span><a href="/logout" title="Sign out" aria-label="Sign out"><?=desk_icon('exit')?></a></div>
    </aside>
    <div id="desk-body">
        <header class="desk-top"><button type="button" class="plain" aria-controls="side" aria-expanded="true" aria-label="Toggle navigation" data-menu><?=desk_icon('fold')?></button>
        <div class="location"><a href="/admin">Vayuro</a><span> / </span><?=e($title)?></div>
        <a class="viewshop" href="/" target="_blank" rel="noopener">View store <?=desk_icon('external')?></a>
        <a class="btn" href="/admin/products/new"><?=icon('plus')?> Add product</a></header>
        <main id="workspace">
        <?php foreach(['success','error','warning','notice'] as $key)if($msg=flash($key))echo '<div role="status" class="'.$key.'">'.e($msg).'</div>'; ?>
        <?=$body?>
        </main>
    </div></body></html><?php
}

function desk_home():string
{
    $metrics=[
        ['bag','Awaiting dispatch',"SELECT COUNT(*) FROM orders WHERE fulfilment_status='confirmed'",'/admin/orders'],
        ['box','Published products','SELECT COUNT(*) FROM products WHERE active=1','/admin/products?status=published'],
        ['chart','Low stock',"SELECT COUNT(DISTINCT p.id) FROM variants v JOIN products p ON p.id=v.product_id WHERE p.active=1 AND v.active=1 AND v.stock_on_hand-COALESCE((SELECT SUM(r.quantity) FROM reservations r WHERE r.variant_id=v.id AND r.state='active' AND r.expires_at>UTC_TIMESTAMP()),0)<=3",'/admin/products?stock=low'],
        ['mail','Open enquiries',"SELECT COUNT(*) FROM store_inbox WHERE status='open'",'/admin/store']
    ];
    $orders=db()->query('SELECT * FROM orders ORDER BY id DESC LIMIT 8')->fetchAll();
    $exception=(int)db()->query("SELECT COUNT(*) FROM orders WHERE payment_status='exception' OR status LIKE '%exception%' OR fulfilment_status='awaiting_resolution'")->fetchColumn();
    $due=(int)db()->query("SELECT COUNT(*) FROM commission_entries WHERE status='payable'")->fetchColumn();
    ob_start(); ?>
    <div class="desk-title"><h1>Dashboard</h1><span class="muted"><?=e(date('D, j M Y'))?></span></div>
    <?php if(!PaymentSettings::online() || PaymentSettings::mode()!=='live' || OrderUpdates::mode()!=='smtp'): ?><p class="mode"><?=!PaymentSettings::online()?'Online payments are off. ':(PaymentSettings::mode()!=='live'?'Test checkout is active. ':'')?><?=OrderUpdates::mode()!=='smtp'?'Outgoing order email is paused.':''?></p><?php endif ?>
    <div class="metrics"><?php foreach($metrics as [$ico,$name,$sql,$href]): ?>
    <a href="<?=$href?>"><i><?=desk_icon($ico)?></i><span><?=e($name)?></span><b><?=(int)db()->query($sql)->fetchColumn()?></b></a><?php endforeach ?></div>
    <div class="dash-grid"><section class="sheet"><div class="sheet-head"><h2>Recent orders</h2><a href="/admin/orders">All orders →</a></div>
    <?php if($orders): ?><div class="tablewrap"><table><thead><tr><th>Order</th><th>Customer</th><th>Status</th><th>Total</th></tr></thead><tbody>
    <?php foreach($orders as $o): ?><tr><td><a href="/admin/orders/<?=(int)$o['id']?>"><?=e($o['public_ref'])?></a></td><td><?=e($o['customer_name'])?></td><td><?=badge($o['fulfilment_status'])?></td><td><?=money((int)$o['total_paise'])?></td></tr><?php endforeach ?></tbody></table></div>
    <?php else: ?><div class="desk-empty"><?=icon('bag')?><h3>No orders yet</h3><p>Your latest orders will appear here.</p><a href="/admin/products">Review products →</a></div><?php endif ?></section>
    <aside class="sheet tasks"><div class="sheet-head"><h2>Store activity</h2></div>
    <?php foreach([['/admin/reconciliation','Payment exceptions',$exception],['/admin/payouts','Payable commissions',$due],['/admin/products?status=draft','Draft products',db()->query('SELECT COUNT(*) FROM products WHERE active=0')->fetchColumn()],['/admin/store','Pending reviews',db()->query("SELECT COUNT(*) FROM shop_reviews WHERE status='pending'")->fetchColumn()]] as [$u,$t,$n]): ?><a href="<?=$u?>"><?=$t?><b><?=(int)$n?></b><?=icon('right')?></a><?php endforeach ?></aside></div>
    <section class="sheet"><div class="sheet-head"><h2>Recently added products</h2><a href="/admin/products">All products →</a></div>
    <div class="desk-recent"><?php foreach(db()->query('SELECT id,title,active FROM products ORDER BY id DESC LIMIT 4') as $row):
        $variants=CatalogService::variants((int)$row['id'],true);
        $img=$variants[0]??[];foreach($variants as $v)if($v['active']){$img=$v;break;} ?>
        <a href="/admin/products/<?=(int)$row['id']?>"><img src="<?=e(product_thumb($img))?>" alt=""><span><?=e($row['title'])?><small><?=$row['active']?'Published':'Draft'?></small></span></a>
    <?php endforeach ?></div></section>
    <?php return ob_get_clean();
}

function desk_customers():string
{
    $q=get_text('q');$like='%'.$q.'%';
    $rows=store_query("SELECT email,MAX(customer_name) customer_name,COUNT(*) n,MAX(created_at) recent FROM orders WHERE email LIKE ? OR customer_name LIKE ? GROUP BY email ORDER BY recent DESC LIMIT 100",[$like,$like])->fetchAll();
    ob_start(); ?><h1>Customers</h1><p>Customers from guest and account orders, grouped by checkout email.</p>
    <form class="desk-bar"><input name="q" aria-label="Find customer" placeholder="Name or email" value="<?=e($q)?>"><button>Search</button></form>
    <div class="tablewrap"><table><tr><th>Customer</th><th>Email</th><th>Orders</th><th>Latest order</th></tr>
    <?php foreach($rows as $r): ?><tr><td><a href="/admin/orders?q=<?=urlencode($r['email'])?>"><?=e($r['customer_name'])?></a></td><td><?=e($r['email'])?></td><td><?=(int)$r['n']?></td><td><?=e(display_datetime($r['recent']))?></td></tr><?php endforeach ?>
    </table><?php if(!$rows)echo '<p class="desk-empty">No matching customers.</p>'; ?></div><?php return ob_get_clean();
}

function desk_categories():string
{
    $counts=array_column(db()->query('SELECT family,COUNT(*) n FROM products GROUP BY family')->fetchAll(),'n','family');
    ob_start(); ?><h1>Product categories</h1><div class="dash-grid">
    <section class="sheet"><div class="sheet-head"><h2>All categories</h2></div><div class="tablewrap"><table><thead><tr><th>Name</th><th>Slug</th><th>Products</th></tr></thead><tbody>
    <?php foreach(catalog_categories() as $key=>$label): ?><tr><td><a href="/admin/products?category=<?=urlencode($key)?>"><?=e($label)?></a></td><td><?=e($key)?></td><td><?=(int)($counts[$key]??0)?></td></tr><?php endforeach ?></tbody></table></div></section>
    <form class="card" method="post"><?=csrf_field()?><h2>Add category</h2><label>Name<input name="name" required maxlength="60"></label><label>Slug<input name="slug" maxlength="56" placeholder="Generated from name"></label><p class="muted">New categories appear in shop filters when they have a published item.</p><button>Add category</button></form></div><?php return ob_get_clean();
}

function desk_list():string
{
    $categories=catalog_categories();
    $q=get_text('q');$category=get_text('category');$stock=get_text('stock');$status=get_text('status');
    $filters=[];$args=[];
    if($category!==''){$filters[]='p.family=?';$args[]=$category;}
    if($q!==''){
        $filters[]='(p.title LIKE ? OR p.slug LIKE ? OR EXISTS (SELECT 1 FROM variants sk WHERE sk.product_id=p.id AND sk.sku LIKE ?))';
        array_push($args,'%'.$q.'%','%'.$q.'%','%'.$q.'%');
    }
    if($status==='published'||$status==='draft')$filters[]='p.active='.($status==='published'?'1':'0');
    $where=$filters?' WHERE '.implode(' AND ',$filters):'';
    $select="SELECT p.id,p.title,p.slug,p.active,p.family,p.featured_order,COUNT(v.id) qty,
        COALESCE(SUM(GREATEST(v.stock_on_hand-COALESCE(r.n,0),0)),0) available,
        MIN(v.price_paise) lo,MAX(v.price_paise) hi,MIN(v.stock_on_hand-COALESCE(r.n,0)) lowest
        FROM products p LEFT JOIN variants v ON v.product_id=p.id AND v.active=1
        LEFT JOIN (SELECT variant_id,SUM(quantity) n FROM reservations WHERE state='active' AND expires_at>UTC_TIMESTAMP() GROUP BY variant_id) r ON r.variant_id=v.id
        $where GROUP BY p.id,p.title,p.slug,p.active,p.family,p.featured_order";
    $select.=match($stock){'low'=>' HAVING lowest<=3 AND p.active=1','in'=>' HAVING available>0','out'=>' HAVING available=0',default=>''};
    $total=(int)store_query('SELECT COUNT(*) FROM ('.$select.') counts',$args)->fetchColumn();
    $pages=max(1,(int)ceil($total/20));$num=max(1,min($pages,(int)get_text('page')));
    $sort=match(get_text('sort')){'name'=>'p.title','price'=>'lo','stock'=>'available','featured'=>'p.featured_order',default=>'p.id DESC'};
    $rows=store_query($select.' ORDER BY '.$sort.',p.id LIMIT 20 OFFSET '.(($num-1)*20),$args)->fetchAll();
    $numbers=db()->query('SELECT COUNT(*) n,COALESCE(SUM(active),0) live FROM products')->fetch();
    $facets=[''=>['All',$numbers['n']],'published'=>['Published',$numbers['live']],'draft'=>['Drafts',$numbers['n']-$numbers['live']]];
    $url=fn(array $args)=>'/admin/products?'.e(http_build_query(array_filter(array_merge(['q'=>$q,'stock'=>$stock,'category'=>$category,'status'=>$status,'sort'=>get_text('sort')],$args),fn($x)=>$x!=='')));
    ob_start(); ?>
    <div class="desk-title"><h1>Products</h1><a href="/admin/products/categories" class="secondary btn"><?=icon('grid')?> Categories</a></div>
    <div class="sheet product-sheet"><div class="status-tabs">
        <?php foreach($facets as $k=>[$label,$n]): ?><a <?=$status===$k?'aria-current="page"':''?> href="<?=$url(['status'=>$k])?>"><?=$label?><b><?=(int)$n?></b></a><?php endforeach ?>
    </div>
    <form method="get" class="desk-bar"><input type="hidden" name="status" value="<?=e($status)?>">
        <div class="desk-search"><?=icon('search')?><input name="q" aria-label="Search products" value="<?=e($q)?>" placeholder="Search by name or SKU"></div>
        <?php foreach(['category'=>['All categories']+$categories,'stock'=>['All stock','in'=>'In stock','low'=>'Low stock','out'=>'Out of stock'],'sort'=>['Newest first','name'=>'Name A–Z','price'=>'Price low to high','stock'=>'Stock low to high','featured'=>'Display order']] as $key=>$values): ?>
            <select aria-label="<?=e(ucfirst($key))?>" name="<?=$key?>"><?php foreach($values as $id=>$label): $id=$id===0?'':$id; ?><option value="<?=e((string)$id)?>" <?=get_text($key)===$id?'selected':''?>><?=e($label)?></option><?php endforeach ?></select>
        <?php endforeach ?>
        <button>Filter</button><?php if($q||$stock||$category||$status||get_text('sort')): ?><a href="/admin/products">Clear</a><?php endif ?>
    </form>
    <form method="post" data-bulk><?=csrf_field()?>
    <div class="mass"><strong data-selected>0 selected</strong><select name="intent" required aria-label="Bulk action"><option value="">Bulk actions</option><option value="publish">Publish</option><option value="draft">Move to draft</option></select><button class="secondary">Apply</button></div>
    <div class="tablewrap"><table class="p-table"><thead><tr><th><input data-select-all type="checkbox" aria-label="Select all on this page"></th><th>Product</th><th>SKU</th><th>Stock</th><th>Price</th><th>Category</th><th>Status</th></tr></thead><tbody>
    <?php foreach($rows as $p):
        $id=(int)$p['id']; $edit='/admin/products/'.$id;
        $vs=CatalogService::variants($id,true);$active=array_values(array_filter($vs,fn($v)=>$v['active']));
        $v=$active[0]??$vs[0]??[]; $qty=(int)$p['available']; ?>
        <tr><td><input name="ids[]" type="checkbox" value="<?=$id?>" aria-label="Select <?=e($p['title'])?>"></td>
        <td><div class="product-cell"><a href="<?=$edit?>" tabindex="-1" aria-hidden="true"><img src="<?=e(product_thumb($v))?>" alt=""></a>
        <div><a class="name" href="<?=$edit?>"><?=e($p['title'])?></a>
            <div class="row-actions"><a href="<?=$edit?>">Edit</a><a data-quick href="<?=$edit?>">Quick edit</a><a href="<?=$edit?>?copy=1">Duplicate</a>
            <?php if($p['active'] && $active): ?><a target="_blank" rel="noopener" href="/p/<?=e($p['slug'])?>">View ↗</a><?php endif ?></div></div></div></td>
        <td><?=e($v['sku']??'—')?><?php if(count($active)>1): ?><small><?=count($active)?> variations</small><?php endif ?></td>
        <td><span class="available <?=$qty===0?'none':($qty<=3?'few':'')?>"><?=$qty===0?'Out of stock':$qty.' in stock'?></span></td>
        <td><?=$p['lo']===null?'—':money((int)$p['lo']).($p['lo']!=$p['hi']?' – '.money((int)$p['hi']):'')?></td>
        <td><?=e($categories[$p['family']]??$p['family'])?></td><td><span class="state <?=$p['active']?'live':''?>"><?=$p['active']?'Published':'Draft'?></span></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
    <?php if(!$rows): ?><div class="desk-empty"><?=icon('box')?><h3>No matching products</h3><a href="/admin/products">Clear filters</a></div><?php endif ?>
    </form>
    <dialog id="quick" aria-labelledby="quick-title">
    <div class="sheet-head"><h2 id="quick-title">Quick edit</h2><button type="button" class="plain" aria-label="Close quick edit"><?=icon('close')?></button></div>
    <div class="quick-body"></div></dialog>
    <div class="pages"><span><?=$total?> product<?=$total===1?'':'s'?></span>
        <?php if($num>1): ?><a href="<?=$url(['page'=>$num-1])?>">← Previous</a><?php endif ?>Page <?=$num?> of <?=$pages?>
        <?php if($num<$pages): ?><a href="<?=$url(['page'=>$num+1])?>">Next →</a><?php endif ?>
    </div></div>
    <?php return ob_get_clean();
}

function desk_file(string $name,string $label,string $src='',bool $multi=false):void
{
    ?><label class="photo-picker">
        <span class="photo-preview"><?php if($src): ?><img src="<?=e($src)?>" alt=""><?php else: ?><?=desk_icon('upload')?><?php endif ?></span>
        <span><?=e($label)?></span>
        <input type="file" name="<?=e($name)?>" accept="image/jpeg,image/png,image/webp" <?=$multi?'multiple':''?>>
    </label><?php
}

function desk_variation(string $index,array $v=[]):void
{
    $prefix='variants['.$index.']';
    $price=fn($n)=>$n===null?'':number_format((int)$n/100,2,'.','');
    $mrp=$v['mrp_paise']??null;$selling=$v['price_paise']??null;
    $sale=$mrp>$selling;
    ?>
    <fieldset class="variation">
        <input type="hidden" name="<?=$prefix?>[id]" value="<?=(int)($v['id']??0)?>">
        <div class="variant-head"><strong><?=e($v['option_value']??'Product details')?></strong>
            <label><input type="checkbox" name="<?=$prefix?>[active]" <?=($v['active']??1)?'checked':''?>> Enabled</label>
            <?php if(empty($v['id'])): ?><button type="button" class="link remove-row">Remove</button><?php endif ?>
        </div>
        <div class="field-grid">
            <label>SKU<input name="<?=$prefix?>[sku]" maxlength="80" value="<?=e($v['sku']??'')?>" placeholder="VY-ITEM-01" autocomplete="off"></label>
            <label>Stock on hand<input name="<?=$prefix?>[stock]" type="number" min="0" max="10000000" value="<?=(int)($v['stock_on_hand']??0)?>">
                <?php if(!empty($v['reserved'])): ?><small><?=(int)$v['reserved']?> reserved</small><?php endif ?></label>
            <label>Regular price (₹)<input name="<?=$prefix?>[regular]" type="number" min="0.01" step="0.01" max="9999999.99" value="<?=$price($sale?$mrp:$selling)?>" placeholder="0.00"></label>
            <label>Sale price (₹)<input name="<?=$prefix?>[sale]" type="number" min="0.01" step="0.01" max="9999999.99" value="<?=$price($sale?$selling:null)?>" placeholder="Optional"></label>
            <label class="option-field">Attribute<input name="<?=$prefix?>[name]" maxlength="80" value="<?=e($v['option_name']??'')?>" placeholder="Colour"></label>
            <label class="option-field">Value<input name="<?=$prefix?>[value]" maxlength="120" value="<?=e($v['option_value']??'')?>" placeholder="Black"></label>
        </div>
        <?php if(!empty($v['id'])): ?><label class="stock-note" hidden>Reason for stock change<input name="<?=$prefix?>[reason]" maxlength="255" placeholder="Optional, e.g. new delivery"></label><?php endif ?>
        <div class="variation-image"><?php desk_file('photo_'.$index,'Variation image',!empty($v['image_path'])?product_image($v):''); ?></div>
    </fieldset><?php
}

function desk_editor(int $id=0,bool $copy=false):string
{
    $p=['commission_eligible'=>1,'coupon_eligible'=>1,'active'=>0,'featured_order'=>100];
    $vs=$photos=[];$stamp='';
    if($id)[$p,$vs,$photos,$stamp]=CatalogEditor::state($id);
    $source=$copy?$id:0;
    if($copy){
        $id=0;$p['title'].=' (copy)';$p['slug']='';$p['active']=0;$photos=[];
        foreach($vs as &$v){$v['id']=0;$v['sku']='';$v['stock_on_hand']=0;}unset($v);
    }
    $primary=$vs[0]??[];foreach($vs as $v)if($v['active']){$primary=$v;break;}
    $variable=count($vs)>1||($vs && $vs[0]['option_value']!=='Standard');
    if(!$vs)$vs[]=[];
    $live=(bool)$p['active'];
    $nonce=bin2hex(random_bytes(16));
    $_SESSION['edit_tokens'][$nonce]=[$id,$source,$stamp];
    $_SESSION['edit_tokens']=array_slice($_SESSION['edit_tokens'],-30,null,true);
    ob_start(); ?>
    <div class="desk-title"><h1><?=$id?'Edit product':($copy?'Duplicate product':'Add product')?></h1><a href="/admin/products">← All products</a></div>
    <form action="/admin/products/<?=$id?:'new'?>" method="post" enctype="multipart/form-data" id="product-form">
    <?=csrf_field()?><input type="hidden" name="editor_token" value="<?=$nonce?>">
    <p role="alert" class="error" data-error hidden></p>
    <div class="editor">
        <div class="editor-main">
        <section class="card">
            <label>Product name<input class="title-input" name="title" required minlength="3" maxlength="190" value="<?=e($p['title']??'')?>" placeholder="Enter a product name"></label>
            <label class="permalink">Permalink <span>/p/</span><input name="slug" maxlength="160" pattern="[a-z0-9\-]{3,160}" value="<?=e($p['slug']??'')?>" placeholder="product-name"></label>
            <label>Product description<textarea name="description" rows="6" maxlength="15000" placeholder="Describe the product, materials and how to use it."><?=e($p['description']??'')?></textarea></label>
            <label>Short description<textarea name="subtitle" rows="2" maxlength="255" placeholder="One line for product cards"><?=e($p['subtitle']??'')?></textarea></label>
        </section>
        <section class="sheet product-data">
            <div class="sheet-head"><h2>Product data</h2>
            <select id="kind" aria-label="Product type"><option value="simple">Simple product</option><option value="variable" <?=$variable?'selected':''?>>Variable product</option></select></div>
            <div class="data-tabs" aria-label="Product data">
                <button type="button" data-panel="prices" aria-pressed="true">Pricing & inventory</button>
                <button type="button" data-panel="specs" aria-pressed="false">Specifications</button>
                <button type="button" data-panel="options" aria-pressed="false">Advanced</button>
            </div>
            <div id="prices">
            <div id="variant-rows"><?php foreach($vs as $i=>$v){if(!empty($v['id']))$v['reserved']=InventoryService::activeReserved((int)$v['id']);desk_variation((string)$i,$v);} ?></div>
            <template id="variation-template"><?php desk_variation('INDEX'); ?></template>
            <div class="add-row"><button type="button" class="secondary" id="add-variation"><?=icon('plus')?> Add variation</button>
            <small>Disable an existing variation to keep its order history.</small></div>
            </div>
            <div id="specs"><label>Specifications<textarea rows="6" maxlength="10000" name="specifications" placeholder="Material | Stainless steel&#10;Capacity | 1.2 L"><?=e($p['specifications']??'')?></textarea></label><small>One feature per line, separated by a vertical bar.</small>
            <label>In the box<input name="box_contents" maxlength="255" value="<?=e($p['box_contents']??'')?>"></label></div>
            <div id="options"><label>Display order<input type="number" min="0" max="99999" name="featured_order" value="<?=(int)$p['featured_order']?>"></label><small>Lower numbers appear first within the collection.</small>
            <label><input type="checkbox" name="coupon_eligible" <?=$p['coupon_eligible']?'checked':''?>> Allow creator coupons</label>
            <label><input type="checkbox" name="commission_eligible" <?=$p['commission_eligible']?'checked':''?>> Eligible for creator commission</label></div>
        </section></div>
        <aside class="editor-aside">
            <section class="card publish"><div class="inline-head"><h2>Publish</h2><span class="state <?=$live?'live':''?>"><?=$live?'Published':'Draft'?></span></div>
            <?php if($live): ?><a target="_blank" rel="noopener" href="/p/<?=e($p['slug'])?>">View product ↗</a><?php endif ?>
            <?php if($copy): ?><p>Photos are reused. Enter new SKUs and stock.</p><?php endif ?>
            <div class="save-bar"><button class="secondary" name="intent" value="draft"><?=$live?'Move to draft':'Save draft'?></button><button name="intent" value="publish"><?=$live?'Update':'Publish'?></button></div></section>
            <section class="card"><h2>Category</h2><label>Product category<select name="family" required>
            <?php foreach(catalog_categories() as $key=>$name): ?><option value="<?=e($key)?>" <?=($p['family']??'')===$key?'selected':''?>><?=e($name)?></option><?php endforeach ?>
            </select></label><div class="category-links"><button type="button" class="link" data-category-add>+ Add category</button><a href="/admin/products/categories" target="_blank" rel="noopener">Manage ↗</a></div>
            <div hidden data-category-create><label>New category<input maxlength="60" placeholder="Category name"></label><button type="button" class="secondary">Create category</button><small role="status"></small></div></section>
            <section class="card"><h2>Product image</h2><?php desk_file('cover',!empty($primary['image_path'])?'Change image':'Choose image',!empty($primary['image_path'])?product_image($primary):''); ?><small>Default image for the first enabled variation. JPG, PNG or WebP up to 2 MB per photo.</small></section>
            <section class="card"><h2>Product gallery</h2><?php desk_file('gallery[]','Add gallery images','',true); ?>
            <small>Choose multiple photos. Save up to 7 MB in one update.</small>
            <?php if($photos): ?><div class="media-grid"><?php foreach($photos as $photo): $mid=(int)$photo['id']; ?>
            <details><summary><img loading="lazy" src="/<?=e($photo['path'])?>" alt="<?=e($photo['alt'])?>"><span><?=e($photo['alt'])?></span></summary>
                <label>Image description<input name="alt[<?=$mid?>]" value="<?=e($photo['alt'])?>" maxlength="220"></label>
                <label>Position<input name="rank[<?=$mid?>]" type="number" min="0" max="999999" value="<?=(int)$photo['sort_order']?>"></label>
                <label><input type="radio" name="use_photo" value="<?=$mid?>"> Set as product image</label>
                <label><input type="checkbox" name="remove[<?=$mid?>]"> Remove from gallery</label>
            </details><?php endforeach ?></div><?php endif ?></section>
        </aside>
    </div><input type="hidden" name="complete" value="1"></form>
    <?php return ob_get_clean();
}

function desk_routes(string $path,string $method):void
{
    if(!preg_match('~^/admin(?:/customers|/products(?:/(?:new|categories|[1-9][0-9]*))?)?$~D',$path))return;
    $admin=AuthService::requireAdmin();
    $uid=(int)$admin['id'];
    $ajax=($_SERVER['HTTP_X_VAYURO_EDITOR']??'')==='1';
    $next='/admin/products';
    try{
        if($method==='POST'){
            if(empty($_SESSION['_csrf'])||!is_string($_POST['_csrf']??null)){http_response_code(419);exit;}
            post_only();
            if($path==='/admin/products'){
                CatalogEditor::bulk((array)($_POST['ids']??[]),str_post('intent'),$uid);
                $message='Products updated.';
            }elseif($path==='/admin/products/categories'){
                $next=$path;
                $name=str_post('name');
                $slug=str_post('slug')?:CatalogEditor::slug($name);
                if(!preg_match('/^[a-z][a-z0-9-]{1,55}$/D',$slug)||mb_strlen($name)<2||mb_strlen($name)>60||isset(catalog_categories()[$slug]))
                    throw new InvalidArgumentException('Choose a unique category slug and name.');
                store_query('INSERT INTO settings(setting_key,setting_value) VALUES(?,?)',['catalog_category_'.$slug,$name]);
                if($ajax){header('Content-Type: application/json');echo json_encode(compact('slug','name'));exit;}
                $message='Category added.';
            }elseif(preg_match('~^/admin/products/(new|[1-9][0-9]*)$~D',$path,$m)){
                $id=(int)$m[1];$token=str_post('editor_token');
                $edit=$_SESSION['edit_tokens'][$token]??null;
                if(!$edit||$edit[0]!==$id)throw new InvalidArgumentException('This form has expired or was saved already. Reopen the product.');
                $input=$_POST;
                $input['stamp']=$edit[2];$input['duplicate']=$edit[1];
                $saved=(new CatalogEditor())->save($id,$input,$_FILES,$uid);
                unset($_SESSION['edit_tokens'][$token]);
                $next='/admin/products/'.$saved;
                $message=str_post('intent')==='draft'?'Draft saved.':'Product saved and published.';
            }else{http_response_code(405);exit;}
            flash('success',$message);
            if($ajax){header('Content-Type: application/json');echo json_encode(['next'=>$next]);}
            else header('Location: '.$next,true,303);
            exit;
        }
        if($method!=='GET'){http_response_code(405);exit;}
        [$title,$body]=match($path){
            '/admin'=>['Dashboard',desk_home()],
            '/admin/products'=>['Products',desk_list()],
            '/admin/products/categories'=>['Categories',desk_categories()],
            '/admin/products/new'=>['Add product',desk_editor()],
            '/admin/customers'=>['Customers',desk_customers()],
            default=>[get_text('copy')==='1'?'Duplicate product':'Edit product',desk_editor((int)basename($path),get_text('copy')==='1')]
        };
        if($ajax && preg_match('~^/admin/products/[1-9][0-9]*$~D',$path)){
            header('Content-Type: application/json');echo json_encode(['editor'=>$body],JSON_THROW_ON_ERROR);exit;
        }
        page($title,$body,'admin');exit;
    }catch(Throwable $ex){
        if(db()->inTransaction())db()->rollBack();
        $message=$ex instanceof InvalidArgumentException?$ex->getMessage():'Could not complete this action. Check the product details and try again.';
        if(!($ex instanceof InvalidArgumentException))error_log('Catalogue: '.get_class($ex).' '.$ex->getCode().' line '.$ex->getLine());
        if($ajax){http_response_code(422);header('Content-Type: application/json');echo json_encode(['error'=>$message]);exit;}
        if($method==='POST'){flash('error',$message);header('Location: '.$next,true,303);exit;}
        http_response_code($ex instanceof InvalidArgumentException?404:500);
        page('Store manager','<p class="error">'.e($message).'</p><a href="/admin/products">Back to products</a>','admin');exit;
    }
}
