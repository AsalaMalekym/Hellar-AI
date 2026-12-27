<?php
declare(strict_types=1);
define('SHISHKA_API',true);
ini_set('display_errors','0');
header('Cache-Control: no-store');
require __DIR__.'/core.php';
require __DIR__.'/stock.php';
require __DIR__.'/registration.php';
require __DIR__.'/recovery.php';
require __DIR__.'/visit-tools.php';
require __DIR__.'/bookings.php';
require __DIR__.'/seating.php';
require __DIR__.'/visit-notifications.php';
try{
    $auth=stockReadFile('dispatch');
    $nonce=$_SERVER['HTTP_X_SHISHKA_TICK']??'';
    if($_SERVER['REQUEST_METHOD']!=='POST'||!is_string($nonce)||strlen($nonce)!==64||empty($auth['digest'])||($auth['expires']??0)<time()
        ||!hash_equals($auth['digest'],hash('sha256',$nonce))){http_response_code(404);exit;}
    $lock=fopen(privateDir().'/notifications.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB)){http_response_code(409);exit;}
    $row=one("SELECT v FROM venue_settings WHERE k='last_tick'");
    if(($row['v']??'')!==$auth['digest']){
        // Observe the staff channel even if there are no bookings. Do not let
        // an unrelated retail, webhook, reminder or mail failure skip this queue.
        $telegram='module_missing';
        if(function_exists('deliverBookingTelegram'))deliverBookingTelegram('sendBookingTelegram',$telegram,true);
        header('X-Shishka-Booking-Telegram: '.$telegram);
        try{
            require_once __DIR__.'/retail.php';
            retailApply();
        }catch(Throwable $e){error_log('Retail import unavailable');}
        try{
            if(is_file(__DIR__.'/tg-config.php')){
                require_once __DIR__.'/tg-config.php';
                installGuestBot();
            }
        }catch(Throwable $e){error_log('Guest bot setup deferred');}
        updateStockAlerts();$result=dispatchReminders();
        $offered=dispatchWaitlist();
        $mail=deliverBookingMail();
        if($telegram!=='ok'||$mail===false||$result['errors']||$offered['errors']){http_response_code(503);exit;}
        query("INSERT INTO venue_settings VALUES('last_tick',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v",[$auth['digest']]);
    }
    http_response_code(204);
}catch(Throwable $e){error_log('Shishka notification job: '.get_class($e));http_response_code(503);}
