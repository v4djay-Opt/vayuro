<?php
declare(strict_types=1);

final class OrderUpdates
{
    public const FROM='order@vayuro.in';
    // Called in the transaction which changes the order. Never send before commit.
    public static function record(int $id,string $event,string $title,string $copy):void
    {
        if(!db()->inTransaction())throw new LogicException('An order transaction is required');
        $email=store_query('SELECT email FROM orders WHERE id=? FOR UPDATE',[$id])->fetchColumn();
        if($email===false)throw new LogicException('Missing order');
        if(store_query('SELECT id FROM order_updates WHERE order_id=? AND event_key=? FOR UPDATE',[$id,$event])->fetchColumn())return;
        $state=self::mode()==='preview'?'preview':'queued';
        store_query('INSERT INTO order_updates(order_id,event_key,headline,message,recipient,mail_state,next_at,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',
            [$id,$event,$title,$copy,$email,$state]);
        if($state==='queued' && PHP_SAPI!=='cli' && self::mode()==='smtp'){
            register_shutdown_function(static function()use($id){
                try{
                    if(db()->inTransaction())return;
                    if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
                    if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
                    self::drain(1,$id);
                }catch(Throwable $e){error_log('Vayuro order mail pending. Check order updates.');}
            });
        }
    }

    public static function mode():string
    {
        if(env('ORDER_MAIL_MODE','preview')!=='smtp')return 'preview';
        if(!function_exists('curl_init') || !filter_var(self::FROM,FILTER_VALIDATE_EMAIL)
            || !filter_var(env('ORDER_SMTP_HOST',''),FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)
            || !in_array((string)env('ORDER_SMTP_PORT','587'),['465','587'],true)
            || !env('ORDER_SMTP_USER',self::FROM) || !env('ORDER_SMTP_PASS'))return 'unconfigured';
        return 'smtp';
    }

    public static function history(int $id):array
    {
        return store_query('SELECT * FROM order_updates WHERE order_id=? ORDER BY id DESC',[$id])->fetchAll();
    }

    public static function message(array $row):string
    {
        $url=app_url('/track');
        $link=str_starts_with($url,'https://')?"Track your order: ".$url."\n":'';
        return "VAYURO\n\nOrder ".$row['public_ref']."\n".$row['headline']."\n\n".$row['message']."\n\n".
            "Update time: ".display_datetime($row['created_at'])." (India)\n".$link.
            "Use your order reference and checkout contact details to track your order.\n\nVayuro Customer Care\n".self::FROM;
    }

    private static function smtp(array $row):array
    {
        $from=self::FROM;
        $to=$row['recipient'];
        if(!preg_match('/^[A-Za-z0-9 _|.-]+$/D',$row['public_ref'].$row['headline']) || !filter_var($to,FILTER_VALIDATE_EMAIL)||preg_match('/[\r\n<>]/',$to.$from))return ['failed','Invalid email address'];
        $domain=substr(strrchr($from,'@'),1);
        $port=(int)env('ORDER_SMTP_PORT',587);
        $url=($port===465?'smtps':'smtp').'://'.env('ORDER_SMTP_HOST').':'.$port;
        $subject='Vayuro | '.$row['public_ref'].' | '.$row['headline'];
        $mid=hash('sha256',$row['public_ref'].'|'.$row['event_key']);
        $payload="From: Vayuro <".$from.">\r\nTo: <".$to.">\r\nDate: ".gmdate('r')."\r\nMessage-ID: <".$mid.'@'.$domain.">\r\n".
            "Subject: ".$subject."\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n".
            "Content-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode(self::message($row)));
        $stream=fopen('php://memory','w+b');
        fwrite($stream,$payload);rewind($stream);
        $c=curl_init($url);
        try{
            curl_setopt_array($c,[CURLOPT_USERNAME=>(string)env('ORDER_SMTP_USER',self::FROM),CURLOPT_PASSWORD=>(string)env('ORDER_SMTP_PASS'),
              CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_USE_SSL=>CURLUSESSL_ALL,
              CURLOPT_MAIL_FROM=>'<'.$from.'>',CURLOPT_MAIL_RCPT=>['<'.$to.'>'],CURLOPT_UPLOAD=>true,
              CURLOPT_INFILE=>$stream,CURLOPT_INFILESIZE=>strlen($payload),CURLOPT_RETURNTRANSFER=>true,
              CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>15]);
            $result=curl_exec($c);$code=(int)curl_getinfo($c,CURLINFO_RESPONSE_CODE);
            if($result!==false && $code>=200 && $code<300)return ['accepted','SMTP accepted'];
            if($code>=500)return ['failed','SMTP rejection '.$code];
            if(($code>=400 && $code<500) || in_array(curl_errno($c),[6,7],true))return ['retry','Temporary SMTP failure '.$code];
            return ['review','Unknown delivery outcome. Check provider logs before retrying.'];
        }finally{fclose($stream);}
    }

    // An atomic claim protects concurrent workers. Ambiguous responses are never auto-replayed.
    public static function drain(int $max=25,?int $onlyOrder=null,?callable $transport=null):int
    {
        if(db()->inTransaction())throw new LogicException('Commit first');
        if(!$transport && self::mode()!=='smtp')return 0;
        $sent=0;
        store_query("UPDATE order_updates SET mail_state='review',result_note='Interrupted send. Check provider logs.' WHERE mail_state='sending' AND attempted_at<?",[gmdate('Y-m-d H:i:s',time()-300)]);
        $sql="SELECT u.*,o.public_ref FROM order_updates u JOIN orders o ON o.id=u.order_id
              WHERE u.mail_state IN ('queued','retry') AND u.next_at<=UTC_TIMESTAMP()
              AND NOT EXISTS (SELECT 1 FROM order_updates older WHERE older.order_id=u.order_id AND older.id<u.id
              AND older.mail_state IN ('queued','retry','sending','review'))".
              ($onlyOrder!==null?' AND u.order_id=?':'').' ORDER BY u.id LIMIT '.max(1,min(100,$max));
        $rows=store_query($sql,$onlyOrder!==null?[$onlyOrder]:[])->fetchAll();
        foreach($rows as $r){
            $claim=store_query("UPDATE order_updates SET mail_state='sending',attempted_at=UTC_TIMESTAMP(),attempts=attempts+1 WHERE id=? AND mail_state IN ('queued','retry') AND next_at<=UTC_TIMESTAMP()",[$r['id']]);
            if($claim->rowCount()!==1)continue;
            try{[$state,$note]=$transport?$transport($r):self::smtp($r);}
            catch(Throwable $e){$state='review';$note='Send interrupted. Check SMTP logs.';}
            $attempt=(int)$r['attempts']+1;
            if($state==='retry' && $attempt>=5)$state='failed';
            $next=gmdate('Y-m-d H:i:s',time()+60*(2**min(8,$attempt-1)));
            store_query("UPDATE order_updates SET mail_state=?,result_note=?,next_at=?,accepted_at=? WHERE id=? AND mail_state='sending'",
                [$state,$note,$next,$state==='accepted'?gmdate('Y-m-d H:i:s'):null,$r['id']]);
            if($state==='accepted')$sent++;
        }
        return $sent;
    }
}
