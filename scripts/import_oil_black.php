<?php
declare(strict_types=1);
// Import once after migrations. Subsequent runs must never replenish sold stock.
if (PHP_SAPI !== 'cli') exit;
require_once dirname(__DIR__).'/app/bootstrap.php';

$sku='VY-OIL-500-BLK';
$slug='spray-pour-oil-dispenser';
$photos=[
    'black'=>'Vayuro 500 ml glass oil dispenser with black spray lid, handle and box',
    'spray-pour'=>'Pouring oil over a salad and spraying vegetables on a grill',
    'features'=>'Black lid, spray nozzle, refillable glass body and grip handle',
    'fine-mist'=>'Fine oil spray covering grilled vegetables',
    'uses'=>'Using the dispenser for salads, stir-fries, grilling and baking',
    'comparison'=>'Spray and pour functions compared with a pour-only bottle',
];
$base='assets/products/oil-500-';
foreach ($photos as $key=>$alt) {
    if (!is_file(dirname(__DIR__).'/public/'.$base.$key.'.webp')) throw new RuntimeException("Missing photo $key");
}
$pdo=db();
$pdo->beginTransaction();
try {
    $exists=$pdo->prepare('SELECT id FROM variants WHERE sku=? FOR UPDATE');
    $exists->execute([$sku]);
    if($exists->fetchColumn()){
        $pdo->rollBack();
        echo "Already imported. Inventory unchanged.\n";
        return;
    }
    $pdo->prepare('INSERT INTO products(slug,family,title,subtitle,description,specifications,box_contents)
        VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title),subtitle=VALUES(subtitle),
        description=VALUES(description),specifications=VALUES(specifications),box_contents=VALUES(box_contents)')
        ->execute([$slug,'kitchen-essentials','500 ml 2-in-1 Glass Oil Dispenser','Refillable oil sprayer & pourer',
            'Mist vegetables before air frying or pour a steady drizzle over a salad. The refillable glass bottle lets you switch between a fine spray and a pour without changing lids.',
            "Capacity | 500 ml\nBottle | Glass\nWeight | 200 g\nCare | Hand wash only\nSuitable for | Cooking oil, olive oil, vinegar and salad dressing",
            '1 glass bottle with a black spray-and-pour lid and handle']);
    $product=CatalogService::productBySlug($slug,true);
    $pid=(int)$product['id'];
    // Retire only the untouched demo artwork options, preserving IDs and order history.
    $hide=$pdo->prepare('UPDATE variants SET active=0 WHERE product_id=? AND sku=? AND image_path=?');
    foreach(['GRN-RIB'=>'green-ribbed','GRN-PLN'=>'green-plain','YLW-PLN'=>'yellow-plain'] as $code=>$file){
        $hide->execute([$pid,'VY-OIL-'.$code,'assets/products/oil-'.$file.'.svg']);
    }
    $pdo->prepare('INSERT INTO variants(product_id,sku,option_name,option_value,price_paise,mrp_paise,stock_on_hand,image_path)
        VALUES(?,?,?,?,?,?,?,?)')->execute([$pid,$sku,'Colour','Black',23900,59900,20,$base.'black.webp']);
    $vid=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes)
        VALUES(?,?,?,?,?)')->execute([$vid,20,'opening_stock','catalogue:B0HMRZW4Q6','Website opening inventory for black dispenser']);
    $media=$pdo->prepare('INSERT INTO media(product_id,variant_id,path,alt,sort_order) VALUES(?,?,?,?,?)');
    $order=0;
    foreach($photos as $key=>$alt) $media->execute([$pid,$vid,$base.$key.'.webp',$alt,++$order]);
    $pdo->commit();
    echo "Imported $sku with $order photos.\n";
} catch(Throwable $e) {
    if($pdo->inTransaction()) $pdo->rollBack();
    throw $e;
}
