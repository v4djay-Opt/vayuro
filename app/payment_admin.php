<?php
declare(strict_types=1);

function payment_admin_route(string $method):never
{
    $admin=AuthService::requireAdmin();
    header('Cache-Control: private, no-store');
    $secure=!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off';
    $loopback=PaymentSettings::local() && in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true);
    if(!$secure && !$loopback){
        http_response_code(403);
        page('Payments','<p class="error">Use a secure HTTPS connection or open the local store on this computer.</p>','admin');exit;
    }
    if($method==='GET'){page('Payments',payment_admin_view(),'admin');exit;}
    if($method!=='POST'){http_response_code(405);exit;}
    header('Content-Type: application/json');
    try{
        if(empty($_SESSION['_csrf'])||!is_string($_POST['_csrf']??null)||!hash_equals($_SESSION['_csrf'],$_POST['_csrf'])){
            http_response_code(419);echo json_encode(['error'=>'Your session expired. Reload and sign in again.']);exit;
        }
        if(rate_limit_exceeded('payments_admin',(string)$admin['id'],24,300))throw new InvalidArgumentException('Too many requests. Try again in five minutes.');
        $msg=PaymentSettings::update($_POST,(int)$admin['id']);
        if($_POST['action']==='save')flash('success',$msg);
        echo json_encode(['message'=>$msg,'saved'=>$_POST['action']==='save']);
    }catch(InvalidArgumentException $e){
        http_response_code(422);echo json_encode(['error'=>$e->getMessage()]);
    }catch(Throwable){
        http_response_code(503);echo json_encode(['error'=>'Settings unavailable. Check the server payment key and database.']);
    }
    exit;
}

function payment_admin_view():string
{
    $state=PaymentSettings::overview();$local=PaymentSettings::local();
    $labels=['test'=>'Test','live'=>'Live'];
    if($local)$labels['fixture']='Local demo';
    $selected=isset($labels[$state['mode']])?$state['mode']:'live';
    $online=$state['enabled'];$url=app_url('webhooks/razorpay');
    ob_start(); ?>
    <div class="desk-title"><h1>Payments</h1><a href="/admin/settings">← General settings</a></div>
    <?php if(!$state['ready']): ?><p class="error">Payment settings are locked. Restore the original server payment key before making changes.</p><?php endif ?>
    <form class="pay-form" id="pay-settings" method="post" action="/admin/settings/payments" autocomplete="off">
        <?=csrf_field()?><input type="hidden" name="version" value="<?=e($state['version'])?>">
        <div class="pay-grid">
            <div class="pay-stack">
                <section class="sheet">
                    <div class="pay-head"><span class="gateway-icon"><?=desk_icon('wallet')?></span>
                    <div><h2>Razorpay</h2><p>UPI, cards, netbanking and wallets</p></div>
                    <label class="pay-switch"><input type="checkbox" role="switch" name="online" aria-label="Enable online payments" <?=$online?'checked':''?>><span></span></label></div>
                    <div class="pay-section">
                    <fieldset><legend>Payment mode</legend>
                    <div class="mode-picker">
                    <?php foreach($labels as $mode=>$label): ?>
                    <label><input type="radio" name="mode" value="<?=$mode?>" <?=$selected===$mode?'checked':''?>><span><?=e($label)?></span></label>
                    <?php endforeach ?></div></fieldset>
                    <?php if($local): ?><div data-profile="fixture" <?=$selected!=='fixture'?'hidden':''?>>
                        <p class="pay-tip">Local demo simulates checkout on this computer. Choose Test to connect your Razorpay sandbox.</p>
                        <button type="button" class="secondary" id="setup-test">Set up test keys →</button>
                    </div><?php endif ?>
                    <?php foreach(['test','live'] as $mode): $saved=$state['profiles'][$mode];$live=$mode==='live'; ?>
                    <fieldset data-profile="<?=$mode?>" <?=$selected!==$mode?'disabled hidden':''?>>
                        <legend class="sr-only"><?=ucfirst($mode)?> credentials</legend>
                        <p class="pay-tip"><?=$live?(PaymentSettings::publicHttps()?'Live mode can collect real payments.':'You can check API access here. Live checkout needs a public HTTPS store URL.'):($local?'Use your Razorpay test keys. No money moves in test mode.':'You can check test credentials here. Test checkout is restricted to the local store.')?></p>
                        <div class="pay-fields">
                            <label>Key ID<input type="text" name="keys[<?=$mode?>][id]" maxlength="110" placeholder="<?=e($saved['id']?:'rzp_'.$mode.'_…')?>" spellcheck="false" autocomplete="off"></label>
                            <label>Key Secret<input type="password" name="keys[<?=$mode?>][secret]" placeholder="<?=$saved['id']?'•••••••• saved':'Enter key secret'?>" autocomplete="new-password" maxlength="256"></label>
                        </div>
                        <label>Webhook Secret<input type="password" name="keys[<?=$mode?>][hook]" placeholder="<?=$saved['id']?'•••••••• saved':'Use a separate secret'?>" autocomplete="new-password" maxlength="256"></label>
                        <small><?=$saved['id']?'Leave fields blank to keep saved values. Replace the Key ID and Key Secret together.':'Use the same webhook secret in Razorpay. Enter at least 8 characters.'?></small>
                        <div class="pay-tools"><button type="submit" class="secondary" name="action" value="test">Test connection</button>
                        <a href="https://dashboard.razorpay.com/" target="_blank" rel="noopener noreferrer">Razorpay dashboard ↗</a></div>
                        <?php if($live): ?><label class="confirm-live"><input type="checkbox" name="confirm_live"> I want to accept real payments on this store.</label><?php endif ?>
                    </fieldset><?php endforeach ?>
                    </div>
                </section>
                <section class="sheet"><div class="pay-head"><span class="gateway-icon cod-icon"><?=desk_icon('bag')?></span>
                    <div><h2>Cash on delivery</h2><p>Collect payment when the order arrives.</p></div>
                    <label class="pay-switch"><input type="checkbox" role="switch" aria-label="Enable cash on delivery" name="cod" <?=$state['cod']?'checked':''?>><span></span></label>
                </div></section>
            </div>
            <div class="pay-stack">
                <section class="sheet pay-section"><h2>Current checkout</h2>
                    <dl class="pay-status">
                    <div><dt>Online payments</dt><dd class="state <?=$online&&$selected==='live'?'live':''?>"><?=$online?e($labels[$selected]):'Off'?></dd></div>
                    <div><dt>Cash on delivery</dt><dd class="state <?=$state['cod']?'live':''?>"><?=$state['cod']?'On':'Off'?></dd></div>
                    <?php foreach($state['profiles'] as $mode=>$info): ?><div><dt><?=ucfirst($mode)?> keys</dt><dd><?=e($info['id']?:'Not set')?></dd></div>
                    <?php if($info['checked']): ?><div><dt>Last API check</dt><dd><?=e(date('j M, g:i a T',$info['checked']))?></dd></div><?php endif;endforeach ?>
                    </dl>
                    <small>Test connection checks API access only. Save changes to update checkout.</small>
                </section>
                <section class="sheet pay-section"><h2>Razorpay webhook</h2>
                    <p>In Razorpay, go to Account &amp; Settings → Webhooks → Add New Webhook.</p>
                    <label>Webhook URL<input readonly id="hook-url" value="<?=e($url)?>"></label>
                    <button type="button" class="secondary" id="copy-hook">Copy URL</button>
                    <p>Subscribe to <code>payment.captured</code> to confirm captured payments.</p>
                    <?php if(!PaymentSettings::publicHttps()): ?><small>Razorpay cannot reach localhost. Use your public HTTPS address with the same path after deployment.</small><?php endif ?>
                </section>
            </div>
        </div>
        <div class="pay-save"><span role="status" aria-live="polite" id="pay-result">Secrets are encrypted when saved.</span>
        <button type="submit" name="action" value="save" <?=$state['ready']?'':'disabled'?>>Save changes</button></div>
        <noscript><p>Enable JavaScript to switch profiles and save.</p></noscript>
    </form>
    <?php return ob_get_clean();
}
