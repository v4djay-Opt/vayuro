<?php
declare(strict_types=1);

/** One order-safe transaction for product details, prices, inventory and gallery. */
final class CatalogEditor
{
    private array $created=[];
    public static function state(int $id,bool $lock=false):array
    {
        $suffix=$lock?' FOR UPDATE':'';
        $p=store_query('SELECT * FROM products WHERE id=?'.$suffix,[$id])->fetch();
        if(!$p)throw new InvalidArgumentException('Product no longer available.');
        $variants=store_query('SELECT * FROM variants WHERE product_id=? ORDER BY id'.$suffix,[$id])->fetchAll();
        $photos=store_query('SELECT * FROM media WHERE product_id=? AND is_demo=0 ORDER BY sort_order,id'.$suffix,[$id])->fetchAll();
        return [$p,$variants,$photos,hash('sha256',json_encode([$p,$variants,$photos],JSON_THROW_ON_ERROR))];
    }
    public static function slug(string $title):string
    {
        return trim(substr(preg_replace('/[^a-z0-9]+/','-',strtolower($title)),0,160),'-');
    }
    private static function number(string $n,int $max,string $label):int
    {
        if(!ctype_digit($n)||(int)$n>$max)throw new InvalidArgumentException("Check $label. Use a whole number from 0 to $max.");
        return (int)$n;
    }
    private static function paise(string $n):int
    {
        if(!preg_match('/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D',$n))throw new InvalidArgumentException('Enter prices in rupees with at most two decimal places.');
        $parts=explode('.',$n);
        return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
    }
    private function image(array $file):string
    {
        if(($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return '';
        if($file['error']!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size']>2097152)
            throw new InvalidArgumentException('Upload a JPG, PNG or WebP image up to 2 MB.');
        return $this->encode($file['tmp_name']);
    }
    private function encode(string $path):string
    {
        $size=@getimagesize($path);
        if(!$size||!in_array($size[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true)||$size[0]*$size[1]>16000000)
            throw new InvalidArgumentException('Choose a valid JPG, PNG or WebP photo up to 16 megapixels.');
        $im=@imagecreatefromstring(file_get_contents($path));
        if(!$im)throw new InvalidArgumentException('This image could not be decoded.');
        if(max($size[0],$size[1])>1920){
            $scale=1920/max($size[0],$size[1]);
            $im=imagescale($im,max(1,(int)round($size[0]*$scale)),max(1,(int)round($size[1]*$scale)));
        }
        $rel='assets/uploads/'.bin2hex(random_bytes(16)).'.webp';
        $dest=dirname(__DIR__,2).'/public/'.$rel;
        $this->created[]=$dest;
        if(!@imagewebp($im,$dest,88)||!is_file($dest)||!filesize($dest))throw new RuntimeException('Upload failed');
        return $rel;
    }
    private function uploads(array $files):array
    {
        $images=[];
        foreach($files as $key=>$file){
            if($key==='gallery'){
                foreach($file['error'] as $i=>$error){
                    $path=$this->image(['error'=>$error,'tmp_name'=>$file['tmp_name'][$i],'size'=>$file['size'][$i]]);
                    if($path!=='')$images['gallery'][]=$path;
                }
            }elseif(preg_match('/^(cover|photo_[0-9]+)$/D',$key)){
                $path=$this->image($file);
                if($path!=='')$images[$key]=$path;
            }
        }
        return $images;
    }
    private static function rows(array $rows,array $old,bool $publish):array
    {
        $seen=$names=$used=[];$hasLive=false;
        if(count($rows)>50)throw new InvalidArgumentException('Save up to 50 variations at a time.');
        foreach($rows as $k=>&$v){
            if(!is_int($k)||!is_array($v))throw new InvalidArgumentException('Invalid variation.');
            $id=(int)($v['id']??0);
            if($id && (!isset($old[$id])||isset($seen[$id])))throw new InvalidArgumentException('Variation does not belong to this product.');
            if($id)$seen[$id]=true;
            $sku=strtoupper(trim($v['sku']??''));
            $regular=trim($v['regular']??'');$sale=trim($v['sale']??'');
            $name=trim($v['name']??'')?:'Option';$value=trim($v['value']??'')?:'Standard';
            if(!$id && !$publish && $sku==='' && $regular==='' && $sale==='' && empty($v['stock']) && count($rows)===1){unset($rows[$k]);continue;}
            if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{2,79}$/D',$sku)||isset($used[$sku]))throw new InvalidArgumentException('Each variation needs a unique SKU of 3–80 letters, digits, dots, dashes or underscores.');
            $used[$sku]=true;
            $opt=strtolower($name.'|'.$value);
            if(isset($names[$opt])||mb_strlen($name)>80||mb_strlen($value)>120)throw new InvalidArgumentException('Use a distinct option value for every variation.');
            $names[$opt]=true;
            $mrp=self::paise($regular);$price=$sale===''?$mrp:self::paise($sale);
            if(!$price||($sale!=='' && $price>=$mrp))throw new InvalidArgumentException('Regular price must be positive. The sale price must be lower.');
            $stock=self::number(trim((string)($v['stock']??'')),10000000,'stock');
            if($id && $stock<InventoryService::activeReserved($id))throw new InvalidArgumentException("Stock for $sku cannot be lower than reserved stock.");
            $reason=trim($v['reason']??'')?:'Product editor';
            if(mb_strlen($reason)>255)throw new InvalidArgumentException('Shorten the stock note to 255 characters.');
            $active=isset($v['active'])?1:0;
            if($active)$hasLive=true;
            $v=compact('id','sku','name','value','price','stock','active','reason')+['mrp'=>$sale===''?null:$mrp];
        }
        unset($v);
        if(count($seen)!==count($old))throw new InvalidArgumentException('Variation data is incomplete. Reload the product.');
        if(!$hasLive && $publish)throw new InvalidArgumentException('Enable at least one priced variation before publishing.');
        return $rows;
    }
    private static function variant(int $pid,array $v,?array $old,string $image,int $admin):int
    {
        $id=$v['id'];
        $values=[$v['sku'],$v['name'],$v['value'],$v['price'],$v['mrp'],$v['stock'],$v['active'],$image];
        if($id){
            store_query('UPDATE variants SET sku=?,option_name=?,option_value=?,price_paise=?,mrp_paise=?,stock_on_hand=?,active=?,image_path=? WHERE id=? AND product_id=?',[...$values,$id,$pid]);
        }else{
            store_query('INSERT INTO variants(sku,option_name,option_value,price_paise,mrp_paise,stock_on_hand,active,image_path,product_id) VALUES(?,?,?,?,?,?,?,?,?)',[...$values,$pid]);
            $id=(int)db()->lastInsertId();
        }
        $delta=$v['stock']-(int)($old['stock_on_hand']??0);
        if($delta){
            store_query('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes) VALUES(?,?,?,?,?)',[$id,$delta,$old?'manual_adjust':'initial_allocation','editor-'.$id.'-'.bin2hex(random_bytes(10)),$v['reason']]);
            audit($admin,'stock_adjusted','variant',(string)$id,['delta'=>$delta,'reason'=>$v['reason']]);
        }
        return $id;
    }
    public function save(int $id,array $in,array $files,int $admin):int
    {
        $publish=($in['intent']??'')==='publish';
        if(!in_array($in['intent']??'',['publish','draft'],true)||!isset($in['complete']))throw new InvalidArgumentException('Incomplete form. Reload and retry with fewer photos.');
        $in['title']=trim($in['title']??'');
        $in['slug']=trim($in['slug']??'')?:self::slug($in['title']);
        if(!isset(catalog_categories()[$in['family']??'']))throw new InvalidArgumentException('Select a product category.');
        if(!preg_match('/^[a-z0-9-]{3,160}$/D',$in['slug']) || mb_strlen($in['title'])<3)throw new InvalidArgumentException('Add a product name and valid URL slug of at least three characters.');
        foreach(['title'=>190,'subtitle'=>255,'box_contents'=>255,'description'=>15000,'specifications'=>10000] as $key=>$limit){
            $in[$key]=trim($in[$key]??'');
            if(mb_strlen($in[$key])>$limit)throw new InvalidArgumentException("Shorten the $key field to $limit characters.");
        }
        $in['featured_order']=self::number(trim((string)($in['featured_order']??'100')),99999,'display order');
        $in['id']=$id;unset($in['active']);
        if($publish)$in['active']=1;
        $this->created=[];
        try{
            $up=$this->uploads($files);
            db()->beginTransaction();
            $vs=$media=[];
            if($id){
                [, $vs,$media,$stamp]=self::state($id,true);
                if(!hash_equals($stamp,$in['stamp']??''))throw new InvalidArgumentException('The product or stock changed in another session. Reload before editing.');
            }
            $sourceVs=$sourcePhotos=[];
            if(!$id && !empty($in['duplicate'])){
                [, $sourceVs,$sourcePhotos,$sourceStamp]=self::state((int)$in['duplicate'],true);
                if(!hash_equals($sourceStamp,$in['stamp']??''))throw new InvalidArgumentException('Original product changed. Reopen the duplicate form.');
            }
            $old=array_column($vs,null,'id');
            $rows=self::rows($in['variants']??[],$old,$publish);
            if(!$rows && $up)throw new InvalidArgumentException('Enter a SKU and price to save photos with your draft.');
            $pid=AdminService::saveProduct($in,$admin);
            if(!$id)store_query('UPDATE products SET specifications=?,box_contents=? WHERE id=?',[$in['specifications'],$in['box_contents'],$pid]);
            $library=array_column($media,null,'id');
            $cover=$up['cover']??'';
            if(!$cover && !empty($in['use_photo'])){
                $chosen=$library[(int)$in['use_photo']]??null;
                if(!$chosen||!empty($in['remove'][$chosen['id']]))throw new InvalidArgumentException('Choose a photo from this product.');
                $cover=$chosen['path'];
            }
            $primary=null;
            foreach($rows as $k=>$row)if($row['active']){$primary=$k;break;}
            $primary??=array_key_first($rows);
            $first=$primary===null?'':($old[$rows[$primary]['id']??0]['image_path']??'');
            $default=$cover?:$first;
            $linked=[];$added=[];$copies=[];
            foreach($rows as $k=>$v){
                $previous=$old[$v['id']]??null;
                $path=$previous['image_path']??$sourceVs[$k]['image_path']??'';
                if($cover && ($k===$primary || $path===$first))$path=$cover;
                $path=$up['photo_'.$k]??($path?:$default);
                if(!$path && $publish && $v['active'])throw new InvalidArgumentException('Choose a product image before publishing.');
                if($path)$linked[$path]=true;
                $vid=self::variant($pid,$v,$previous,$path,$admin);
                if(isset($sourceVs[$k]))$copies[$sourceVs[$k]['id']]=$vid;
                if(isset($up['photo_'.$k]))$added[]=[$vid,$path,$v['value']];
            }
            foreach($sourcePhotos as $photo){
                if($photo['variant_id']!==null && !isset($copies[$photo['variant_id']]))continue;
                store_query('INSERT INTO media(product_id,variant_id,path,alt,sort_order,is_demo) VALUES(?,?,?,?,?,0)',[$pid,$photo['variant_id']===null?null:($copies[$photo['variant_id']]??null),$photo['path'],$photo['alt'],$photo['sort_order']]);
            }
            foreach($media as $item){
                $mid=$item['id'];
                if(isset($in['remove'][$mid])){
                    if(isset($linked[$item['path']]))throw new InvalidArgumentException('Replace this image on its variation before removing it.');
                    store_query('DELETE FROM media WHERE id=? AND product_id=?',[$mid,$pid]);continue;
                }
                $alt=trim($in['alt'][$mid]??$item['alt']);
                if(mb_strlen($alt)>220)throw new InvalidArgumentException('Shorten photo descriptions to 220 characters.');
                $rank=self::number((string)($in['rank'][$mid]??$item['sort_order']),999999,'image position');
                store_query('UPDATE media SET alt=?,sort_order=? WHERE id=? AND product_id=?',[$alt,$rank,$mid,$pid]);
            }
            if(isset($up['cover']))$added[]=[null,$up['cover'],''];
            foreach($up['gallery']??[] as $photo)$added[]=[null,$photo,''];
            foreach($added as [$variant,$path,$extra]){
                store_query('INSERT INTO media(product_id,variant_id,path,alt,sort_order,is_demo) VALUES(?,?,?,?,?,0)',[$pid,$variant,$path,mb_substr(trim($in['title'].' '.$extra),0,220),100]);
            }
            db()->commit();return $pid;
        }catch(Throwable $ex){
            if(db()->inTransaction())db()->rollBack();
            foreach($this->created as $dest)if(is_file($dest))unlink($dest);
            if($ex instanceof PDOException && $ex->getCode()==='23000')throw new InvalidArgumentException('A product URL or SKU is already in use. Choose a unique value.');
            throw $ex;
        }
    }

    public static function bulk(array $ids,string $intent,int $admin):void
    {
        $ids=array_unique(array_map('intval',$ids));sort($ids);
        if(!$ids||count($ids)>50||!in_array($intent,['draft','publish'],true))throw new InvalidArgumentException('Select products and a bulk action.');
        db()->beginTransaction();
        try{
            foreach($ids as $id){
                [, $vs]=self::state($id,true);
                if($intent==='publish'){
                    $active=array_filter($vs,fn($v)=>$v['active']);
                    if(!$active || array_filter($active,fn($v)=>!$v['price_paise']||!$v['image_path']))throw new InvalidArgumentException('Every published item needs an enabled variation with a price and photo.');
                }
                store_query('UPDATE products SET active=? WHERE id=?',[(int)($intent==='publish'),$id]);
                audit($admin,'product_'.$intent,'product',(string)$id,[]);
            }
            db()->commit();
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
    }
}
