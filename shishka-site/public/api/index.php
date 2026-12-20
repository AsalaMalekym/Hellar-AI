<?php
declare(strict_types=1);
define('SHISHKA_API',true);
ini_set('display_errors','0');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
require __DIR__.'/core.php';
require __DIR__.'/captcha.php';
require_once __DIR__.'/traffic.php';
require __DIR__.'/registration.php';
require __DIR__.'/recovery.php';
require __DIR__.'/bookings.php';
require __DIR__.'/visit-tools.php';
require __DIR__.'/seating.php';
try {
    $action=$_GET['action']??'state';
    if (!is_string($action)) reject('invalid');
    $https=!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS'])!=='off';
    if (!$https && ($_SERVER['SERVER_PORT']??null)!=443) reject('https',426);
    $method=$_SERVER['REQUEST_METHOD'];
    if ((int)($_SERVER['CONTENT_LENGTH']??0)>20000) reject('invalid',413);
    $raw=(string)file_get_contents('php://input',false,null,0,20001);
    if (strlen($raw)>20000) reject('invalid',413);
    // No guest session, source credentials or admin data needed for an open menu.
    if ($method==='GET' && $action==='retail-menu') {
        require_once __DIR__.'/retail.php';
        $items=retailPublic($asOf);
        result(['at'=>$asOf,'now'=>time(),'items'=>$items]);
    }
    sessionOpen();
    $p=[];
    if ($method==='POST') {
        if (!hash_equals($_SESSION['csrf'],(string)($_SERVER['HTTP_X_CSRF_TOKEN']??''))) reject('csrf',403);
        $p=json_decode($raw,true); if (!is_array($p)) reject('invalid');
    } elseif ($method!=='GET') reject('invalid',405);
    if ($method==='POST' && $action==='captcha') result(issueCaptcha($p));
    if ($method==='POST' && $action==='captcha-confirm') result(confirmCaptcha($p));
    if ($method==='GET' && $action==='assortment') {
        session_write_close();
        require_once __DIR__.'/stock.php';
        result(guestAssortment(stockReadFile('snapshot'),stockReadFile('problem'),time()));
    }
    if ($method==='GET' && $action==='rates') result(rates());
    if ($method==='GET' && $action==='table-preview') {
        session_write_close();
        result(['preview'=>tablePreview(venueNow())]);
    }
    $u=currentUser(false);
    if($method==='POST' && $action==='traffic')result(trafficEvent($p,$u));
    if(in_array($action,['analytics','metrika'],true)){
        if(!$u || !(int)$u['admin'])reject('denied',403);
        if($action==='analytics' && $method==='GET')result(trafficReport($_GET['days']??'7'));
        if($action==='metrika' && $method==='POST')result(trafficSetCounter($p));
        reject('invalid',405);
    }
    if ($method==='GET' && $action==='state') result(['user'=>$u,'csrf'=>$_SESSION['csrf']]);
    if ($method==='POST' && in_array($action,['login','request-code','request-reset'],true))consumeCaptchaPass($action,$p);
    if ($method==='POST' && $action==='request-reset')result(requestPasswordReset($p));
    if ($method==='POST' && $action==='reset-password')result(finishPasswordReset($p));
    if ($method==='POST' && $action==='request-code') result(startRegistration($p));
    if ($method==='POST' && in_array($action,['login','register'],true)) {
        limitAttempts($action,$action==='register'?12:40,900);
        if ($action==='register') {
            $uid=registerAccount($p);$version=0;
        } else {
            $login=emailAddress($p); $password=$p['password']??null;
            if (!is_string($password) || strlen($password)>72 || strpos($password,chr(0))!==false) reject('invalid');
            $record=one('SELECT u.id,u.hash,coalesce(v.version,0) AS version FROM users u LEFT JOIN password_versions v ON v.owner=u.id WHERE u.login=?',[$login]);
            $ok=password_verify($password,$record['hash']??'$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
            if (!$record || !$ok) reject('credentials',401);
            $uid=$record['id'];$version=(int)$record['version'];
        }
        session_regenerate_id(true); unset($_SESSION['captcha'],$_SESSION['captchaPasses']); $_SESSION['uid']=$uid; $_SESSION['passwordVersion']=$version; $_SESSION['csrf']=bin2hex(random_bytes(24));
        $signedIn=currentUser();
        if((int)$signedIn['admin']===1)trafficExcludeAdmin();
        result(['user'=>$signedIn,'csrf'=>$_SESSION['csrf']]);
    }
    if ($method==='GET' && $action==='floor') result(floorAvailability($_GET,$u));
    if($method==='GET' && $action==='hours')result(hoursInfo());
    if($method==='GET' && $action==='suggestions')result(suggestPlaces($_GET));
    if (!$u) reject('login',401);
    if($action==='retail-refresh'){
        if(!(int)$u['admin'])reject('denied',403);
        if($method!=='POST')reject('invalid',405);
        limitAttempts('retail-refresh',4,60);
        require_once __DIR__.'/retail.php';
        retailApply();
        result(retailAdmin());
    }
    if($action==='waitlist' && $method==='POST')result(joinWaitlist($p,$u));
    if($action==='leave-waitlist' && $method==='POST'){
        query('DELETE FROM waitlist WHERE id=? AND owner=?',[value($p,'id',32),$u['id']]);
        result(['ok'=>true]);
    }
    if($action==='walk-in'){
        if(!(int)$u['admin'])reject('denied',403);
        result($method==='GET'?walkInAvailability(venueNow()):seatWalkIn($p));
    }
    if(in_array($action,['stock-alerts','stock-read'],true)){
        if(!(int)$u['admin'])reject('denied',403);
        require __DIR__.'/visit-notifications.php';
        if($action==='stock-read' && $method==='POST'){
            $key=value($p,'key',64);
            query('INSERT INTO stock_alert_reads(owner,item_key,created) SELECT ?,item_key,created FROM stock_alerts WHERE item_key=? AND created=CAST(? AS INTEGER) ON CONFLICT(owner,item_key) DO UPDATE SET created=excluded.created',[$u['id'],$key,$p['created']??0]);result(['ok'=>true]);
        }
        if($action==='stock-alerts' && $method==='GET')result(stockNotices($u));
        reject('invalid',405);
    }
    if($method==='POST' && in_array($action,['visit-status','opening-hours'],true)){
        if(!(int)$u['admin'])reject('denied',403);
        result($action==='visit-status'?changeVisitStatus($p):saveHours($p));
    }
    if($method==='POST' && $action==='confirm-visit'){
        $id=value($p,'id',40);
        $own=one("SELECT b.id FROM bookings b JOIN booking_details d ON d.booking_id=b.id LEFT JOIN visit_state s ON s.booking=b.id WHERE b.id=? AND d.owner=? AND b.start_at>? AND coalesce(s.status,'booked')='booked'",[$id,$u['id'],venueNow()->format('Y-m-d H:i')]);
        if(!$own)reject('missing',404);
        query('INSERT INTO visit_state(booking,confirmed) VALUES(?,1) ON CONFLICT(booking) DO UPDATE SET confirmed=1',[$id]);result(['ok'=>true]);
    }
    if (($action==='stock' && $method==='GET') || ($action==='stock-minimum' && $method==='POST')) {
        if (!(int)$u['admin']) reject('denied',403);
        require __DIR__.'/stock.php';
        if($action==='stock-minimum'){
            $saved=saveStockMinimum($p);require __DIR__.'/visit-notifications.php';updateStockAlerts();result($saved);
        }
        $stock=stockStatus();
        try{
            require_once __DIR__.'/retail.php';
            $stock['retail']=retailAdmin();
        }catch(Throwable $e){$stock['retail']=['code'=>'offline'];}
        result($stock);
    }
    if ($method==='POST' && $action==='reserve') result(saveBooking($p,$u));
    if ($method==='GET' && $action==='my-visits') result(myVisits($u));
    if ($method==='POST' && $action==='cancel-visit') {
        $id=value($p,'id',40);
        removeBooking($id,$u['id']);
        result(['ok'=>true]);
    }
    if ($method==='POST' && $action==='logout') { $_SESSION=[]; session_regenerate_id(true); $_SESSION=['csrf'=>bin2hex(random_bytes(24))]; result(['ok'=>true]); }
    if ($method==='POST' && $action==='profile') {
        $name=value($p,'name',120); if ($name==='') reject('invalid');
        query('UPDATE users SET name=? WHERE id=?',[$name,$u['id']]); result(['user'=>currentUser()]);
    }
    if ($method==='POST' && $action==='preferences') {
        query('UPDATE users SET theme=?,lang=?,currency=? WHERE id=?',array_merge(preferences($p),[$u['id']])); result(['user'=>currentUser()]);
    }
    if ($method==='POST' && $action==='owner') {
        limitAttempts('owner',12,900);
        $invite=require __DIR__.'/invite.php';
        $hash=hash('sha256',value($p,'token',100));
        if (!hash_equals($invite['digest'],$hash)||time()>$invite['expires']) reject('denied',403);
        transaction(function() use($hash,$u) {
            $r=query('INSERT OR IGNORE INTO claims VALUES(?,?)',[$hash,$u['id']]);
            if (!$r->rowCount() && one('SELECT owner FROM claims WHERE code=?',[$hash])['owner']!==$u['id']) reject('denied',403);
            query('UPDATE users SET admin=1 WHERE id=?',[$u['id']]);
        });
        trafficExcludeAdmin();
        result(['user'=>currentUser()]);
    }
    if (in_array($action,['bookings','book','delete'],true)) {
        if (!(int)$u['admin']) reject('denied',403);
        if ($action==='bookings' && $method==='GET') {
            $d=parseDate(value($_GET,'date',10));
            $list=bookingRows($d->format('Y-m-d').' 00:00',$d->modify('+1 day')->format('Y-m-d').' 00:00');
            result(['bookings'=>$list]);
        }
        if ($action==='book' && $method==='POST') result(saveBooking($p));
        if ($action==='delete' && $method==='POST') { removeBooking(value($p,'id',40)); result(['ok'=>true]); }
    }
    reject('invalid',404);
} catch (ApiException $e) { result(['error'=>$e->getMessage()],$e->getCode()); }
catch (Throwable $e) { error_log('Shishka account: '.get_class($e).' at '.basename($e->getFile()).'#'.$e->getLine()); result(['error'=>'offline'],503); }
