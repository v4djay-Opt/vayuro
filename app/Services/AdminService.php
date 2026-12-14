<?php
declare(strict_types=1);

final class AdminService
{
    public static function normalizedCode(string $code): string
    {
        $code=strtoupper(preg_replace('/[^A-Z0-9_-]/','',trim($code)));
        if(strlen($code)<3 || strlen($code)>60) throw new InvalidArgumentException('Coupon code must be 3-60 letters, numbers, dash or underscore');
        return $code;
    }

    public static function createCreator(array $in,int $adminId): array
    {
        $name=trim((string)($in['name']??''));
        $email=strtolower(trim((string)($in['email']??'')));
        $mobile=trim((string)($in['mobile']??''));
        $code=self::normalizedCode((string)($in['code']??''));
        $discount=(int)($in['discount_bps']??0);
        $commission=(int)($in['commission_bps']??0);
        if(strlen($name)<2) throw new InvalidArgumentException('Creator name is required');
        if(!filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Valid creator email is required');
        if($discount<0||$discount>10000||$commission<0||$commission>10000) throw new InvalidArgumentException('Rates must be between 0 and 10000 basis points');
        db()->beginTransaction();
        try{
            db()->prepare('INSERT INTO users(email_norm,password_hash,role,active) VALUES(?,?,?,0)')
                ->execute([$email,password_hash(bin2hex(random_bytes(24)),PASSWORD_DEFAULT),'creator']);
            $uid=(int)db()->lastInsertId();
            db()->prepare('INSERT INTO creators(user_id,name,email,mobile,code_norm,discount_bps,commission_bps,active) VALUES(?,?,?,?,?,?,?,1)')
                ->execute([$uid,$name,$email,$mobile,$code,$discount,$commission]);
            $cid=(int)db()->lastInsertId();
            audit($adminId,'creator_created','creator',(string)$cid,['email'=>$email,'code'=>$code]);
            db()->commit();
            return ['creator_id'=>$cid,'invite_url'=>AuthService::issueInvite($cid,$adminId)];
        }catch(Throwable $e){ if(db()->inTransaction())db()->rollBack(); throw $e; }
    }

    public static function updateCreator(int $creatorId,array $in,int $adminId): void
    {
        $name=trim((string)($in['name']??''));
        $email=strtolower(trim((string)($in['email']??'')));
        $mobile=trim((string)($in['mobile']??''));
        $code=self::normalizedCode((string)($in['code']??''));
        $discount=(int)($in['discount_bps']??0); $commission=(int)($in['commission_bps']??0);
        if(strlen($name)<2||!filter_var($email,FILTER_VALIDATE_EMAIL)||$discount<0||$discount>10000||$commission<0||$commission>10000) throw new InvalidArgumentException('Check creator details and rates');
        db()->beginTransaction();
        $before=db()->prepare('SELECT * FROM creators WHERE id=?');$before->execute([$creatorId]);$old=$before->fetch();
        if(!$old){db()->rollBack();throw new RuntimeException('Creator not found');}
        db()->prepare('UPDATE creators SET name=?,email=?,mobile=?,code_norm=?,discount_bps=?,commission_bps=? WHERE id=?')
          ->execute([$name,$email,$mobile,$code,$discount,$commission,$creatorId]);
        db()->prepare('UPDATE users u JOIN creators c ON c.user_id=u.id SET u.email_norm=? WHERE c.id=?')->execute([$email,$creatorId]);
        audit($adminId,'creator_terms_updated','creator',(string)$creatorId,['before'=>$old,'after'=>compact('name','email','mobile','code','discount','commission')]);
        db()->commit();
    }

    public static function saveProduct(array $in,int $adminId): int
    {
        $id=(int)($in['id']??0);
        $slug=strtolower(trim((string)($in['slug']??'')));
        $family=trim((string)($in['family']??'kitchen-essentials'));
        $title=trim((string)($in['title']??''));
        $subtitle=trim((string)($in['subtitle']??''));
        $description=trim((string)($in['description']??''));
        $active=isset($in['active'])?1:0;
        $coupon=isset($in['coupon_eligible'])?1:0;
        $commission=isset($in['commission_eligible'])?1:0;
        $featured=(int)($in['featured_order']??100);
        if(!preg_match('/^[a-z0-9-]{3,160}$/',$slug)||strlen($title)<3) throw new InvalidArgumentException('Valid slug and title are required');
        if($id){
            db()->prepare('UPDATE products SET slug=?,family=?,title=?,subtitle=?,description=?,active=?,coupon_eligible=?,commission_eligible=?,featured_order=? WHERE id=?')
              ->execute([$slug,$family,$title,$subtitle,$description,$active,$coupon,$commission,$featured,$id]);
            if(isset($in['specifications'],$in['box_contents'])){
                db()->prepare('UPDATE products SET specifications=?,box_contents=? WHERE id=?')
                    ->execute([trim($in['specifications']),trim($in['box_contents']),$id]);
            }
            audit($adminId,'product_updated','product',(string)$id,['slug'=>$slug]);
            return $id;
        }
        db()->prepare('INSERT INTO products(slug,family,title,subtitle,description,active,coupon_eligible,commission_eligible,featured_order) VALUES(?,?,?,?,?,?,?,?,?)')
          ->execute([$slug,$family,$title,$subtitle,$description,$active,$coupon,$commission,$featured]);
        $id=(int)db()->lastInsertId(); audit($adminId,'product_created','product',(string)$id,['slug'=>$slug]); return $id;
    }

    public static function saveVariant(array $in,int $adminId): int
    {
        $id=(int)($in['id']??0);$productId=(int)($in['product_id']??0);
        $sku=strtoupper(trim((string)($in['sku']??'')));$on=trim((string)($in['option_name']??'Option'));$ov=trim((string)($in['option_value']??''));
        $price=(int)round(((float)($in['price']??0))*100);$mrp=trim((string)($in['mrp']??''));$mrp=$mrp===''?null:(int)round(((float)$mrp)*100);
        $stock=(int)($in['stock_on_hand']??0);$active=isset($in['active'])?1:0;$image=trim((string)($in['image_path']??''));
        if($image==='')$image='assets/products/mesh-pack-10.svg';
        if(!preg_match('#^assets/(products|uploads)/[A-Za-z0-9._-]+$#',$image)) throw new InvalidArgumentException('Image path must reference a file under assets/products or assets/uploads');
        if($productId<1||strlen($sku)<3||$ov===''||$price<0||$stock<0) throw new InvalidArgumentException('Check SKU, option, price and stock');
        if($id){
            $st=db()->prepare('SELECT stock_on_hand FROM variants WHERE id=?');$st->execute([$id]);$oldStock=(int)$st->fetchColumn();
            db()->prepare('UPDATE variants SET product_id=?,sku=?,option_name=?,option_value=?,price_paise=?,mrp_paise=?,active=?,image_path=? WHERE id=?')
              ->execute([$productId,$sku,$on,$ov,$price,$mrp,$active,$image,$id]);
            if($stock!==$oldStock) InventoryService::adjust($id,$stock-$oldStock,'Admin catalogue stock correction',$adminId);
            audit($adminId,'variant_updated','variant',(string)$id,['sku'=>$sku]);return $id;
        }
        db()->prepare('INSERT INTO variants(product_id,sku,option_name,option_value,price_paise,mrp_paise,stock_on_hand,active,image_path) VALUES(?,?,?,?,?,?,?,?,?)')
          ->execute([$productId,$sku,$on,$ov,$price,$mrp,$stock,$active,$image]);
        $id=(int)db()->lastInsertId();
        if($stock>0) db()->prepare('INSERT INTO stock_movements(variant_id,quantity_delta,movement_type,source_key,notes) VALUES(?,?,?,?,?)')->execute([$id,$stock,'initial_allocation','initial-variant-'.$id,'Initial website stock allocation']);
        audit($adminId,'variant_created','variant',(string)$id,['sku'=>$sku]);return $id;
    }

    public static function setProductRate(int $creatorId,int $productId,?int $rate,int $adminId): void
    {
        if($rate===null){db()->prepare('DELETE FROM creator_product_rates WHERE creator_id=? AND product_id=?')->execute([$creatorId,$productId]);return;}
        if($rate<0||$rate>10000) throw new InvalidArgumentException('Override must be 0-10000 basis points');
        db()->prepare('INSERT INTO creator_product_rates(creator_id,product_id,rate_bps) VALUES(?,?,?) ON DUPLICATE KEY UPDATE rate_bps=VALUES(rate_bps)')->execute([$creatorId,$productId,$rate]);
        audit($adminId,'creator_product_rate_set','creator',(string)$creatorId,['product'=>$productId,'rate_bps'=>$rate]);
    }

    public static function attachMedia(int $productId,?int $variantId,string $path,string $alt,bool $demo,int $adminId): void
    {
        if(strlen($alt)<3) throw new InvalidArgumentException('Alt text is required');
        if($variantId && (int)(CatalogService::variant($variantId)['product_id']??0)!==$productId)
            throw new InvalidArgumentException('Choose a variant of this product');
        db()->prepare('INSERT INTO media(product_id,variant_id,path,alt,is_demo) VALUES(?,?,?,?,?)')->execute([$productId,$variantId,$path,$alt,$demo?1:0]);
        if($variantId) db()->prepare('UPDATE variants SET image_path=? WHERE id=?')->execute([$path,$variantId]);
        audit($adminId,'media_attached','product',(string)$productId,['path'=>$path]);
    }
}
