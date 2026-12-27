<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}
require_once __DIR__.'/telegram-client.php';

function bookingTelegramTable(){
    db()->exec('CREATE TABLE IF NOT EXISTS booking_telegram(
        id INTEGER PRIMARY KEY AUTOINCREMENT,body TEXT NOT NULL,
        created INTEGER NOT NULL,retry_at INTEGER NOT NULL DEFAULT 0)');
    // Keep the original payload in private storage. No destructive schema migration.
    db()->exec('CREATE TABLE IF NOT EXISTS booking_telegram_visit(
        job INTEGER PRIMARY KEY REFERENCES booking_telegram(id) ON DELETE CASCADE,
        booking TEXT,until_at INTEGER NOT NULL,archived_at INTEGER)');
}

function bookingTelegramStamp(string $value,string $format):int{
    $stamp=DateTimeImmutable::createFromFormat('!'.$format,$value,new DateTimeZone('Europe/Moscow'));
    return $stamp&&$stamp->format($format)===$value?$stamp->getTimestamp():0;
}

function bookingTelegramLegacyUntil(string $body):int{
    // Older entries only have the visit's start in the second line, in Moscow time.
    $line=explode("\n",$body,3)[1]??'';
    if(!preg_match('/^(\d\d\.\d\d\.\d{4}) · (\d\d:\d\d) МСК$/uD',$line,$m))return 0;
    return bookingTelegramStamp($m[1].' '.$m[2],'d.m.Y H:i');
}

function pendingBookingTelegram(){
    return one('SELECT t.id,t.body,t.retry_at,v.until_at,s.ended_at,s.status FROM booking_telegram t
        LEFT JOIN booking_telegram_visit v ON v.job=t.id LEFT JOIN visit_state s ON s.booking=v.booking
        WHERE v.archived_at IS NULL ORDER BY t.id LIMIT 1');
}

function claimBookingTelegram(){
    // Called in a write transaction. Archived heads never block newer bookings.
    while($row=pendingBookingTelegram()){
        $now=time();
        $until=$row['until_at']===null?bookingTelegramLegacyUntil($row['body']):(int)$row['until_at'];
        if($row['ended_at']!==null)$until=min($until,bookingTelegramStamp($row['ended_at'],'Y-m-d H:i'));
        if($until<=$now||in_array($row['status'],['absent','done'],true)){
            query('INSERT INTO booking_telegram_visit(job,until_at,archived_at) VALUES(?,?,?)
                ON CONFLICT(job) DO UPDATE SET archived_at=excluded.archived_at',[$row['id'],$until,$now]);
            continue;
        }
        if((int)$row['retry_at']>$now)return null;
        query('UPDATE booking_telegram SET retry_at=? WHERE id=?',[$now+90,$row['id']]);
        return $row;
    }
    return null;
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
    $until=isset($row['end_at'])?bookingTelegramStamp($row['end_at'],'Y-m-d H:i'):$when->getTimestamp();
    query('INSERT INTO booking_telegram_visit(job,booking,until_at) VALUES(?,?,?)',
        [db()->lastInsertId(),$row['id']??null,$until]);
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
            $job=transaction('claimBookingTelegram');
            if(!$job)break;
            if(!$send($config,$job['body']))throw new RuntimeException();
            query('DELETE FROM booking_telegram WHERE id=?',[$job['id']]);
            ++$count;
        }
        $status=pendingBookingTelegram()?'pending':'ok';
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
