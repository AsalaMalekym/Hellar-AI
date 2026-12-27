<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}
require_once __DIR__.'/telegram-client.php';

function bookingTelegramTable(){
    db()->exec('CREATE TABLE IF NOT EXISTS booking_telegram(
        id INTEGER PRIMARY KEY AUTOINCREMENT,body TEXT NOT NULL,
        created INTEGER NOT NULL,retry_at INTEGER NOT NULL DEFAULT 0)');
}

// Only use a known table label. Free-form labels and notes can contain contact details.
function queueBookingTelegram(string $event,DateTimeImmutable $when,array $row){
    if(!empty($row['walk_in']))return;
    // Never lose the event when credentials temporarily disappear on a configured site.
    if(!one("SELECT 1 FROM venue_settings WHERE k='guest_bot_version'")&&!bookingTelegramConfig())return;
    $table=roomLayout()[bookingTableKey($row['label'])]['label']??'уточнить в админке';
    $guests=empty($row['guests'])?'не указано':(int)$row['guests'];
    $icon=['Новая бронь'=>'🟢','Бронь изменена'=>'🟡','Бронь отменена'=>'🔴'][$event]??'🔔';
    $body=implode("\n",[
        $icon.' '.$event,
        $when->format('d.m.Y · H:i').' МСК',
        'Стол — '.$table.' · Гостей — '.$guests,
        bookingGuestLogin($row),
        'https://shishka.shop/account.html?date='.$when->format('Y-m-d').'#admin'
    ]);
    bookingTelegramTable();
    query('INSERT INTO booking_telegram(body,created) VALUES(?,?)',[$body,time()]);
}

// Return the previous count/false contract for the guest-facing callers. The
// authenticated dispatcher also gets an explicit status, including a leased head.
function deliverBookingTelegram($send='sendBookingTelegram',&$status=null,bool $monitor=false){
    $status='failed';
    $job=null;
    try{
        try{$config=bookingTelegramConfig();}
        catch(Throwable $e){$status='configuration_invalid';return false;}
        if(!$config){$status='configuration_missing';return 0;}
        bookingTelegramTable();
        if($monitor)bookingTelegramCheck($config);
        $count=0;
        while($count<10){
            // Lease only the head so a change or cancellation cannot overtake its booking.
            $job=transaction(static function(){
                $row=one('SELECT id,body,retry_at FROM booking_telegram ORDER BY id LIMIT 1');
                if(!$row || (int)$row['retry_at']>time())return null;
                query('UPDATE booking_telegram SET retry_at=? WHERE id=?',[time()+90,$row['id']]);
                return $row;
            });
            if(!$job)break;
            if(!$send($config,$job['body']))throw new RuntimeException();
            query('DELETE FROM booking_telegram WHERE id=?',[$job['id']]);
            ++$count;
        }
        $status=one('SELECT 1 FROM booking_telegram LIMIT 1')?'pending':'ok';
        return $count;
    }catch(Throwable $e){
        if($e instanceof BookingTelegramFailure){
            $status=$e->getMessage();
            if($job&&$e->retryAfter>0){
                try{query('UPDATE booking_telegram SET retry_at=max(retry_at,CAST(? AS INTEGER)) WHERE id=?',[time()+$e->retryAfter,$job['id']]);}
                catch(Throwable $ignored){$status='failed';}
            }
        }
        error_log('Booking Telegram pending retry: '.$status);
        return false;
    }
}
