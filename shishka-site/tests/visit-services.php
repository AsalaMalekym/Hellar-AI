<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!getenv('SHISHKA_PRIVATE_DIR'))exit(2);
define('SHISHKA_API',true);
putenv('SHISHKA_BOOKING_INBOX=venue@example.invalid');
$api=__DIR__.'/../public/api/';
$_SERVER['DOCUMENT_ROOT']=realpath(__DIR__.'/../public');
foreach(['core','bookings','visit-tools','stock','registration','recovery','visit-notifications','seating'] as $module)require $api.$module.'.php';
require __DIR__.'/menu-brands.php';
require __DIR__.'/traffic.php';
require __DIR__.'/retail-host.php';
require __DIR__.'/booking-telegram.php';
$now=venueNow();$date=$now->modify('+2 days')->format('Y-m-d');$u=['id'=>'fixture'];
assert(weeklyHours()===array_fill(0,7,['11:00','23:00']));
assert(!duringHours('2026-12-31 17:59','2026-12-31 18:01'));
assert(duringHours('2026-12-31 18:00','2027-01-01 06:00'));
assert(!duringHours('2027-01-01 06:00','2027-01-01 06:01'));
assert(visitPeriod(['date'=>'2026-12-31','from'=>'23:30'])===['2026-12-31 23:30','2027-01-01 01:30']);
assert(visitPeriod(['date'=>'2027-01-01','from'=>'05:30'])===['2027-01-01 05:30','2027-01-01 06:00']);
$eve=parseDate('2026-12-31');
assert(nextVisitSlot($eve->setTime(17,30))===['date'=>'2026-12-31','from'=>'18:00']);
assert(nextVisitSlot($eve->setTime(23,50))===['date'=>'2027-01-01','from'=>'00:00']);
assert(nextVisitSlot(parseDate('2027-01-01')->setTime(5,45))===['date'=>'2027-01-01','from'=>'11:00']);
assert(duringHours('2027-01-01 11:00','2027-01-01 23:00'));
assert(duringHours('2027-01-07 11:00','2027-01-07 23:00'));
assert(openingWindows(array_fill(0,7,null),'2026-12-31 18:00','2027-01-01 06:00')===[]);
// The ordinary schedule tests need two consecutive regular days.
if($date==='2026-12-30'||$date==='2026-12-31')$date='2027-01-02';
assert(duringHours($date.' 11:00',$date.' 23:00'));
assert(!duringHours($date.' 10:59',$date.' 11:10'));
assert(!duringHours($date.' 22:30',$date.' 23:01'));
$evening=new DateTimeImmutable($date.' 22:05',$now->getTimezone());
assert(nextVisitSlot($evening)===['date'=>$date,'from'=>'22:30']);
assert(nextVisitSlot($evening->setTime(23,0))===['date'=>$evening->modify('+1 day')->format('Y-m-d'),'from'=>'11:00']);
query("INSERT INTO users(id,login,hash,name,theme,lang,currency) VALUES('fixture','guest@example.invalid','x','Guest','dark','ru','RUB')");
$period=['date'=>$date,'from'=>'18:00','table'=>'fireplace','guests'=>2];
assert(visitPeriod(['date'=>$date,'from'=>'22:30'])===[$date.' 22:30',$date.' 23:00']);
assert(visitPeriod($period+['to'=>'18:01'])===[$date.' 18:00',$date.' 20:00']);
$request=$period+['requestId'=>bin2hex(random_bytes(16))];
$_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (Android)';
$_SESSION=[];
$_SESSION['csrf']='fixture';
$before=$evening->setTime(17,45);
assert(tablePreview($before)===['date'=>$date,'from'=>'18:00','today'=>true,'free'=>5,'total'=>5]);
assert(tablePreview($evening->setTime(23,0))===['date'=>$evening->modify('+1 day')->format('Y-m-d'),'from'=>'11:00','today'=>false,'free'=>5,'total'=>5]);
saveHours(['week'=>array_fill(0,7,null)]);
assert(tablePreview($before)===null);
saveHours(['week'=>array_fill(0,7,['11:00','23:00'])]);
trafficEvent(['event'=>'page','source'=>'vk'],null);
$b=saveBooking($request,$u);
assert(tablePreview($before)['free']===4);
// A busy bar seat does not reduce the count. The other tables can all fill up.
foreach(['bar1','tv','duo','trio','chester'] as $i=>$id){
    query('INSERT INTO bookings(id,label,table_key,start_at,end_at,note) VALUES(?,?,?,?,?,?)',
        ['preview-'.$id,roomLayout()[$id]['label'],$id,$date.' 19:45',$date.' 21:00','']);
    assert(tablePreview($before)['free']===4-$i);
}
query("DELETE FROM bookings WHERE id LIKE 'preview-%'");
$retry=saveBooking($request,$u);
assert($b['created'] && empty($retry['created']) && $retry['ok'] && $retry['id']===$b['id']);
assert(trafficReport('1')['totals']['bookings']===1);
assert(query('SELECT count(*) FROM booking_mail')->fetchColumn()==1);
assert(deliverBookingMail()===1 && deliverBookingMail()===0);
$extra=saveBooking(['date'=>$date,'from'=>'22:30','label'=>'Дуо']);
saveBooking(['date'=>$date,'from'=>'22:00','label'=>'Дуо','id'=>$extra['id']]);
removeBooking($extra['id']);
assert(deliverBookingMail()===3);
$r=suggestPlaces($period);$places=array_column($r['options'],null,'table');
assert(isset($places['fireplace']) && $places['fireplace']['start']===$date.' 20:00');
assert($r['options'][0]['start']===$date.' 18:00' && $r['options'][0]['seats']>=2);
query("INSERT INTO users(id,login,hash,name,theme,lang,currency) VALUES('waiting','waiting@example.invalid','x','Waiting','dark','en','RUB')");
$guest=['id'=>'waiting'];
$wait=joinWaitlist($period,$guest);
assert(joinWaitlist($period,$guest)['id']===$wait['id'] && count(myWaitlist($guest))===1);
assert(dispatchWaitlist()===['sent'=>0,'errors'=>0]);
$arrival=new DateTimeImmutable($date.' 16:00',$now->getTimezone());
$tables=walkInAvailability($arrival)['tables'];
assert(!$tables['fireplace']['busy'] && $tables['fireplace']['next']===$date.' 18:00');
$walk=['requestId'=>bin2hex(random_bytes(16)),'table'=>'fireplace','guests'=>3,'until'=>$date.' 18:00'];
try{seatWalkIn(array_merge($walk,['until'=>$date.' 18:01']),$arrival);throw new Exception('overlapping walk-in accepted');}
catch(ApiException $e){assert($e->getMessage()==='overlap');}
assert(seatWalkIn($walk,$arrival)===seatWalkIn($walk,$arrival->modify('+1 minute')));
assert(walkInAvailability($arrival)['tables']['fireplace']['busy']);
assert(tablePreview($arrival->modify('-15 minutes'))['free']===4);
$seated=bookingRows($date.' 16:00',$date.' 16:01')[0];assert($seated['status']==='arrived'&&(int)$seated['walk_in']===1);
try{saveBooking(array_merge($period,['from'=>'17:00','to'=>'18:00','requestId'=>bin2hex(random_bytes(16))]),$guest);throw new Exception('double booking accepted');}
catch(ApiException $e){assert($e->getMessage()==='overlap');}
removeBooking($walk['requestId']);
removeBooking($b['id'],$guest['id']);assert(deliverBookingMail()===0);assert(dispatchWaitlist()['sent']===0);
saveHours(['week'=>array_fill(0,7,['18:00','02:00'])]);
assert(tablePreview($evening->setTime(23,50))['from']==='00:00');
assert(duringHours($date.' 23:00',parseDate($date)->modify('+1 day')->format('Y-m-d').' 01:00'));
assert(!duringHours($date.' 09:00',$date.' 10:00'));
assert(bookingRows($date.' 17:59',$date.' 20:01')[0]['status']==='booked');
query("UPDATE bookings SET start_at=?,end_at=? WHERE id=?",[$now->modify('-1 hour')->format('Y-m-d H:i'),$now->modify('+1 hour')->format('Y-m-d H:i'),$b['id']]);
changeVisitStatus(['id'=>$b['id'],'status'=>'arrived']);changeVisitStatus(['id'=>$b['id'],'status'=>'done']);
assert(dispatchWaitlist('fireplace')===['sent'=>1,'errors'=>0]);assert(dispatchWaitlist('fireplace')['sent']===0);
assert(!myWaitlist($guest));
assert(!occupiedPeriods($now->format('Y-m-d H:i'),$now->modify('+1 hour')->format('Y-m-d H:i')));
// Keep the rolling 24-hour fixture contiguous with the holiday shift on either side.
$boundary=$now->format('Y-m-d H:i')<NEW_YEAR_START?substr(NEW_YEAR_START,11):substr(NEW_YEAR_END,11);
saveHours(['week'=>array_fill(0,7,[$boundary,$boundary])]);
$walk=seatWalkIn(['requestId'=>bin2hex(random_bytes(16)),'table'=>'trio','guests'=>2,'until'=>$now->modify('+40 minutes')->format('Y-m-d H:i')]);
$wanted=$now->modify('+5 minutes');
joinWaitlist(['table'=>'trio','guests'=>2,'date'=>$wanted->format('Y-m-d'),'from'=>$wanted->format('H:i'),'to'=>$wanted->modify('+15 minutes')->format('H:i')],$guest);
assert(dispatchWaitlist('trio')['sent']===0);
changeVisitStatus(['id'=>$walk['id'],'status'=>'done']);
assert(dispatchWaitlist('trio')['sent']===1 && dispatchWaitlist('trio')['sent']===0);
$a=$now->modify('+1 hour');$z=$a->modify('+30 minutes');
$visit=saveBooking(['date'=>$a->format('Y-m-d'),'from'=>$a->format('H:i'),'to'=>$z->format('H:i'),'guests'=>2,'table'=>'duo','requestId'=>bin2hex(random_bytes(16)),'remind'=>true],$u);
assert(dispatchReminders()===['sent'=>1,'errors'=>0]);assert(dispatchReminders()===['sent'=>0,'errors'=>0]);
$cache=$api.'stock-cache/snapshot.php';if(file_exists($cache))throw new Exception('Fixture needs an isolated checkout');
$k=str_repeat('a',64);
$write=function($quantity)use($cache,$k){
    $groups=[['warehouse'=>'Fixture','items'=>[['key'=>$k,'name'=>'Tea','unit'=>'g','quantity'=>$quantity]]]];
    file_put_contents($cache,"<?php http_response_code(404); exit; __halt_compiler();\n".json_encode(['warehouses'=>$groups]));
};
try{
    query('INSERT INTO stock_minimums VALUES(?,10)',[$k]);$write(4);updateStockAlerts();
    $first=stockNotices($u)['alerts'];assert(count($first)===1 && $first[0]['quantity']==4);
    query('INSERT INTO stock_alert_reads VALUES(?,?,?)',[$u['id'],$k,$first[0]['created']]);
    $write(3);updateStockAlerts();assert(!stockNotices($u)['alerts']);
    $write(10);updateStockAlerts();$write(9);updateStockAlerts();assert(count(stockNotices($u)['alerts'])===1);
}finally{@unlink($cache);}
require __DIR__.'/tg-inbox.php';
require __DIR__.'/tg-guest.php';
echo "Passed alternatives, overnight hours, early departure, one-time reminder delivery and per-episode stock notifications.\n";
