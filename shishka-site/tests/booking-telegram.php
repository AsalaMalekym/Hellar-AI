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
    $row=['start_at'=>'2027-01-19 18:30','label'=>'Камин','guests'=>3,'name'=>'Private name','login'=>'guest@example.invalid','walk_in'=>null];
    assert(bookingTelegramConfig()===null);
    queueBookingTelegram('Новая бронь',parseDate('2027-01-19'),$row);
    bookingTelegramTable();
    $size=static function(){return (int)query('SELECT count(*) FROM booking_telegram')->fetchColumn();};
    assert($size()===0);
    $mailCount=query('SELECT count(*) FROM booking_mail')->fetchColumn();
    try{
        file_put_contents($file,json_encode($cfg));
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
        assert(deliverBookingTelegram(static function(){return false;})===false);
        assert($size()===3);
        $received=[];
        $send=static function($settings,$body)use(&$received,$cfg){
            assert($settings===$cfg);
            $received[]=$body;
            return true;
        };
        assert(deliverBookingTelegram($send)===0 && !$received);
        query('UPDATE booking_telegram SET retry_at=0');
        assert(deliverBookingTelegram($send)===3 && $size()===0);
        assert(deliverBookingTelegram($send)===0);
        assert(strpos($received[0],'Новая бронь')!==false && strpos($received[0],'Камин')!==false);
        assert(strpos($received[0],'19.01.2027 · 18:30 МСК')!==false);
        assert(strpos($received[1],'Бронь изменена')!==false && strpos($received[1],'Гостей — 4')!==false);
        assert(strpos($received[2],'Бронь отменена')!==false);
        assert(!preg_match('/Private|example[.]invalid/',implode('',$received)));
    }finally{
        @unlink($file);
        query("DELETE FROM booking_mail WHERE subject LIKE '%19.01 в 18:30'");
    }
    echo "Passed booking notifications, rollback, private data filtering and ordered retries.\n";
})();
