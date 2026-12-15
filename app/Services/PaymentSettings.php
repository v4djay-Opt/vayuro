<?php
declare(strict_types=1);

/** Per-request snapshot. Only encrypted payment profiles go to the settings table. */
final class PaymentSettings
{
    private const ROW='vayuro_payment_profiles_v1';
    private static ?array $snapshot=null;

    public static function local():bool
    {
        return env('APP_ENV')==='local' && in_array(strtolower((string)parse_url(app_url(),PHP_URL_HOST)),['localhost','127.0.0.1','[::1]'],true);
    }

    public static function publicHttps():bool
    {
        $url=app_url();
        $host=(string)parse_url($url,PHP_URL_HOST);
        return parse_url($url,PHP_URL_SCHEME)==='https' && filter_var($url,FILTER_VALIDATE_URL)
            && !parse_url($url,PHP_URL_USER) && !parse_url($url,PHP_URL_QUERY) && !parse_url($url,PHP_URL_FRAGMENT)
            && str_contains($host,'.') && !preg_match('/(?:^|\.)(?:local|test|localhost|invalid)$/i',$host)
            && (!filter_var($host,FILTER_VALIDATE_IP) || filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE));
    }

    private static function key():string
    {
        $key=env('VAYURO_PAYMENT_KEY','');
        if($key===''){
            $file=dirname(__DIR__).'/.vayuro-payment-key.php';
            $raw=is_file($file)?@file_get_contents($file):false;
            if(is_string($raw) && str_starts_with($raw,"<?php exit; ?>\n"))$key=trim(substr($raw,15));
        }
        if(!preg_match('/^[0-9a-f]{64}$/iD',$key))throw new RuntimeException('Payment key unavailable.');
        return hex2bin($key);
    }

    private static function seal(array $data):string
    {
        $nonce=random_bytes(12);
        $cipher=openssl_encrypt(json_encode($data,JSON_THROW_ON_ERROR),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,$nonce,$tag,self::ROW);
        if($cipher===false)throw new RuntimeException('Could not protect payment settings.');
        return base64_encode($nonce.$tag.$cipher);
    }

    private static function unseal(string $text):array
    {
        $blob=base64_decode($text,true);
        if(!$blob || strlen($blob)<29)throw new RuntimeException('Invalid payment settings.');
        $plain=openssl_decrypt(substr($blob,28),'aes-256-gcm',self::key(),OPENSSL_RAW_DATA,substr($blob,0,12),substr($blob,12,16),self::ROW);
        if($plain===false)throw new RuntimeException('Payment settings unavailable.');
        return json_decode($plain,true,16,JSON_THROW_ON_ERROR);
    }

    private static function row(bool $lock=false):?string
    {
        $st=db()->prepare('SELECT setting_value FROM settings WHERE setting_key=?'.($lock?' FOR UPDATE':''));
        $st->execute([self::ROW]);$v=$st->fetchColumn();
        return $v===false?null:(string)$v;
    }

    private static function defaults():array
    {
        $id=(string)env('RAZORPAY_KEY_ID','');
        $mode=str_starts_with($id,'rzp_live_')?'live':'test';
        $profile=['id'=>$id,'secret'=>(string)env('RAZORPAY_KEY_SECRET',''),'hook'=>(string)env('RAZORPAY_WEBHOOK_SECRET','')];
        $profiles=[];
        if(self::validPair($mode,$profile) && self::validHook($profile['hook']))$profiles[$mode]=$profile;
        $fixture=self::local() && env('RAZORPAY_MODE','fixture')==='fixture';
        return ['mode'=>$fixture?'fixture':$mode,'enabled'=>$fixture||isset($profiles[$mode]),'profiles'=>$profiles];
    }

    private static function read():array
    {
        if(self::$snapshot!==null)return self::$snapshot;
        $text=self::row();
        try{$data=$text===null?self::defaults():self::unseal($text);}
        catch(Throwable){$data=['mode'=>'test','enabled'=>false,'profiles'=>[],'locked'=>true];}
        $data['version']=hash('sha256',$text??'initial');
        return self::$snapshot=$data;
    }

    public static function mode():string{return self::read()['mode'];}
    public static function cod():bool{return setting('cod_enabled',env('COD_ENABLED','false'))==='true';}
    public static function online():bool
    {
        $data=self::read();$mode=$data['mode'];
        if(!$data['enabled'])return false;
        if($mode==='fixture')return self::local();
        if(!isset($data['profiles'][$mode]))return false;
        return $mode==='live'?self::publicHttps():self::local();
    }

    public static function profile(string $mode):array
    {
        if($mode==='fixture' && self::local() && self::mode()==='fixture'){
            return ['id'=>'','secret'=>env('RAZORPAY_KEY_SECRET')?:'vayuro-local-fixture-secret',
                'hook'=>env('RAZORPAY_WEBHOOK_SECRET')?:'vayuro-local-webhook-secret'];
        }
        return self::read()['profiles'][$mode]??throw new RuntimeException('Payment profile unavailable.');
    }

    public static function overview():array
    {
        $data=self::read();$info=[];
        foreach(['test','live'] as $mode){
            $p=$data['profiles'][$mode]??[];
            $info[$mode]=['id'=>empty($p)?'':'rzp_'.$mode.'_••••'.substr($p['id'],-4),'checked'=>$p['checked']??0];
        }
        try{self::key();$ready=true;}catch(Throwable){$ready=false;}
        return ['mode'=>$data['mode'],'enabled'=>self::online(),'cod'=>self::cod(),'profiles'=>$info,
            'ready'=>$ready && empty($data['locked']),'version'=>$data['version']];
    }

    private static function validPair(string $mode,array $p):bool
    {
        return preg_match('/^rzp_'.$mode.'_[A-Za-z0-9_-]{6,96}$/D',$p['id'])===1
            && preg_match('/^[!-~]{8,256}$/D',$p['secret'])===1
            && !str_contains(strtoupper($p['id'].$p['secret']),'REPLACE');
    }
    private static function validHook(string $value):bool
    {
        return strlen($value)>=8 && strlen($value)<=256 && !preg_match('/[\x00-\x1f\x7f]/',$value)
            && !str_contains(strtoupper($value),'REPLACE');
    }

    /** Non-mutating credentials check. Never log or render the provider response. */
    private static function probe(array $p):void
    {
        if(!function_exists('curl_init'))throw new InvalidArgumentException('Enable PHP cURL to verify Razorpay access.');
        $ch=curl_init('https://api.razorpay.com/v1/orders?count=1');
        curl_setopt_array($ch,[CURLOPT_HTTPAUTH=>CURLAUTH_BASIC,CURLOPT_USERPWD=>$p['id'].':'.$p['secret'],
            CURLOPT_RETURNTRANSFER=>true,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>12,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2]);
        $response=curl_exec($ch);$status=(int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
        if($status===401||$status===403)throw new InvalidArgumentException('Razorpay rejected these credentials. Check the selected mode, API key and access permissions.');
        if($status!==200 || !is_string($response) || !is_array(json_decode($response,true)['items']??null))
            throw new InvalidArgumentException('Could not verify Razorpay access. Check the connection and try again.');
    }

    public static function update(array $input,int $admin):string
    {
        $data=self::read();
        if(!empty($data['locked']))throw new RuntimeException('The payment key is unavailable.');
        $mode=$input['mode']??'';$action=$input['action']??'';
        $test=$action==='test';$enabled=isset($input['online']);$cod=isset($input['cod']);
        if(!in_array($mode,['fixture','test','live'],true)||!in_array($action,['test','save'],true))
            throw new InvalidArgumentException('Choose a payment mode and action.');
        if(!hash_equals($data['version'],(string)($input['version']??'')))throw new InvalidArgumentException('Payment settings changed. Reload before saving.');
        if(!$test && !$enabled && !$cod)throw new InvalidArgumentException('Keep at least one payment method enabled.');
        if(!$test && $enabled && $mode!=='live' && !self::local())throw new InvalidArgumentException('Only live payments or cash on delivery can be enabled on the public store.');
        if(!$test && $enabled && $mode==='live' && !self::publicHttps())throw new InvalidArgumentException('Set a public HTTPS store URL before enabling live payments.');
        if(!$test && $enabled && $mode==='live' && empty($input['confirm_live']))throw new InvalidArgumentException('Confirm live payments to continue.');
        if($mode==='fixture' && ($test||!self::local()))throw new InvalidArgumentException('The demo is available only on localhost.');
        $fields=$input['keys'][$mode]??[];
        $id=trim((string)($fields['id']??''));$secret=trim((string)($fields['secret']??''));$hook=trim((string)($fields['hook']??''));
        if($mode!=='fixture' && ($test||$enabled||$id!==''||$secret!==''||$hook!=='')){
            $p=$data['profiles'][$mode]??['id'=>'','secret'=>'','hook'=>''];
            if(($id==='')!==($secret===''))throw new InvalidArgumentException('Provide both Key ID and Key Secret when replacing an API key.');
            if($id!==''){$p['id']=$id;$p['secret']=$secret;}
            if(!self::validPair($mode,$p))throw new InvalidArgumentException("Enter a valid rzp_{$mode}_ Key ID and matching Key Secret.");
            if($hook!=='')$p['hook']=$hook;
            if(!$test){
                if(!self::validHook($p['hook']) || hash_equals($p['secret'],$p['hook']))throw new InvalidArgumentException('Choose a separate webhook secret of 8–256 characters.');
                $other=$data['profiles'][$mode==='test'?'live':'test']['hook']??'';
                if(hash_equals($other,$p['hook']))throw new InvalidArgumentException('Use different webhook secrets for test and live payments.');
            }
            if($test || $id!=='' || empty($p['checked']) || !$data['enabled'] || $data['mode']!==$mode){
                self::probe($p);
                if($test)return 'Razorpay accepted the API keys. No payment was created. Save changes to apply these settings.';
                $p['checked']=time();
            }
            $data['profiles'][$mode]=$p;
        }
        $data['enabled']=$enabled;$data['mode']=$mode;
        $version=$data['version'];unset($data['version']);
        $cipher=self::seal($data);
        db()->beginTransaction();
        try{
            $old=self::row(true);
            if(!hash_equals($version,hash('sha256',$old??'initial')))throw new InvalidArgumentException('Payment settings changed. Reload before saving.');
            if($old===null)store_query('INSERT INTO settings(setting_key,setting_value) VALUES(?,?)',[self::ROW,$cipher]);
            else store_query('UPDATE settings SET setting_value=? WHERE setting_key=?',[$cipher,self::ROW]);
            $st=store_query("SELECT setting_value FROM settings WHERE setting_key='cod_enabled' FOR UPDATE");
            if($st->fetchColumn()===false)store_query("INSERT INTO settings(setting_key,setting_value) VALUES('cod_enabled',?)",[$cod?'true':'false']);
            else store_query("UPDATE settings SET setting_value=? WHERE setting_key='cod_enabled'",[$cod?'true':'false']);
            audit($admin,'payment_settings_updated','settings','payments',compact('mode','enabled','cod'));
            db()->commit();self::$snapshot=null;
        }catch(Throwable $e){if(db()->inTransaction())db()->rollBack();throw $e;}
        return 'Payment settings saved.';
    }
}
