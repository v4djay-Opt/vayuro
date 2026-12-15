<?php
declare(strict_types=1);

function admin_order_actions(array $o):array
{
    $fs=$o['fulfilment_status'];
    $paid=$o['payment_status'];
    $sales=[];
    if($fs==='confirmed')$sales['ship']='Mark shipped';
    if(in_array($fs,['confirmed','shipped'],true)){
        $sales['deliver']='Mark delivered';
        $sales['rto']='Record return to sender';
    }
    if($fs==='delivered' && $o['payment_method']==='cod' && $paid==='cod_pending')$sales['collect_cod']='Record COD collection';
    if(in_array($fs,['awaiting_confirmation','confirmed'],true))$sales['cancel']='Cancel order';
    if(in_array($fs,['delivered','partially_returned'],true))$sales['return']='Record return';
    if(in_array($paid,['captured','partially_refunded','cod_collected'],true))$sales['refund']='Record issued refund';
    if(in_array($o['status'],['paid_stock_exception','payment_exception'],true))$sales['resolve']='Review exception';
    return $sales;
}

function order_guard(array $o,string $action):void
{
    $id=(int)$o['id'];
    $key=str_post('submit_key');
    if(empty($_SESSION['order_form'][$id]) || !hash_equals($_SESSION['order_form'][$id],$key))
        throw new InvalidArgumentException('This order form has already been used or expired. Reload the order.');
    unset($_SESSION['order_form'][$id]);
    if($action==='resolve_return'){
        $match=store_query("SELECT r.id FROM return_lines r JOIN order_lines l ON l.id=r.order_line_id WHERE r.id=? AND l.order_id=? AND r.state='requested'",[int_post('return_id'),$id])->fetchColumn();
        if(!$match || !in_array(str_post('decision'),['accept','reject'],true))throw new InvalidArgumentException('Select an open return on this order.');
        return;
    }
    if(!isset(admin_order_actions($o)[$action]))throw new InvalidArgumentException('This action is unavailable for the current order status.');
    if($action==='return' && (!in_array(int_post('order_line_id'),array_map('intval',array_column($o['lines'],'id')),true) || !in_array(str_post('return_mode'),['requested','received'],true)))
        throw new InvalidArgumentException('Select a valid item from this order.');
    if(in_array($action,['rto','cancel','return','refund'],true) && (str_post('reason')==='' || strlen(str_post('reason'))>255))
        throw new InvalidArgumentException('Please include a short reason for this change.');
    if($action==='refund' && !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',str_post('amount')))throw new InvalidArgumentException('Enter a valid refund amount.');
}

function admin_mail_panel(array $o):string
{
    $history=OrderUpdates::history((int)$o['id']);
    $mode=OrderUpdates::mode();
    $label=match($mode){
        'smtp'=>'SMTP configured. Accepted means the email server accepted the message, not guaranteed inbox delivery.',
        'preview'=>'Preview only. No emails will leave the store. Preview events will never be sent automatically.',
        default=>'SMTP configuration incomplete. New emails will wait in the queue.'
    };
    $out='<section class="card mailbox"><h2>Customer updates</h2><p>From <b>'.e(OrderUpdates::FROM).'</b> · To '.e($o['email']).'</p><p class="'.($mode==='smtp'?'notice':'warning').'">'.e($label).'</p>';
    if(!$history)$out.='<p>No status emails recorded for this order yet.</p>';
    foreach($history as $row){
        $out.='<details><summary>'.e($row['headline']).' '.badge($row['mail_state']).'<small>'.e(display_datetime($row['created_at'])).'</small></summary><p>To '.e($row['recipient']).' · '.(int)$row['attempts'].' attempt(s) · '.e($row['result_note']??'').'</p><pre>'.e(OrderUpdates::message($row+['public_ref'=>$o['public_ref']])).'</pre></details>';
    }
    return $out.'</section>';
}

function admin_order_controls(array $order,array $open):string
{
    $oid=(int)$order['id'];
    $_SESSION['order_form'][$oid]=bin2hex(random_bytes(20));
    if(count($_SESSION['order_form'])>40)$_SESSION['order_form']=array_slice($_SESSION['order_form'],-40,null,true);
    $hidden=csrf_field().'<input type="hidden" name="submit_key" value="'.e($_SESSION['order_form'][$oid]).'">';
    $actions=admin_order_actions($order);
    $shipment=store_query('SELECT courier,tracking_ref FROM shipments WHERE order_id=? ORDER BY id DESC LIMIT 1',[$oid])->fetch();
    ob_start(); ?>
    <div class="order-controls"><section class="card">
    <h2>Order actions</h2>
    <?php if($shipment): ?><p><?=e($shipment['courier'])?> · <?=e($shipment['tracking_ref'])?></p><?php endif ?>
    <?php if(!$actions): ?><p>No changes available for this order.</p><?php endif ?>
    <?php foreach($actions as $action=>$title): if(in_array($action,['return','refund'],true))continue; ?>
        <form method="post" data-once><?=$hidden?><input type="hidden" name="action" value="<?=$action?>">
        <?php if($action==='ship'): ?>
        <label>Courier<input required name="courier" maxlength="120"></label>
        <label>Tracking reference<input required name="tracking_ref" maxlength="120"></label>
        <?php elseif($action==='resolve'): ?><label>Internal resolution note<input required name="note" maxlength="220"></label>
        <?php elseif(in_array($action,['cancel','rto'],true)): ?>
        <label>Internal reason<input required name="reason" maxlength="255"></label>
        <?php endif ?>
        <label><input type="checkbox" required> Confirm “<?=e($title)?>” for <?=e($order['public_ref'])?></label>
        <button class="<?=in_array($action,['cancel','rto'],true)?'danger':''?>"><?=e($title)?></button></form>
    <?php endforeach ?>
    </section>
    <section class="card"><h2>Returns &amp; refunds</h2>
    <?php if(!isset($actions['return']) && !isset($actions['refund']) && !$open): ?><p>No eligible items or payments.</p><?php endif ?>
    <?php foreach($open as $rr): ?>
    <form method="post" data-once><?=$hidden?><input type="hidden" name="action" value="resolve_return"><input type="hidden" name="return_id" value="<?=(int)$rr['id']?>">
    <b><?=e($rr['sku'])?> × <?=(int)$rr['quantity']?></b><p><?=e($rr['reason']??'')?></p>
    <label>Return decision<select name="decision" required><option value="">Select decision</option><option value="accept">Received and accepted</option><option value="reject">Declined</option></select></label>
    <label><input type="checkbox" name="restock"> Restock after inspection</label><button>Resolve return</button></form>
    <?php endforeach ?>
    <?php if(isset($actions['return'])): ?>
    <form method="post" data-once><?=$hidden?><input type="hidden" name="action" value="return">
    <label>Order item<select name="order_line_id" required><option value="">Select item</option>
    <?php foreach($order['lines'] as $line): if($line['quantity']<=$line['quantity_returned'])continue; ?>
    <option value="<?=(int)$line['id']?>"><?=e($line['sku'])?> · <?=(int)$line['quantity_returned']?> of <?=(int)$line['quantity']?> returned</option>
    <?php endforeach ?></select></label>
    <label>Quantity<input name="quantity" type="number" min="1" required value="1"></label>
    <label>Action<select name="return_mode"><option value="requested">Request review</option><option value="received">Item received and accepted</option></select></label>
    <label>Reason<input name="reason" maxlength="255" required></label>
    <label><input type="checkbox" name="restock"> Restock accepted item after inspection</label><button>Record return</button></form>
    <?php endif ?>
    <?php if(isset($actions['refund'])): ?>
    <form method="post" data-once><?=$hidden?><input type="hidden" name="action" value="refund">
    <p>Only record refunds already issued. This does not move money.</p>
    <label>Refund amount in rupees<input type="number" min="0.01" step="0.01" required name="amount"></label>
    <label>Unique refund reference<input required name="provider_refund_id" maxlength="120"></label>
    <label>Reason<input required name="reason" maxlength="255"></label><button>Record issued refund</button></form>
    <?php endif ?>
    </section></div>
    <h2>Payment attempts</h2>
    <div class="tablewrap"><table><tr><th>Provider order</th><th>Payment</th><th>Status</th><th>Amount</th></tr>
    <?php foreach(store_query('SELECT * FROM payment_attempts WHERE order_id=? ORDER BY id DESC',[$oid]) as $a): ?>
    <tr><td><?=e($a['provider_order_id'])?></td><td><?=e($a['provider_payment_id']??'')?></td><td><?=badge($a['status'])?></td><td><?=money((int)$a['amount_paise'])?></td></tr>
    <?php endforeach ?></table></div>
    <?php return ob_get_clean();
}
