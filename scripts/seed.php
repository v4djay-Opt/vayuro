<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

if(db()->query("SELECT 1 FROM stock_movements WHERE movement_type='catalogue_import' LIMIT 1")->fetchColumn()){
    echo "Catalogue already imported. Skipping demo seed to preserve stock and product data.\n";
    return;
}

$settings=[
 'attribution_window_days'=>env('ATTRIBUTION_WINDOW_DAYS','30'),
 'reservation_minutes'=>env('RESERVATION_MINUTES','15'),
 'prepaid_expiry_minutes'=>env('PREPAID_EXPIRY_MINUTES','1440'),
 'return_window_days'=>env('RETURN_WINDOW_DAYS','7'),
 'shipping_flat_paise'=>env('SHIPPING_FLAT_PAISE','7900'),
 'free_shipping_threshold_paise'=>env('FREE_SHIPPING_THRESHOLD_PAISE','149900'),
 'cod_enabled'=>env('COD_ENABLED','false'),
 'demo_prices'=>'true',
 'inventory_assumption'=>'D1 demo assumption: dedicated website-managed stock; no Amazon synchronization',
];
foreach($settings as $k=>$v) set_setting($k,(string)$v);

$products=[
 ['tumblers-classic','tumblers','1.2 L Insulated Tumbler — Classic','Handle and straw','1.2 L insulated tumbler with handle and straw. Colour photography shown here is labelled staging artwork until owner photography is supplied.',[
  ['VY-TMB-CLS-BLK','Colour','Black',99900,'classic-black',8],['VY-TMB-CLS-GRD','Colour','Gradient',99900,'classic-gradient',8],['VY-TMB-CLS-GRN','Colour','Green',99900,'classic-green',8],['VY-TMB-CLS-ORG','Colour','Orange',99900,'classic-orange',8],['VY-TMB-CLS-PNK','Colour','Pink',99900,'classic-pink',8]]],
 ['tumblers-marble','tumblers','1.2 L Insulated Tumbler — Marble','Handle and straw','1.2 L insulated tumbler with handle and straw in marble finishes. Colour photography shown here is labelled staging artwork until owner photography is supplied.',[
  ['VY-TMB-MRB-PUR','Finish','Purple Marble',99900,'marble-purple',6],['VY-TMB-MRB-BLK','Finish','Black Marble',99900,'marble-black',6],['VY-TMB-MRB-OBL','Finish','Ocean Blue Marble',99900,'marble-ocean-blue',5],['VY-TMB-MRB-SGD','Finish','Silver-Grey Gold Marble',99900,'marble-silver-gold',6]]],
 ['cl-671-lamp-speaker','kitchen-essentials','CL-671 Rechargeable Bedside Lamp with Bluetooth Speaker','Rechargeable','CL-671 rechargeable bedside lamp with Bluetooth speaker. Touch control, colour modes, model details and box contents require owner validation before launch.',[
  ['VY-LMP-CL671','Model','CL-671',49900,'lamp-cl671',12]]],
 ['spray-pour-oil-dispenser','kitchen-essentials','500 ml Spray-and-Pour Glass Oil Dispenser','Two dispensing actions','500 ml glass oil dispenser with spray-and-pour operation. Confirmed finish and lid combinations only.',[
  ['VY-OIL-GRN-RIB','Finish','Green Ribbed',23900,'oil-green-ribbed',15],['VY-OIL-GRN-PLN','Finish','Green Plain',23900,'oil-green-plain',15],['VY-OIL-YLW-PLN','Finish','Yellow Plain',23900,'oil-yellow-plain',15]]],
 ['usb-milk-frother','kitchen-essentials','USB Rechargeable Handheld Milk Frother','Three-speed control','USB rechargeable handheld milk frother. Whisk and box contents require owner validation before launch.',[
  ['VY-FRO-USB','Model','USB Rechargeable',24900,'frother-standard',20]]],
 ['mesh-dishwashing-cloth-10','kitchen-essentials','Mesh Dishwashing Cloth','Pack of 10','Mesh dishwashing cloth supplied as a pack of 10. Pack quantity is explicit on the product and cart.',[
  ['VY-MSH-10','Pack size','Pack of 10',19900,'mesh-pack-10',25]]],
];
foreach($products as [$slug,$family,$title,$subtitle,$description,$variants]){
 if($slug==='spray-pour-oil-dispenser' && db()->query("SELECT id FROM variants WHERE sku='VY-OIL-500-BLK'")->fetchColumn()) continue;
 db()->prepare('INSERT INTO products(slug,family,title,subtitle,description,active) VALUES(?,?,?,?,?,1) ON DUPLICATE KEY UPDATE family=VALUES(family),title=VALUES(title),subtitle=VALUES(subtitle),description=VALUES(description),active=1')->execute([$slug,$family,$title,$subtitle,$description]);
 $pid=(int)db()->query('SELECT id FROM products WHERE slug='.db()->quote($slug))->fetchColumn();
 foreach($variants as [$sku,$on,$ov,$price,$img,$stock]){
  db()->prepare('INSERT INTO variants(product_id,sku,option_name,option_value,price_paise,mrp_paise,stock_on_hand,active,image_path) VALUES(?,?,?,?,?,?,?,1,?) ON DUPLICATE KEY UPDATE product_id=VALUES(product_id),option_name=VALUES(option_name),option_value=VALUES(option_value),price_paise=VALUES(price_paise),active=1,image_path=VALUES(image_path),stock_on_hand=GREATEST(stock_on_hand,VALUES(stock_on_hand))')
   ->execute([$pid,$sku,$on,$ov,$price,$price,$stock,'assets/products/'.$img.'.svg']);
 }
}
echo "Catalogue seeded with labelled demo prices and staging images\n";
