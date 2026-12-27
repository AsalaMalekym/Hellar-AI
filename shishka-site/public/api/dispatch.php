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
    if(($auth['booking_check']??'')==='staff-route-20261227'&&time()<strtotime('2026-12-27 18:00 UTC')){
        $report=checkBookingDeliveryOnce();
        header('X-Shishka-Booking-Telegram: '.$report);
        http_response_code(in_array($report,['verified','verified_migration'],true)?204:503);
        exit;
    }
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

// Temporary, authenticated delivery check. No public URL, destination input or
// guest data. Refuse to retry a message after an unconfirmed send.
function checkBookingDeliveryOnce():string{
    $key='booking_telegram_probe_20261227';
    try{
        $prior=one('SELECT v FROM venue_settings WHERE k=?',[$key]);
        if($prior)return $prior['v']==='delivered'?'verified':'unconfirmed';
        $cfg=bookingTelegramConfig();
        if(!$cfg)return 'configuration_missing';
        $me=telegramRequest($cfg,'getMe');
        if(strtolower($me['username']??'')!=='shishkashopryazanbookingbot' ||
           (string)($me['id']??'')!==explode(':',$cfg['token'])[0])return 'route_mismatch';
        $original=$cfg;
        try{bookingTelegramCheck($cfg);}
        catch(BookingTelegramFailure $e){
            if(!$e->migration)throw $e;
            // Accept only Telegram's upgrade to the *already pinned* destination.
            $cfg['chat']=$e->migration;
            if(!bookingTelegramPinned($cfg))return 'route_mismatch';
            bookingTelegramCheck($cfg);
        }
        if(!bookingTelegramPinned($cfg))return 'route_mismatch';
        $target=['chat_id'=>$cfg['chat']];
        $chat=bookingTelegramCall($cfg,'getChat',$target);
        if(!bookingTelegramPrivateGroup($cfg,$chat)||$chat['type']!=='supergroup'||
           ($chat['title']??'')!=='Шишка | Брони с сайта')return 'not_private';
        if(telegramRequest($cfg,'getChatMemberCount',$target)!==7)return 'members_changed';
        if(bookingTelegramConfig()!==$original)return 'configuration_changed';
        if(!query("INSERT OR IGNORE INTO venue_settings VALUES(?,'attempted')",[$key])->rowCount())return 'unconfirmed';
        if(!sendBookingTelegram($cfg,'Проверка связи с сайтом „Шишка“. Это тест, столик не занят'))return 'unconfirmed';
        if($cfg!==$original){
            $temp=tempnam(privateDir(),'staff-');
            try{
                $json=json_encode($cfg,JSON_THROW_ON_ERROR);
                if(!$temp||dirname($temp)!==privateDir()||!chmod($temp,0600)||
                   file_put_contents($temp,$json)!==strlen($json)||bookingTelegramConfig()!==$original||
                   !rename($temp,bookingTelegramFile())||bookingTelegramConfig()!==$cfg)return 'save_failed';
            }finally{if($temp&&is_file($temp))@unlink($temp);}
        }
        query("UPDATE venue_settings SET v='delivered' WHERE k=?",[$key]);
        return $cfg===$original?'verified':'verified_migration';
    }catch(BookingTelegramFailure $e){return $e->getMessage();}
    catch(Throwable $e){return 'failed';}
}
