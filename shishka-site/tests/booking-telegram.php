<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('SHISHKA_API')||!getenv('SHISHKA_PRIVATE_DIR'))exit(2);
(function(){
    $file=bookingTelegramFile();
    if(file_exists($file))throw new RuntimeException('Expected an isolated checkout');
    $cfg=['chat'=>'-1234567','token'=>'123456:'.str_repeat('x',35)];
    assert(bookingTelegramValid($cfg));
    assert(!bookingTelegramValid(['chat'=>'@public','token'=>$cfg['token']]));
    assert(!bookingTelegramValid(['token'=>$cfg['token'].'/invalid','chat'=>$cfg['chat']]));
    $private=['id'=>-1234567,'type'=>'group'];
    assert(bookingTelegramPrivateGroup($cfg,$private));
    assert(!bookingTelegramPrivateGroup($cfg,$private+['username'=>'public']));
    assert(!bookingTelegramPrivateGroup($cfg,['id'=>-9876543,'type'=>'group']));
    assert(!bookingTelegramPrivateGroup($cfg,['id'=>-1234567,'type'=>'channel']));
    $fixtureDate=venueNow()->modify('+32 days')->format('Y-m-d');
    $row=['start_at'=>$fixtureDate.' 18:30','label'=>'Камин','guests'=>3,'name'=>'Private name','login'=>'guest@example.invalid','walk_in'=>null];
    assert(bookingTelegramConfig()===null);
    assert(!bookingTelegramPinned($cfg));
    try{
        sendBookingTelegram($cfg,'fixture');
        throw new Exception('Expected to reject a different group');
    }catch(BookingTelegramFailure $e){assert($e->getMessage()==='route_mismatch');}
    assert(telegramResponse(200,'{"ok":true,"result":true}')===true);
    foreach([0=>'network',400=>'rejected',401=>'unauthorized',403=>'forbidden',429=>'rate_limited',
             502=>'unavailable',200=>'invalid_response'] as $code=>$reason){
        try{
            telegramResponse($code,json_encode(['ok'=>false,'description'=>'secret body','parameters'=>['retry_after'=>180]]));
            throw new Exception('Expected Telegram failure');
        }catch(BookingTelegramFailure $e){
            assert($e->getMessage()===$reason);
            assert($e->retryAfter===($code===429?180:0));
        }
    }
    try{
        telegramResponse(400,'{"ok":false,"parameters":{"migrate_to_chat_id":-12345678}}');
        throw new Exception('Expected migration notice');
    }catch(BookingTelegramFailure $e){
        assert($e->getMessage()==='migrated'&&$e->migration==='-12345678');
    }
    assert(deliverBookingTelegram(null,$status)===0&&$status==='configuration_missing');
    queueBookingTelegram('Новая бронь',parseDate($fixtureDate),$row);
    bookingTelegramTable();
    $size=static function(){return (int)query('SELECT count(*) FROM booking_telegram')->fetchColumn();};
    assert($size()===0);
    $mailCount=query('SELECT count(*) FROM booking_mail')->fetchColumn();
    $lastMail=(int)query('SELECT coalesce(max(id),0) FROM booking_mail')->fetchColumn();
    $previousDnt=$_SERVER['HTTP_DNT']??null;
    $_SERVER['HTTP_DNT']='1';
    try{
        query("INSERT INTO venue_settings VALUES('guest_bot_version','fixture')");
        try{
            queueBookingTelegram('Новая бронь',parseDate($fixtureDate),$row);
            assert($size()===1 && deliverBookingTelegram(null,$status)===0 && $status==='configuration_missing');
            file_put_contents($file,'{}');
            assert(deliverBookingTelegram(null,$status)===false && $status==='configuration_invalid' && $size()===1);
            file_put_contents($file,json_encode($cfg));
            assert(deliverBookingTelegram(static function(){return true;},$status)===1 && $status==='ok');
        }finally{query("DELETE FROM venue_settings WHERE k='guest_bot_version'");}
        try{
            transaction(static function()use($row){queueBookingMail('fixture','Новая бронь',$row);throw new LogicException('rollback');});
            throw new Exception('Expected rollback');
        }catch(LogicException $e){assert($e->getMessage()==='rollback');}
        assert($size()===0);
        transaction(static function()use($row){
            queueBookingMail('fixture','Новая бронь',array_replace($row,['walk_in'=>1]));
            queueBookingMail('fixture','Новая бронь',$row);
            queueBookingMail('fixture','Бронь изменена',array_replace($row,['guests'=>4]));
            queueBookingMail('fixture','Бронь отменена',array_replace($row,['label'=>'Private customer text']));
        });
        assert($size()===3);
        assert((int)query('SELECT count(*) FROM booking_mail')->fetchColumn()===(int)$mailCount+3);
        assert(deliverBookingTelegram(static function(){return false;},$status)===false && $status==='failed');
        assert($size()===3);
        $received=[];
        $send=static function($settings,$body)use(&$received,$cfg){
            assert($settings===$cfg);
            $received[]=$body;
            return true;
        };
        assert(deliverBookingTelegram($send,$status)===0 && !$received && $status==='pending');
        query('UPDATE booking_telegram SET retry_at=0');
        $now=time();
        $limited=static function(){throw new BookingTelegramFailure('rate_limited',300);};
        assert(deliverBookingTelegram($limited,$status)===false && $status==='rate_limited');
        assert((int)one('SELECT retry_at FROM booking_telegram ORDER BY id LIMIT 1')['retry_at']>=$now+300);
        assert(deliverBookingTelegram($send,$status)===0 && !$received && $status==='pending' && $size()===3);
        query('UPDATE booking_telegram SET retry_at=0');
        assert(deliverBookingTelegram($send,$status)===3 && $size()===0 && $status==='ok');
        assert(deliverBookingTelegram($send)===0);
        assert(strpos($received[0],'Новая бронь')!==false && strpos($received[0],'Камин')!==false);
        assert(strpos($received[0],parseDate($fixtureDate)->format('d.m.Y').' · 18:30 МСК')!==false);
        assert(strpos($received[1],'Бронь изменена')!==false && strpos($received[1],'Гостей — 4')!==false);
        assert(strpos($received[2],'Бронь отменена')!==false);
        foreach($received as $body)assert(strpos($body,'Логин на сайте — guest@example.invalid')!==false);
        assert(!preg_match('/Private/',implode('',$received)));
        assert(bookingGuestLogin(['login'=>null,'name'=>'Private'])==='Бронь внесена администратором');
        assert(bookingGuestLogin(['login'=>'tg:7654321','name'=>'Private'])==='Telegram ID 7654321');
        assert(bookingGuestLogin(['login'=>'tg:7654321','name'=>'Telegram ID 7654321'])==='Telegram ID 7654321');
        assert(bookingGuestLogin(['login'=>"a@example.com\nPrivate"])==='Логин не указан');

        // A retry can straddle Moscow midnight. Filter by the visit, not by enqueue time.
        $now=venueNow();
        $past=$now->modify('-1 day');
        $future=$now->modify('+1 day');
        $legacy=static function($when){
            $body="🔔 Изменение\n".$when->format('d.m.Y · H:i')." МСК\nСтол — Камин";
            query('INSERT INTO booking_telegram(body,created) VALUES(?,?)',[$body,time()-172800]);
        };
        $legacy($past);
        $pastId=(int)db()->lastInsertId();
        query('UPDATE booking_telegram SET retry_at=? WHERE id=?',[time()+3600,$pastId]);
        $legacy($future);
        queueBookingTelegram('Новая бронь',$past,$row+['end_at'=>$past->modify('+1 hour')->format('Y-m-d H:i')]);
        queueBookingTelegram('Новая бронь',$now->modify('-15 minutes'),$row+['end_at'=>$now->modify('+35 minutes')->format('Y-m-d H:i')]);
        $received=[];
        assert(deliverBookingTelegram($send,$status)===2 && $status==='ok');
        assert(strpos($received[0],$future->format('d.m.Y'))!==false);
        assert(strpos($received[1],$now->modify('-15 minutes')->format('d.m.Y · H:i'))!==false);
        assert(pendingBookingTelegram()===null && $size()===2);
        assert((int)one('SELECT count(*) AS n FROM booking_telegram_visit WHERE archived_at IS NOT NULL')['n']===2);
        assert(deliverBookingTelegram($send,$status)===0 && count($received)===2);
        assert(bookingTelegramLegacyUntil("Bad\n31.02.2098 · 16:00 МСК\n")==0);
        // A no-show or early departure can end a visit before its scheduled end.
        foreach(['absent','done'] as $label){
            $id='archived-'.$label;
            query("INSERT INTO bookings VALUES(?, 'Камин','fixture',?,?,'')",[$id,
                $now->modify('-15 minutes')->format('Y-m-d H:i'),$now->modify('+40 minutes')->format('Y-m-d H:i')]);
            $details=bookingMailDetails($id);
            queueBookingTelegram('Новая бронь',$now->modify('-15 minutes'),$details);
            assert(pendingBookingTelegram()['until_at']>$now->getTimestamp());
            query('INSERT INTO visit_state(booking,status,ended_at) VALUES(?,?,?)',
                [$id,$label,$label==='done'?$now->format('Y-m-d H:i'):null]);
            assert(deliverBookingTelegram($send,$status)===0 && $status==='ok' && count($received)===2);
            assert(pendingBookingTelegram()===null);
            query('DELETE FROM bookings WHERE id=?',[$id]);
        }
        assert($size()===4);
        query('DELETE FROM booking_telegram WHERE id>=?',[$pastId]);
        assert($size()===0);

        // Use the real reservation transaction, including admin edits and a stale cancellation.
        $actor=['id'=>'tg:7654321'];
        query("INSERT INTO users(id,login,hash,name,theme,lang,currency) VALUES(?,?,'x','@shishka_test','dark','ru','RUB')",[$actor['id'],$actor['id']]);
        $date=venueNow()->modify('+30 days')->format('Y-m-d');
        if($date==='2026-12-31')$date='2027-01-02';
        $slot=static function($time,$table='tv')use($date){
            return ['date'=>$date,'from'=>$time,'table'=>$table,'guests'=>2,'requestId'=>bin2hex(random_bytes(16))];
        };
        $expectLimit=static function($input)use($actor){
            try{saveBooking($input,$actor);throw new Exception('Expected tg-limit');}
            catch(ApiException $e){assert($e->getMessage()==='tg-limit' && $e->getCode()===409);}
        };
        $first=$slot('13:00');
        $booking=saveBooking($first,$actor);
        $before=bookingRows($date.' 13:00',$date.' 13:30')[0];
        assert($before['guest_name']==='@shishka_test' && $before['email']===null);
        $expectLimit($slot('14:30','duo'));
        saveBooking(['id'=>$booking['id'],'date'=>$date,'from'=>'13:00','label'=>'TV','guests'=>3,'note'=>'Private']);
        assert(!removeBooking($booking['id'],$actor['id'],$before));
        $after=bookingRows($date.' 13:00',$date.' 13:30')[0];
        saveBooking($slot('15:00'),$actor);
        saveBooking($slot('17:00'),$actor);
        $expectLimit($slot('19:00'));
        assert(saveBooking(array_replace($first,['guests'=>3]),$actor)['id']===$booking['id']);
        assert($size()===4);
        assert(!removeBooking($booking['id'],'tg:9999999',$after));
        assert(removeBooking($booking['id'],$actor['id'],$after));
        assert(!removeBooking($booking['id'],$actor['id'],$after));
        saveBooking($slot('19:00'),$actor);
        $received=[];
        assert(deliverBookingTelegram($send)===6);
        assert(strpos($received[1],'Бронь изменена')!==false && strpos($received[4],'Бронь отменена')!==false);
        $latest=one('SELECT body FROM booking_mail ORDER BY id DESC LIMIT 1');
        foreach(array_merge($received,[$latest['body']]) as $body){
            assert(strpos($body,'Telegram — @shishka_test')!==false);
            assert(!preg_match('/Private|tg:|7654321|example[.]invalid/',$body));
        }
        query('DELETE FROM bookings WHERE id IN (SELECT booking_id FROM booking_details WHERE owner=?)',[$actor['id']]);
        query('DELETE FROM users WHERE id=?',[$actor['id']]);
    }finally{
        if($previousDnt===null)unset($_SERVER['HTTP_DNT']);else $_SERVER['HTTP_DNT']=$previousDnt;
        @unlink($file);
        query('DELETE FROM booking_mail WHERE id>?',[$lastMail]);
    }
    echo "Passed booking logins, limits, safe cancellation, privacy and ordered retries.\n";
})();
