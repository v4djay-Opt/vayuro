<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli') exit;
require_once dirname(__DIR__).'/app/bootstrap.php';
$items=require __DIR__.'/catalogue_20261214.php';
$root=dirname(__DIR__).'/public/';
$stock=20;
$count=0;
foreach($items as $product){
    foreach($product['variants'] as [$asin,$sku,$option,$value,$price,$mrp,$photos]){
        if(count($photos)!==6 || $price<=0 || $mrp<$price) throw new RuntimeException("Invalid data for $sku");
        foreach($photos as $n=>$alt){
            foreach(['','-sm'] as $size){
                $file=$root.'assets/products/'.$asin.'-'.($n+1).$size.'.webp';
                if(!is_file($file) || !getimagesize($file)) throw new RuntimeException("Missing or invalid $file");
            }
        }
    }
}

$pdo=db();
$pdo->beginTransaction();
try {
    $already=$pdo->prepare('SELECT variant_id FROM stock_movements WHERE source_key=? FOR UPDATE');
    $upsert=$pdo->prepare('INSERT INTO products(slug,family,title,subtitle,description,specifications,box_contents)
        VALUES(?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE active=1,title=VALUES(title),subtitle=VALUES(subtitle),
        description=VALUES(description),specifications=VALUES(specifications),box_contents=VALUES(box_contents)');
    $lookup=$pdo->prepare('SELECT * FROM variants WHERE sku=? FOR UPDATE');
    $findId=$pdo->prepare('SELECT id FROM products WHERE slug=?');
    $insert=$pdo->prepare('INSERT INTO variants(product_id,sku,option_name,option_value,price_paise,mrp_paise,stock_on_hand,image_path)
        VALUES(?,?,?,?,?,?,?,?)');
    $update=$pdo->prepare('UPDATE variants SET option_name=?,option_value=?,price_paise=?,mrp_paise=?,stock_on_hand=?,active=1,image_path=? WHERE id=?');
    $record=$pdo->prepare('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes) VALUES(?,?,?,?,?)');
    $photo=$pdo->prepare('INSERT INTO media(product_id,variant_id,path,alt,sort_order) VALUES(?,?,?,?,?)');
    $hide=$pdo->prepare('UPDATE variants SET active=0 WHERE product_id=? AND sku=? AND image_path=?');
    $demos=[
        'tumblers-classic'=>['VY-TMB-CLS-GRN'=>'classic-green','VY-TMB-CLS-ORG'=>'classic-orange','VY-TMB-CLS-PNK'=>'classic-pink'],
        'tumblers-marble'=>['VY-TMB-MRB-BLK'=>'marble-black','VY-TMB-MRB-SGD'=>'marble-silver-gold'],
        'spray-pour-oil-dispenser'=>['VY-OIL-GRN-RIB'=>'oil-green-ribbed','VY-OIL-YLW-PLN'=>'oil-yellow-plain'],
    ];
    foreach($items as $slug=>$product){
        $pid=null;
        foreach($product['variants'] as [$asin,$sku,$option,$value,$price,$mrp,$photos]){
            $key='catalogue:'.$asin;
            $already->execute([$key]);
            if($already->fetchColumn()) continue;
            if(!$pid){
                $specs=[];
                foreach($product['specs'] as $field=>$text) $specs[]=$field.' | '.$text;
                $family=str_starts_with($slug,'tumblers-')?'tumblers':($slug==='cl-671-lamp-speaker'?'home-living':'kitchen-essentials');
                $upsert->execute([$slug,$family,$product['title'],$product['subtitle'],$product['description'],implode("\n",$specs),$product['box']]);
                $findId->execute([$slug]);
                $pid=(int)$findId->fetchColumn();
                foreach($demos[$slug]??[] as $demoSku=>$file) $hide->execute([$pid,$demoSku,'assets/products/'.$file.'.svg']);
            }
            $lookup->execute([$sku]);
            $v=$lookup->fetch();
            $prefix='assets/products/'.$asin.'-';
            $fields=[$option,$value,$price*100,$mrp*100,$stock,$prefix.'1.webp'];
            if($v){
                if((int)$v['product_id']!==$pid || !str_ends_with((string)$v['image_path'],'.svg'))
                    throw new RuntimeException("Unexpected non-demo SKU $sku");
                $vid=(int)$v['id'];
                $update->execute([...$fields,$vid]);
            }else{
                $insert->execute([$pid,$sku,...$fields]);
                $vid=(int)$pdo->lastInsertId();
            }
            $record->execute([$vid,$stock-(int)($v['stock_on_hand']??0),'catalogue_import',$key,'Confirmed website inventory of 20 units']);
            foreach($photos as $n=>$alt) $photo->execute([$pid,$vid,$prefix.($n+1).'.webp',$value.' — '.$alt,$n+1]);
            $count++;
        }
    }
    if(in_array('--dry-run',$argv,true)){
        $pdo->rollBack();
        echo "Validated $count variants, rolled back.\n";
    }else{
        $pdo->commit();
        echo "Imported $count variants. Existing imports skipped.\n";
    }
}catch(Throwable $error){
    if($pdo->inTransaction())$pdo->rollBack();
    throw $error;
}
