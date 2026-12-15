<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';
require_once dirname(__DIR__) . '/app/Services/InventoryService.php';
require_once dirname(__DIR__) . '/app/Services/PaymentService.php';
require_once dirname(__DIR__) . '/app/Services/CommissionService.php';
require_once dirname(__DIR__) . '/app/Services/OrderService.php';

$job = $argv[1] ?? 'all';
if(!preg_match('/^(all|reservations|orders|webhooks|reconcile|earnings|mail)$/',$job)){fwrite(STDERR,"Unknown job: $job
");exit(2);}
$lockName='vayuro-job-'.env('DB_DATABASE','vayuro').'-'.$job;
$st=db()->prepare('SELECT GET_LOCK(?,0)');$st->execute([$lockName]);
if((int)$st->fetchColumn()!==1){echo "Job already running: $job
";exit(0);}
try{
    db()->prepare('INSERT INTO job_locks(job_name,locked_at,heartbeat_at) VALUES(?,UTC_TIMESTAMP(),UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE locked_at=UTC_TIMESTAMP(),heartbeat_at=UTC_TIMESTAMP()')->execute([$job]);
    if ($job === 'all' || $job === 'mail') echo 'SMTP accepted: '.OrderUpdates::drain(50)."\n";
    if ($job === 'all' || $job === 'reservations') InventoryService::releaseExpiredReservations();
    if ($job === 'all' || $job === 'orders') OrderService::expireUnpaidOrders((int)setting('prepaid_expiry_minutes',1440));
    if ($job === 'all' || $job === 'webhooks') PaymentService::processStoredEvents(50);
    if ($job === 'all' || $job === 'reconcile') PaymentService::reconcilePending(50);
    if ($job === 'all' || $job === 'earnings') CommissionService::releaseEligible();
    db()->prepare('UPDATE job_locks SET heartbeat_at=UTC_TIMESTAMP() WHERE job_name=?')->execute([$job]);
    echo "Jobs complete: $job
";
}finally{
    $st=db()->prepare('SELECT RELEASE_LOCK(?)');$st->execute([$lockName]);
}
