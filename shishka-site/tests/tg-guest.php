<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('SHISHKA_API')||!getenv('SHISHKA_PRIVATE_DIR'))exit(2);
require_once __DIR__.'/../public/api/tg-guest.php';

(function(){
    $oldWeek=weeklyHours();
    saveHours(['week'=>array_fill(0,7,['11:00','23:00'])]);
    // Stay clear of earlier tests' near-term bookings and the New Year shift.
    $date=venueNow()->modify('+5 days')->format('Y-m-d');
    if($date==='2026-12-31')$date='2027-01-02';
    $a=['id'=>'tg:9101001','login'=>'tg:9101001','name'=>'@fixture_a','admin'=>0];
    $b=['id'=>'tg:9101002','login'=>'tg:9101002','name'=>'@fixture_b','admin'=>0];
    foreach([$a,$b] as $actor){
        query("INSERT INTO users(id,login,hash,name,theme,lang,currency) VALUES(?,?,'x',?,'dark','ru','RUB')",
            [$actor['id'],$actor['login'],$actor['name']]);
    }
    $buttons=static function($page){
        $data=[];
        foreach($page['reply_markup']['inline_keyboard'] as $row){
            assert(count($row)>0 && count($row)<=8);
            foreach($row as $btn){
                assert(strlen($btn['callback_data'])<=64 && $btn['text']!=='');
                $data[]=$btn['callback_data'];
            }
        }
        assert($page['text']!=='' && count($data)<=100);
        return $data;
    };
    $select=static function($page,$prefix)use($buttons){
        foreach($buttons($page) as $data)if(strpos($data,$prefix)===0)return $data;
        throw new RuntimeException('Missing guest action '.$prefix);
    };
    $tap=static function($data)use($a){return tgGuestReply($a,$data,true);};
    $own=static function()use($a){return myVisits($a)['bookings'];};
    $countMail=static function(){return (int)query('SELECT count(*) FROM booking_mail')->fetchColumn();};
    $mail=$countMail();
    try{
        $start=tgGuestReply($a,'/start',false);
        $days=$tap($select($start,'book'));
        $guests=$tap($select($days,"d:$date"));
        $times=$tap($select($guests,"g:$date:2"));
        assert(!in_array("t:$date:2:23:00",$buttons($times),true));
        $places=$tap($select($times,"t:$date:2:18:00"));
        assert(!in_array("p:$date:2:18:00:bar1",$buttons($places),true));
        $selectPlace=$select($places,"p:$date:2:18:00:fireplace");
        $pending=$tap($selectPlace);
        $confirm=$select($pending,'ok:');
        assert(!$own() && strpos($pending['text'],'ID')!==false);
        tgGuestReply($b,$confirm,true);
        tgGuestReply($a,$confirm,false);
        assert(!$own());
        $tap($confirm); // a text message invalidates the previous confirmation
        assert(!$own());

        $confirm=$select($tap($selectPlace),'ok:');
        $saved=$tap($confirm);
        assert(strpos($saved['text'],'Бронь подтверждена')!==false && count($own())===1);
        $id=$own()[0]['id'];
        $site=bookingRows($date.' 18:00',$date.' 18:30');
        assert(count($site)===1 && $site[0]['id']===$id && $site[0]['label']==='Камин');
        assert(floorAvailability(['date'=>$date,'from'=>'18:00'],null)['tables']['fireplace']['busy']);
        $tap($confirm);
        assert(count($own())===1 && $countMail()===$mail+1);
        assert(!in_array($selectPlace,$buttons(tgGuestReply($b,"t:$date:2:18:00",true)),true));
        assert(strpos(tgGuestReply($b,'x:'.$id,true)['text'],'Камин')===false);
        $list=tgGuestReply($a,'/my',false);
        $ask=$tap($select($list,'x:'.$id));
        $cancel=$select($ask,'ok:');
        assert(count($own())===1);
        tgGuestReply($b,$cancel,true);
        assert(count($own())===1);
        $cancelled=$tap($cancel);
        assert(strpos($cancelled['text'],'Бронь отменена')!==false && !$own());
        $tap($cancel);
        $tap($confirm);
        assert(!$own() && $countMail()===$mail+2);
        assert(!floorAvailability(['date'=>$date,'from'=>'18:00'],null)['tables']['fireplace']['busy']);

        // Availability may change between reviewing a choice and confirming it.
        $confirm=$select($tap($selectPlace),'ok:');
        $other=saveBooking(['date'=>$date,'from'=>'18:30','label'=>'Камин','guests'=>3]);
        assert(strpos($tap($confirm)['text'],'заняли')!==false);
        assert(!$own());
        removeBooking($other['id']);
        $confirm=$select($tap($selectPlace),'ok:');
        query('UPDATE tg_guest_pending SET expires=0 WHERE owner=?',[$a['id']]);
        $tap($confirm);assert(!$own());
        saveHours(['week'=>array_fill(0,7,null)]);
        assert(strpos($tap("g:$date:2")['text'],'Свободного времени')!==false);
        assert(!$own());
    }finally{
        saveHours(['week'=>$oldWeek]);
        query('DELETE FROM users WHERE id IN (?,?)',[$a['id'],$b['id']]);
    }
    echo "Passed Telegram guest booking, occupancy, cancellation, ownership, stale taps and overlap checks.\n";
})();
