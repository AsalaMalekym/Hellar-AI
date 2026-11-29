<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }

function issueCaptcha($p) {
    $action=value($p,'purpose',20);
    if(!in_array($action,['login','request-code'],true))reject('invalid');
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
