<?php
declare(strict_types=1);
$variantId=(int)$argv[1];$key=(string)$argv[2];$qty=(int)($argv[3]??1);$dbName=(string)($argv[4]??'vayuro');
$_ENV['APP_ENV']='local';$_ENV['APP_URL']='http://localhost:8080';$_ENV['DB_HOST']='127.0.0.1';$_ENV['DB_PORT']='3306';$_ENV['DB_DATABASE']=$dbName;$_ENV['DB_USERNAME']='root';$_ENV['DB_PASSWORD']='';$_ENV['RAZORPAY_MODE']='fixture';
foreach($_ENV as $k=>$v) if(str_starts_with($k,'DB_')||str_starts_with($k,'RAZORPAY_')||str_starts_with($k,'APP_')) putenv($k.'='.$v);
require_once dirname(__DIR__).'/app/bootstrap.php';
try{
    $v=CatalogService::variant($variantId);if(!$v)throw new RuntimeException('missing variant');$v['quantity']=$qty;
    $customer=['name'=>'Race Shopper','email'=>'race@example.test','phone'=>'9876543210','address_line1'=>'1 Race Road','address_line2'=>'','city'=>'Mumbai','state'=>'MH','pincode'=>'400001'];
    $order=CheckoutService::createOrder([$v],$customer,$key,null,'prepaid');
    echo 'OK '.$order['id'];
}catch(Throwable $e){echo 'FAIL '.$e->getMessage();}
