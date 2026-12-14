<?php
declare(strict_types=1);

require_once __DIR__.'/storefront.php';

function quote_html(array $quote): string
{
    $h='<table><tr><th>Item</th><th>Qty</th><th>Amount</th></tr>';
    foreach($quote['lines'] as $l){$v=$l['variant'];$h.='<tr><td>'.e($v['product_title']).'<br><span class="muted small">'.e($v['option_value']).' · '.e($v['sku']).'</span></td><td>'.(int)$l['quantity'].'</td><td>'.money((int)$l['line_subtotal']).'</td></tr>';}
    $h.='<tr><td colspan="2">Merchandise</td><td>'.money((int)$quote['subtotal']).'</td></tr>';
    if($quote['discount']>0)$h.='<tr><td colspan="2">Creator code discount</td><td>-'.money((int)$quote['discount']).'</td></tr>';
    $h.='<tr><td colspan="2">Shipping</td><td>'.money((int)$quote['shipping']).'</td></tr><tr><th colspan="2">Total payable</th><th>'.money((int)$quote['total']).'</th></tr></table>';
    return '<div class="tablewrap">'.$h.'</div>';
}

function order_lines_html(array $order,bool $showCustomer=false): string
{
    $h='';
    if($showCustomer)$h.='<p><b>'.e($order['customer_name']).'</b><br>'.e($order['address_line1']).' '.e($order['address_line2']).'<br>'.e($order['city']).', '.e($order['state']).' '.e($order['pincode']).'<br>'.e($order['email']).' · '.e($order['phone']).'</p>';
    $h.='<div class="tablewrap"><table><tr><th>SKU</th><th>Item</th><th>Qty</th><th>Line</th></tr>';
    foreach($order['lines'] as $l){$opts=json_decode((string)$l['options_json'],true)?:[];$h.='<tr><td>'.e($l['sku']).'</td><td>'.e($l['title']).'<br><span class="muted small">'.e(implode(': ',array_map(fn($k,$v)=>$k.' '.$v,array_keys($opts),$opts))).'</span></td><td>'.(int)$l['quantity'].'</td><td>'.money((int)$l['line_subtotal_paise']).'</td></tr>';}
    $h.='<tr><td colspan="3">Subtotal</td><td>'.money((int)$order['subtotal_paise']).'</td></tr><tr><td colspan="3">Discount</td><td>-'.money((int)$order['discount_paise']).'</td></tr><tr><td colspan="3">Shipping</td><td>'.money((int)$order['shipping_paise']).'</td></tr><tr><th colspan="3">Total</th><th>'.money((int)$order['total_paise']).'</th></tr></table></div>';
    return $h;
}

function badge(string $status): string
{
    $class=str_contains($status,'exception')||str_contains($status,'fail')||str_contains($status,'cancel')?'bad':(in_array($status,['captured','delivered','paid','confirmed','payable'],true)?'ok':'warn');
    return '<span class="badge '.$class.'">'.e(str_replace('_',' ',$status)).'</span>';
}

function masked_order_ref(array $order): string
{
    return 'VYR•••'.substr((string)$order['public_ref'],-6);
}

function option_text(string $json): string
{
    $opts=json_decode($json,true)?:[];return implode(', ',array_map(fn($k,$v)=>$k.': '.$v,array_keys($opts),$opts));
}
