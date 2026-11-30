<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

function venueText($lang,$text){
    static $words;
    if($lang==='ru')return $text;
    if($words===null)$words=json_decode(file_get_contents(__DIR__.'/../booking-languages.json'),true);
    return $words[$lang][$text]??$text;
}
function requestPasswordReset($p){
    $email=emailAddress($p);
    limitAttempts('reset-ip',8,900);
    $now=time();$token=bin2hex(random_bytes(32));$digest=hash('sha256',$token);
    $recipient=hash('sha256','reset:'.$email);
    $user=transaction(function()use($email,$now,$digest,$recipient){
        query('DELETE FROM password_resets WHERE expires<=?',[$now]);
        query('DELETE FROM verification_sends WHERE sent<=?',[$now-600]);
        $recent=one('SELECT MAX(sent) AS latest,COUNT(*) AS total FROM verification_sends WHERE recipient=?',[$recipient]);
        if((int)$recent['latest']>$now-60 || (int)$recent['total']>=3)return null;
        query('INSERT INTO verification_sends VALUES(?,?,?)',[$digest,$recipient,$now]);
        $user=one('SELECT id,lang FROM users WHERE login=?',[$email]);
        if($user)query('INSERT INTO password_resets VALUES(?,?,?)',[$digest,$user['id'],$now+900]);
        return $user;
    });
    // Send after responding on FPM. The public response is the same for every address.
    if($user)register_shutdown_function(static function()use($email,$user,$token,$digest){
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
        try{
            $lang=$user['lang'];$subject=venueText($lang,'Восстановление пароля').' · Шишка';
            $body=venueText($lang,'Ссылка для смены пароля действует 15 минут. Если вы её не запрашивали, просто пропустите письмо.');
            sendVenueMail($email,$subject,$body."\n\nhttps://shishka.shop/account.html#reset=".$token);
        }catch(Throwable $e){query('DELETE FROM password_resets WHERE token=?',[$digest]);error_log('Shishka recovery mail unavailable');}
    });
    return ['ok'=>true];
}
function finishPasswordReset($p){
    limitAttempts('finish-reset',20,900);
    $token=value($p,'token',64);$password=$p['password']??null;
    if(!preg_match('/^[a-f0-9]{64}$/D',$token))reject('reset-link',400);
    if(!is_string($password)||strlen($password)>72||strpos($password,chr(0))!==false||preg_match_all('/./us',$password)<10)reject('invalid');
    $digest=hash('sha256',$token);
    return transaction(function()use($digest,$password){
        $r=one('SELECT owner FROM password_resets WHERE token=? AND expires>?',[$digest,time()]);
        if(!$r)reject('reset-link',400);
        $uid=$r['owner'];
        query('UPDATE users SET hash=? WHERE id=?',[password_hash($password,PASSWORD_DEFAULT),$uid]);
        query('INSERT INTO password_versions VALUES(?,1) ON CONFLICT(owner) DO UPDATE SET version=version+1',[$uid]);
        query('DELETE FROM password_resets WHERE owner=?',[$uid]);
        return ['ok'=>true];
    });
}
