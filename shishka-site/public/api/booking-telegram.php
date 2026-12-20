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
    if(!empty($row['walk_in']) || !bookingTelegramConfig())return;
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

function deliverBookingTelegram($send='sendBookingTelegram'){
    try{
        $config=bookingTelegramConfig();
        if(!$config)return 0;
        bookingTelegramTable();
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
        return $count;
    }catch(Throwable $e){
        error_log('Booking Telegram pending retry');
        return false;
    }
}
