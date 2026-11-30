<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }

function enteredSite() {
    return (int)($_SESSION['enteredUntil']??0)>time();
}
function captchaPurpose($p) {
    $purpose=value($p,'purpose',20);
    if(!in_array($purpose,['entry','request-code','login','request-reset'],true))reject('invalid');
    if($purpose!=='entry' && !enteredSite())reject('entry',403);
    return $purpose;
}
function issueCaptcha($p) {
    $action=captchaPurpose($p);
    limitAttempts('captcha',75,900);
    $now=time();
    $tickets=array_filter($_SESSION['captcha']??[],static function($ticket)use($now){return $ticket['expires']>$now;});
    // Keep independent in-flight submissions from several tabs, with bounded session storage.
    $tickets=array_slice($tickets,-5,null,true);
    $salt=bin2hex(random_bytes(16));
    $max=48000;
    $digest=hash('sha256',$salt.':'.random_int(0,$max));
    $tickets[$salt]=['purpose'=>$action,'expires'=>$now+180,'digest'=>$digest];
    $_SESSION['captcha']=$tickets;
    return ['salt'=>$salt,'digest'=>$digest,'max'=>$max];
}
function verifyCaptcha($action,$p){
    $proof=$p['captcha']??null;
    if(!is_array($proof)||!is_string($proof['salt']??null)||!is_int($proof['number']??null))reject('captcha',422);
    $salt=$proof['salt'];$number=$proof['number'];
    if(strlen($salt)!==32||$number<0||$number>48000)reject('captcha',422);
    $ticket=$_SESSION['captcha'][$salt]??null;
    unset($_SESSION['captcha'][$salt]);
    if(!$ticket||$ticket['expires']<=time()||$ticket['purpose']!==$action||!hash_equals($ticket['digest'],hash('sha256',$salt.':'.$number)))reject('captcha',422);
}

function confirmCaptcha($p){
    $purpose=captchaPurpose($p);
    verifyCaptcha($purpose,$p);
    if($purpose==='entry'){
        $_SESSION['enteredUntil']=time()+86400;
        return ['entered'=>true];
    }
    $now=time();$ttl=300;
    $passes=array_filter($_SESSION['captchaPasses']??[],static function($v)use($now){return $v['expires']>$now;});
    $passes=array_slice($passes,-7,null,true);
    $pass=bin2hex(random_bytes(24));
    $passes[$pass]=['purpose'=>$purpose,'expires'=>$now+$ttl];
    $_SESSION['captchaPasses']=$passes;
    return ['pass'=>$pass,'expiresIn'=>$ttl];
}
function consumeCaptchaPass($action,$p){
    $pass=$p['captchaPass']??null;
    if(!is_string($pass)||strlen($pass)!==48)reject('captcha',422);
    $saved=$_SESSION['captchaPasses'][$pass]??null;
    unset($_SESSION['captchaPasses'][$pass]);
    if(!$saved||$saved['purpose']!==$action||$saved['expires']<=time())reject('captcha',422);
}
