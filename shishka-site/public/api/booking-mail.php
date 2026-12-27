<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

// Files are deployed individually. Keep the existing mail path available throughout.
if(is_file(__DIR__.'/booking-telegram.php') && is_file(__DIR__.'/telegram-client.php')){
    try{require_once __DIR__.'/booking-telegram.php';}
    catch(Throwable $e){error_log('Booking Telegram unavailable');}
}

// Only account logins and bot-verified handles belong in staff notifications.
function bookingGuestLogin(array $row):string{
    $login=$row['login']??'';
    if($login==='')return 'Бронь внесена администратором';
    if(preg_match('/^tg:([1-9][0-9]{0,15})$/D',$login,$id)){
        $name=$row['name']??'';
        return preg_match('/^@[A-Za-z0-9_]{1,32}$/D',$name)?'Telegram — '.$name:'Telegram ID '.$id[1];
    }
    return filter_var($login,FILTER_VALIDATE_EMAIL)?'Логин на сайте — '.$login:'Логин не указан';
}

// Called inside the reservation transaction. A rollback also removes the message.
function queueBookingMail($id,$event,$row=null){
    if(!$row)$row=bookingMailDetails($id);
    if(!$row||$row['walk_in'])return;
    $when=DateTimeImmutable::createFromFormat('!Y-m-d H:i',$row['start_at'],new DateTimeZone('Europe/Moscow'));
    $subject=$event.' · Шишка · '.$when->format('d.m в H:i');
    $lines=[$event.' в «Шишке»','Приход — '.$when->format('d.m.Y в H:i').' по Москве','Стол — '.$row['label']];
    if($row['guests'])$lines[]='Гостей — '.$row['guests'];
    if($row['name'] && filter_var($row['login'],FILTER_VALIDATE_EMAIL))$lines[]='Гость — '.$row['name'];
    $lines[]=bookingGuestLogin($row);
    $lines[]="\nБронирования на эту дату";
    $lines[]='https://shishka.shop/account.html?date='.$when->format('Y-m-d').'#admin';
    query('INSERT INTO booking_mail(subject,body,created) VALUES(?,?,?)',[$subject,implode("\n",$lines),time()]);
    if(function_exists('queueBookingTelegram')){
        try{queueBookingTelegram($event,$when,$row);}
        catch(Throwable $e){error_log('Booking Telegram enqueue failed');}
    }
    if(PHP_SAPI==='cli')return;
    register_shutdown_function(static function(){
        ignore_user_abort(true);
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
        // Run staff alerts before a slow mail provider can exhaust the request budget.
        try{if(function_exists('deliverBookingTelegram'))deliverBookingTelegram();}
        finally{
            try{deliverBookingMail();}catch(Throwable $e){error_log('Booking notification deferred');}
        }
    });
}
function bookingMailDetails($id){
    return one('SELECT b.id,b.label,b.start_at,b.end_at,d.guests,u.name,u.login,w.booking AS walk_in FROM bookings b
        LEFT JOIN booking_details d ON d.booking_id=b.id LEFT JOIN users u ON u.id=d.owner
        LEFT JOIN walk_ins w ON w.booking=b.id WHERE b.id=?',[$id]);
}
function deliverBookingMail(){
    $recipient=setting('SHISHKA_BOOKING_INBOX');
    if(!$recipient && is_file(__DIR__.'/booking-inbox.php'))$recipient=require __DIR__.'/booking-inbox.php';
    if(!filter_var($recipient,FILTER_VALIDATE_EMAIL))return false;
    $count=0;
    for($i=0;$i<15;$i++){
        $job=transaction(static function(){
            $row=one('SELECT id,subject,body FROM booking_mail WHERE retry_at<=? ORDER BY id LIMIT 1',[time()]);
            if($row)query('UPDATE booking_mail SET retry_at=? WHERE id=?',[time()+300,$row['id']]);
            return $row;
        });
        if(!$job)break;
        try{
            sendVenueMail($recipient,$job['subject'],$job['body']);
        }catch(Throwable $e){
            error_log('Booking mail pending retry');
            return false;
        }
        query('DELETE FROM booking_mail WHERE id=?',[$job['id']]);
        ++$count;
    }
    return $count;
}
