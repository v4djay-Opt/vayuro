<?php
declare(strict_types=1);
$creatorId=(int)$argv[1];$entryIds=array_map('intval',explode(',',(string)$argv[2]));$adminId=(int)$argv[3];$dbName=(string)$argv[4];
$_ENV['APP_ENV']='local';$_ENV['APP_URL']='http://localhost:8080';$_ENV['DB_HOST']='127.0.0.1';$_ENV['DB_PORT']='3306';$_ENV['DB_DATABASE']=$dbName;$_ENV['DB_USERNAME']='root';$_ENV['DB_PASSWORD']='';$_ENV['RAZORPAY_MODE']='fixture';
foreach($_ENV as $k=>$v) if(str_starts_with($k,'DB_')||str_starts_with($k,'RAZORPAY_')||str_starts_with($k,'APP_')) putenv($k.'='.$v);
require_once dirname(__DIR__).'/app/bootstrap.php';
try{$id=PayoutService::reserve($creatorId,$entryIds,$adminId);echo 'OK '.$id;}catch(Throwable $e){echo 'FAIL '.$e->getMessage();}
