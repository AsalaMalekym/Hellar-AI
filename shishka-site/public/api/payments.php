<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }
function methods() {
    $enabled=setting('SHISHKA_PAYMENTS_LIVE')==='1';
    $cards=array_values(array_intersect(['RUB','EUR','USD','GBP'],array_map('trim',explode(',',strtoupper((string)setting('CLOUDPAYMENTS_CURRENCIES','RUB'))))));
    $tk=(string)setting('TBANK_TERMINAL');
    return [
        'yoo'=>['active'=>(bool)($enabled && setting('YOOKASSA_SHOP_ID') && setting('YOOKASSA_SECRET') && strpos(setting('YOOKASSA_SECRET'),'test_')!==0),'currencies'=>['RUB']],
        'tbank'=>['active'=>(bool)($enabled && $tk && stripos($tk,'demo')===false && setting('TBANK_PASSWORD')),'currencies'=>['RUB']],
        'cloud'=>['active'=>(bool)($enabled && setting('CLOUDPAYMENTS_ID') && setting('CLOUDPAYMENTS_SECRET') && $cards),'currencies'=>$cards]
    ];
}
function remoteJson($url,$payload,$auth=null,$headers=[]) {
    $obj=json_decode(httpRequest($url,$payload,array_merge(['Content-Type: application/json'],$headers),$auth),true);
    if (!is_array($obj)) reject('service',503);
    return $obj;
}
function tbank($method,$p) {
    $p['TerminalKey']=setting('TBANK_TERMINAL');
    $signed=$p; $signed['Password']=setting('TBANK_PASSWORD'); ksort($signed,SORT_STRING);
    $p['Token']=hash('sha256',implode('',array_values($signed)));
    $v=remoteJson('https://securepay.tinkoff.ru/v2/'.$method,$p);
    if (($v['Success']??false)!==true || (string)($v['ErrorCode']??'')!=='0') reject('service',503);
    return $v;
}
function yoo($id=null,$payload=null,$key=null) {
    return remoteJson('https://api.yookassa.ru/v3/payments'.($id?'/'.rawurlencode($id):''),$payload,setting('YOOKASSA_SHOP_ID').':'.setting('YOOKASSA_SECRET'),$key?['Idempotence-Key: '.$key]:[]);
}
function cloud($path,$p,$key=null) {
    $r=remoteJson('https://api.cloudpayments.ru/'.$path,$p,setting('CLOUDPAYMENTS_ID').':'.setting('CLOUDPAYMENTS_SECRET'),$key?['X-Request-ID: '.$key]:[]);
    return ($r['Success']??false)===true ? ($r['Model']??[]) : [];
}
function cents($s) {
    if (!is_scalar($s) || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',(string)$s)) return -1;
    $pieces=explode('.',(string)$s);return (int)$pieces[0]*100+(int)str_pad($pieces[1]??'',2,'0');
}
function checkoutUrl($url) {
    if (!is_string($url) || !filter_var($url,FILTER_VALIDATE_URL) || parse_url($url,PHP_URL_SCHEME)!=='https' || !parse_url($url,PHP_URL_HOST)) reject('service',503);
    return $url;
}
function createLink($o) {
    if ($o['status']!=='pending') return ['id'=>$o['id'],'status'=>$o['status']];
    if ($o['url']) return ['url'=>$o['url'],'id'=>$o['id']];
    $id=$o['id']; $origin='https://shishka.shop'; $back=$origin.'/account.html?payment='.$id.'#wallet';
    $desc='Пополнение баланса в Шишке'; $amount=number_format($o['amount']/100,2,'.','');
    $external=$o['external_id'];
    switch($o['provider']) {
        case 'yoo':
            $r=yoo(null,['amount'=>['value'=>$amount,'currency'=>'RUB'],'capture'=>true,'description'=>$desc,'metadata'=>['order_id'=>$id],'payment_method_data'=>['type'=>'sbp'],'confirmation'=>['type'=>'redirect','return_url'=>$back]],$id);
            if (($r['test']??true)!==false) reject('service',503);
            $external=$r['id']??null; $url=$r['confirmation']['confirmation_url']??null; break;
        case 'tbank':
            if (!$external) {
                $r=tbank('Init',['OrderId'=>$id,'Amount'=>(int)$o['amount'],'Description'=>$desc,'PayType'=>'O','NotificationURL'=>$origin.'/api/index.php?action=notice-tbank','SuccessURL'=>$back,'FailURL'=>$back]);
                $external=(string)($r['PaymentId']??'');
                if (!$external) reject('service',503);
                query('UPDATE orders SET external_id=? WHERE id=? AND external_id IS NULL',[$external,$id]);
            }
            $r=tbank('GetQr',['PaymentId'=>(string)$external,'DataType'=>'PAYLOAD','PaymentMethod'=>'SBP']);
            $url=$r['Data']??null;break;
        default:
            $r=cloud('orders/create',['Amount'=>(float)$amount,'Currency'=>$o['currency'],'Description'=>$desc,'InvoiceId'=>$id,'AccountId'=>$o['owner'],'SendEmail'=>false,'RequireConfirmation'=>false,'SuccessRedirectUrl'=>$back,'FailRedirectUrl'=>$back],$id);
            $external=$r['Id']??null; $url=$r['Url']??null;
    }
    $url=checkoutUrl($url); if (!$external) reject('service',503);
    query('UPDATE orders SET external_id=?,url=? WHERE id=?',[(string)$external,$url,$id]);
    return ['url'=>$url,'id'=>$id];
}
function newOrder($u,$p) {
    $id=value($p,'id',36); $method=value($p,'provider'); $cc=value($p,'currency',3); $minor=cents($p['amount']??'');
    if (!preg_match('/^[0-9a-f]{32}$/D',$id) || $minor<=0) reject('invalid');
    $m=methods()[$method]??null;
    if (!$m || !$m['active'] || !in_array($cc,$m['currencies'],true)) reject('service',503);
    $o=one('SELECT * FROM orders WHERE id=?',[$id]);
    if (!$o) {
        $fx=rates();
        if (!isset($fx['rates'][$cc]) || ($cc!=='RUB' && ($fx['date']!==($p['rateDate']??null) || time()-strtotime($fx['date'].' UTC')>7*86400))) reject('rates',409);
        $credit=(int)round($minor*$fx['rates'][$cc]);
        if ($credit<1000 || $credit>10000000) reject('invalid');
        limitAttempts('order-'.$u['id'],12,300);
        query('INSERT OR IGNORE INTO orders(id,owner,provider,currency,amount,credit,created) VALUES(?,?,?,?,?,?,?)',[$id,$u['id'],$method,$cc,$minor,$credit,time()]);
        $o=one('SELECT * FROM orders WHERE id=?',[$id]);
    }
    if ($o['owner']!==$u['id'] || $o['provider']!==$method || $o['currency']!==$cc || (int)$o['amount']!==$minor) reject('invalid',409);
    return createLink($o);
}
function refreshOrder($o) {
    if (!$o || $o['status']!=='pending') return;
    $m=methods()[$o['provider']]; if (!$m['active']) return;
    $paid=false; $cancel=false; $ext=$o['external_id'];
    if ($o['provider']==='yoo' && $ext) {
        $r=yoo($ext);
        if (($r['id']??'')!==$ext || ($r['test']??true)!==false || (string)($r['recipient']['account_id']??'')!==(string)setting('YOOKASSA_SHOP_ID') || ($r['metadata']['order_id']??'')!==$o['id'] || cents($r['amount']['value']??'')!==(int)$o['amount'] || ($r['amount']['currency']??'')!==$o['currency']) return;
        $paid=($r['status']??'')==='succeeded' && ($r['paid']??false)===true && ($r['payment_method']['type']??'')==='sbp';
        $cancel=($r['status']??'')==='canceled';
    } elseif ($o['provider']==='tbank' && $ext) {
        $r=tbank('GetState',['PaymentId'=>$ext]);
        if ((string)($r['PaymentId']??'')!==$ext || ($r['TerminalKey']??'')!==setting('TBANK_TERMINAL') || ($r['OrderId']??'')!==$o['id'] || (int)($r['Amount']??0)!==(int)$o['amount'] || $o['currency']!=='RUB') return;
        $paid=$r['Status']==='CONFIRMED'; $cancel=in_array($r['Status'],['CANCELED','REJECTED','DEADLINE_EXPIRED'],true);
    } elseif ($o['provider']==='cloud') {
        $r=cloud('v2/payments/find',['InvoiceId'=>$o['id']]); if (!$r) return;
        if (($r['TestMode']??true)!==false || (string)($r['Type']??'')!=='0' || ($r['Refunded']??false) || ($r['InvoiceId']??'')!==$o['id'] || ($r['AccountId']??'')!==$o['owner'] || ($r['Currency']??'')!==$o['currency'] || cents($r['Amount']??'')!==(int)$o['amount']) return;
        $paid=$r['Status']==='Completed';
    }
    if ($paid || $cancel) query("UPDATE orders SET status=? WHERE id=? AND status='pending'",[$paid?'paid':'canceled',$o['id']]);
}
function webhook($action,$raw) {
    if ($_SERVER['REQUEST_METHOD']!=='POST') reject('invalid',405);
    $j=json_decode($raw,true)?:[]; $o=null;
    if ($action==='notice-yoo') {
        if (($j['type']??'')==='notification' && isset($j['object']['id'],$j['object']['metadata']['order_id'])) {
            $o=one("SELECT * FROM orders WHERE id=? AND provider='yoo'",[$j['object']['metadata']['order_id']]);
            if ($o && ($o['external_id']??'')!==$j['object']['id']) $o=null;
        }
    } elseif ($action==='notice-tbank') {
        $sig=$j['Token']??''; unset($j['Token']); $data=array_filter($j,'is_scalar'); $data['Password']=setting('TBANK_PASSWORD'); ksort($data);
        $signed=implode('',array_map(function($v){ return is_bool($v)?($v?'true':'false'):(string)$v; },$data));
        if (!$data['Password'] || !is_string($sig) || !hash_equals(hash('sha256',$signed),$sig)) reject('denied',403);
        $o=one("SELECT * FROM orders WHERE id=? AND provider='tbank'",[$j['OrderId']??'']);
    } elseif ($action==='notice-cloud') {
        $secret=setting('CLOUDPAYMENTS_SECRET');
        if (!$secret || !hash_equals(base64_encode(hash_hmac('sha256',$raw,$secret,true)),(string)($_SERVER['HTTP_CONTENT_HMAC']??''))) reject('denied',403);
        parse_str($raw,$form); $p=$j?:$form;
        $o=one("SELECT * FROM orders WHERE id=? AND provider='cloud'",[$p['InvoiceId']??'']);
    } else reject('invalid',404);
    refreshOrder($o);
    if ($action==='notice-tbank') { header('Content-Type: text/plain'); echo 'OK'; exit; }
    result($action==='notice-cloud'?['code'=>0]:['ok'=>true]);
}
