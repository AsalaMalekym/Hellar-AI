<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }
function emailAddress($p) {
    $email=strtolower(value($p,'email',254));
    if (!filter_var($email,FILTER_VALIDATE_EMAIL)) reject('invalid');
    return $email;
}
function sendRegistrationCode($email,$code,$lang) {
    $dict=in_array($lang,languages(),true) && $lang!=='ru' ? json_decode((string)file_get_contents(__DIR__.'/../locales/account-'.$lang.'.json'),true) : [];
    $subject='Код для регистрации в «Шишке»'; $info='Код действует 10 минут. Если вы не запрашивали его, просто проигнорируйте письмо.';
    $subject=$dict[$subject]??$subject; $body=$code."\n\n".($dict[$info]??$info)."\n\nshishka.shop";
    sendVenueMail($email,$subject,$body);
}
function sendVenueMail($email,$subject,$body) {
    $from=(string)setting('SHISHKA_MAIL_FROM','no-reply@shishka.shop');
    if (!filter_var($from,FILTER_VALIDATE_EMAIL)) reject('mail',503);
    $key=setting('SHISHKA_RESEND_KEY');
    if ($key) {
        try {
            $response=remoteJson('https://api.resend.com/emails',['from'=>'Shishka <'.$from.'>','to'=>[$email],'subject'=>$subject,'text'=>$body],null,['Authorization: Bearer '.$key]);
            if (!empty($response['id'])) return;
        } catch (Throwable $e) {}
        reject('mail',503);
    }
    $headers=['From'=>'Shishka <'.$from.'>','MIME-Version'=>'1.0','Content-Type'=>'text/plain; charset=UTF-8','Content-Transfer-Encoding'=>'base64'];
    if (!function_exists('mail') || !mail($email,'=?UTF-8?B?'.base64_encode($subject).'?=',chunk_split(base64_encode($body)),$headers)) reject('mail',503);
}
function startRegistration($p) {
    $email=emailAddress($p); $lang=value($p,'lang',10);
    limitAttempts('mail-ip',12,900);
    $id=bin2hex(random_bytes(16)); $code=(string)random_int(100000,999999); $now=time();
    transaction(function() use($email,$id,$code,$now){
        query('DELETE FROM verification WHERE expires<?',[$now]);
        $recent=one('SELECT max(sent) AS sent,count(*) AS total FROM verification WHERE email=?',[$email]);
        if ((int)$recent['sent']>$now-60 || (int)$recent['total']>=5) reject('limit',429);
        // The delivery window outlives the codes it limits, including superseded and consumed codes.
        $recipient=hash('sha256',$email);
        query('DELETE FROM verification_sends WHERE sent<=?',[$now-600]);
        $sent=one('SELECT max(sent) AS latest,count(*) AS total FROM verification_sends WHERE recipient=?',[$recipient]);
        if((int)$sent['latest']>$now-60 || (int)$sent['total']>=5)reject('limit',429);
        query('INSERT INTO verification_sends(id,recipient,sent) VALUES(?,?,?)',[$id,$recipient,$now]);
        query('INSERT INTO verification(id,email,hash,expires,sent,tries,session_key) VALUES(?,?,?,?,?,0,?)',[$id,$email,password_hash($code,PASSWORD_DEFAULT),$now+600,$now,hash('sha256',$_SESSION['csrf'])]);
    });
    try { sendRegistrationCode($email,$code,$lang); }
    catch (Throwable $e) {
        transaction(function()use($id){
            query('DELETE FROM verification WHERE id=?',[$id]);
            query('DELETE FROM verification_sends WHERE id=?',[$id]);
        });
        reject('mail',503);
    }
    // A successful resend invalidates older codes for this browser and address.
    query('DELETE FROM verification WHERE email=? AND session_key=? AND id<>? AND sent<=?',[$email,hash('sha256',$_SESSION['csrf']),$id,$now]);
    return ['challenge'=>$id,'expiresIn'=>600,'resendIn'=>60];
}
function registerAccount($p) {
    $email=emailAddress($p); $password=$p['password']??null; $name=value($p,'name',120);
    $id=value($p,'challenge',32); $code=value($p,'code',6);
    if ($name==='' || !is_string($password) || strlen($password)>72 || strpos($password,chr(0))!==false || preg_match_all('/./us',$password)<10 || !preg_match('/^[0-9]{6}$/D',$code)) reject('invalid');
    $pref=preferences($p); $sessionKey=hash('sha256',$_SESSION['csrf']);
    $uid=transaction(function() use($id,$code,$email,$pref,$sessionKey,$password,$name) {
        $r=one('SELECT * FROM verification WHERE id=? AND email=? AND session_key=?',[$id,$email,$sessionKey]);
        if (!$r || (int)$r['expires']<=time() || (int)$r['tries']>=5) return null;
        if (!password_verify($code,$r['hash'])) { query('UPDATE verification SET tries=tries+1 WHERE id=?',[$id]); return null; }
        query('DELETE FROM verification WHERE email=?',[$email]);
        $uid=bin2hex(random_bytes(16));
        $ins=query('INSERT OR IGNORE INTO users(id,login,hash,name,theme,lang,currency) VALUES(?,?,?,?,?,?,?)',array_merge([$uid,$email,password_hash($password,PASSWORD_DEFAULT),$name],$pref));
        return $ins->rowCount()?$uid:'exists';
    });
    if ($uid===null) reject('code',400);
    if ($uid==='exists') reject('exists',409);
    return $uid;
}
