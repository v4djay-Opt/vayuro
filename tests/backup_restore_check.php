<?php
declare(strict_types=1);
// Restores a mysqldump of the disposable acceptance database into a separate disposable database and reconciles order/inventory/commission history.
$source=getenv('DB_DATABASE')?:'vayuro_acceptance';
$restore='vayuro_restore_check';
$host=getenv('DB_HOST')?:'127.0.0.1';$port=getenv('DB_PORT')?:'3306';$user=getenv('DB_USERNAME')?:'root';$pass=getenv('DB_PASSWORD')?:'';
$rootDir=dirname(__DIR__);$backupDir=$rootDir.'/backups';if(!is_dir($backupDir))mkdir($backupDir,0775,true);
$mysql=null;$dump=null;
$mysql=is_file('C:/xampp/mysql/bin/mysql.exe')?'C:/xampp/mysql/bin/mysql.exe':'mysql';
$dump=is_file('C:/xampp/mysql/bin/mysqldump.exe')?'C:/xampp/mysql/bin/mysqldump.exe':'mysqldump';
$file=$backupDir.'/acceptance-backup.sql';
$auth='--host='.escapeshellarg($host).' --port='.escapeshellarg($port).' --user='.escapeshellarg($user).($pass!==''?' --password='.escapeshellarg($pass):'');
$cmdDump=escapeshellarg($dump).' '.$auth.' '.escapeshellarg($source).' --result-file='.escapeshellarg($file).' 2>&1';
exec($cmdDump,$out,$code);if($code!==0||!is_file($file)||filesize($file)<1000){fwrite(STDERR,"mysqldump failed\n".implode("\n",$out));exit(1);}
$server=new PDO('mysql:host='.$host.';port='.$port.';charset=utf8mb4',$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `$restore`");$server->exec("CREATE DATABASE `$restore` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$cmdRestore=escapeshellarg($mysql).' '.$auth.' '.escapeshellarg($restore).' < '.escapeshellarg($file).' 2>&1';
exec($cmdRestore,$out,$code);if($code!==0){fwrite(STDERR,"mysql restore failed\n".implode("\n",$out));exit(1);}
$pdo_db=function(string $db)use($host,$port,$user,$pass):PDO{return new PDO('mysql:host='.$host.';port='.$port.';dbname='.$db.';charset=utf8mb4',$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);};
$a=$pdo_db($source);$b=$pdo_db($restore);$ok=true;
function check(bool $cond,string $name):void{global $ok;echo ($cond?'PASS':'FAIL')." - $name\n";$ok=$ok&&$cond;}
foreach(['orders','order_lines','payment_attempts','stock_movements','commission_entries','payouts','payout_entries'] as $table){
 $ca=(int)$a->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();$cb=(int)$b->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
 check($ca===$cb,"restore preserves $table row count ($ca)");
}
$id=(int)$a->query('SELECT MAX(id) FROM orders')->fetchColumn();
foreach(['SELECT * FROM orders WHERE id=?','SELECT * FROM order_lines WHERE order_id=? ORDER BY id','SELECT sm.* FROM stock_movements sm JOIN order_lines ol ON ol.variant_id=sm.variant_id WHERE ol.order_id=? ORDER BY sm.id','SELECT ce.* FROM commission_entries ce JOIN order_lines ol ON ol.id=ce.order_line_id WHERE ol.order_id=? ORDER BY ce.id'] as $i=>$sql){
 $sa=$a->prepare($sql);$sa->execute([$id]);$sb=$b->prepare($sql);$sb->execute([$id]);
 check(json_encode($sa->fetchAll())===json_encode($sb->fetchAll()),'restored selected-order history matches '.['order','lines','stock movements','commissions'][$i]);
}
echo ($ok?'RESULT backup/restore reconciliation passed':'RESULT backup/restore reconciliation failed')."\n";
exit($ok?0:1);
