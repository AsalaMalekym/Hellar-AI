<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }

require_once __DIR__.'/booking-mail.php';

function roomLayout() {
    static $layout;
    if ($layout === null) {
        $rows=json_decode(file_get_contents(__DIR__.'/../room.json'),true,512,JSON_THROW_ON_ERROR);
        $layout=array_column($rows,null,'id');
    }
    return $layout;
}
function bookingLabelKey($label) {
    $key=preg_replace('/^(?:столик|стол|место)\s+/iu','',trim($label));
    $key=preg_replace('/[\s()№#._-]+/u','',$key);
    static $cyrillic;
    if ($cyrillic===null) $cyrillic=array_combine(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY),preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY));
    return strtr(strtolower($key),$cyrillic);
}
function bookingTableKey($label) {
    static $aliases;
    if ($aliases===null) {
        $aliases=[];
        foreach (roomLayout() as $id=>$table) {
            foreach (array_merge([$id,$table['label']],$table['aliases']) as $alias) $aliases[bookingLabelKey($alias)]=$id;
        }
    }
    $key=bookingLabelKey($label);
    return $aliases[$key]??$key;
}
function visitPeriod($p) {
    $day=parseDate(value($p,'date',10));
    $from=value($p,'from',5);
    if(!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$from))reject('invalid');
    $start=$day->format('Y-m-d').' '.$from;
    $finish=reservationEnd($start);
    foreach(openingWindows(weeklyHours(),$start,$finish) as [$open,$close]){
        if($open<=$start && $start<$close)return [$start,min($close,$finish)];
    }
    return [$start,$finish]; // duringHours rejects closed times, suggestions can still offer another day.
}
function bookingRows($start,$end) {
    return query('SELECT b.id,b.label,b.start_at,b.end_at,b.note,d.guests,u.name AS guest_name,
        CASE WHEN u.login NOT LIKE \'tg:%\' THEN u.login END AS email,
        coalesce(s.status,\'booked\') AS status,coalesce(s.confirmed,0) AS confirmed,s.ended_at,EXISTS(SELECT 1 FROM walk_ins w WHERE w.booking=b.id) AS walk_in
        FROM bookings b LEFT JOIN booking_details d ON d.booking_id=b.id LEFT JOIN users u ON u.id=d.owner LEFT JOIN visit_state s ON s.booking=b.id
        WHERE b.start_at<? AND b.end_at>? ORDER BY b.start_at,b.label',[$end,$start])->fetchAll();
}
function floorAvailability($p,$user) {
    $initial=($p['initial']??'')==='1'?nextVisitSlot(venueNow()):null;
    if($initial)$p=$initial;
    [$start,$end]=visitPeriod($p);
    $admin=$user && (int)$user['admin']===1;
    $tables=[];
    foreach (roomLayout() as $id=>$table) $tables[$id]=$admin?['busy'=>false,'bookings'=>[]]:['busy'=>false];
    if($user&&!$admin){
        foreach(query('SELECT id,place FROM waitlist WHERE owner=? AND start_at=? AND end_at=? AND sent=0',[$user['id'],$start,$end]) as $w){
            if(isset($tables[$w['place']]))$tables[$w['place']]['waiting']=$w['id'];
        }
    }
    $rows=$admin?array_filter(bookingRows($start,$end),static function($r)use($start){return $r['status']!=='absent'&&($r['ended_at']??$r['end_at'])>$start;}):occupiedPeriods($start,$end);
    foreach ($rows as $b) {
        $key=bookingTableKey($b['label']);
        if (!isset($tables[$key])) continue;
        $tables[$key]['busy']=true;
        if ($admin) $tables[$key]['bookings'][]=$b;
    }
    return ['tables'=>$tables,'slot'=>$initial,'withinHours'=>duringHours($start,$end),'admin'=>(bool)$admin,'signedIn'=>(bool)$user,'csrf'=>$_SESSION['csrf']];
}
// A public count for the same arrival and service window the guest plan opens.
function tablePreview(DateTimeImmutable $now) {
    $slot=nextVisitSlot($now);
    if(!$slot)return null;
    $floor=floorAvailability($slot,null);
    if(!$floor['withinHours'])return null;
    $total=0;$free=0;
    foreach(roomLayout() as $id=>$place){
        if($place['seats']<=1)continue; // Single bar seats are not tables.
        $busy=$floor['tables'][$id]['busy']??null;
        if(!is_bool($busy))return null;
        $total++;
        if(!$busy)$free++;
    }
    return $total ? $slot+['today'=>$slot['date']===$now->format('Y-m-d'),'free'=>$free,'total'=>$total] : null;
}
function saveBooking($p,$visitor=null) {
    [$start,$end]=visitPeriod($p);
    $layout=roomLayout(); $requestId=null;
    $id=$visitor?null:value($p,'id',40);
    $label=$visitor?value($p,'table',32):value($p,'label',96);
    $key=bookingTableKey($label); $table=$layout[$key]??null;
    if ($label==='' || ($visitor && !$table)) reject('invalid');
    $label=$table?$table['label']:$label;
    $note=$visitor?'':value($p,'note',360);
    $guests=$p['guests']??null;
    if ($guests!==null || $visitor) {
        $guests=filter_var($guests,FILTER_VALIDATE_INT);
        if (!$guests || $guests<1 || ($table && $guests>$table['seats'])) reject('guests');
    }
    if ($visitor || (!$id && isset($p['requestId']))) {
        $requestId=value($p,'requestId',40);
        if (!preg_match('/^[a-f0-9]{32}$/D',$requestId)) reject('invalid');
    }
    $remind=$visitor&&strpos($visitor['id'],'tg:')!==0&&($p['remind']??false)===true?1:0;
    return transaction(function()use($start,$end,$key,$table,$label,$note,$id,$visitor,$guests,$requestId,$remind) {
        if ($visitor) {
            $prior=one('SELECT b.id,b.label,b.start_at,b.end_at,d.guests FROM booking_details d JOIN bookings b ON b.id=d.booking_id WHERE d.owner=? AND d.request_id=?',[$visitor['id'],$requestId]);
            if ($prior) {
                if (bookingTableKey($prior['label'])!==$key || $prior['start_at']!==$start || $prior['end_at']!==$end || (int)$prior['guests']!==$guests) reject('invalid',409);
                return ['ok'=>true,'id'=>$prior['id']];
            }
            $now=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d H:i');
            if ($start<$now) reject('past',409);
            if(!duringHours($start,$end))reject('closed',409);
            // Inside BEGIN IMMEDIATE and after request replay so concurrent confirms cannot exceed the limit.
            if(strpos($visitor['id'],'tg:')===0){
                $active=one("SELECT count(*) AS total,max(b.start_at<? AND coalesce(s.ended_at,b.end_at)>?) AS collision
                    FROM booking_details d JOIN bookings b ON b.id=d.booking_id LEFT JOIN visit_state s ON s.booking=b.id
                    WHERE d.owner=? AND coalesce(s.ended_at,b.end_at)>? AND coalesce(s.status,'booked') IN ('booked','arrived')",
                    [$end,$start,$visitor['id'],$now]);
                if((int)$active['total']>=3 || $active['collision'])reject('tg-limit',409);
            }
        }
        if (!$visitor && $requestId) {
            $prior=one('SELECT b.label,b.note,b.start_at,b.end_at,d.guests,d.owner FROM bookings b LEFT JOIN booking_details d ON d.booking_id=b.id WHERE b.id=?',[$requestId]);
            if ($prior) {
                if ($prior['owner']!==null || $prior['label']!==$label || $prior['note']!==$note || $prior['start_at']!==$start || $prior['end_at']!==$end || $prior['guests']!=$guests) reject('invalid',409);
                return ['ok'=>true,'id'=>$requestId];
            }
        }
        $stored=$id?one('SELECT b.id,b.start_at,b.label,b.end_at,d.guests FROM bookings b LEFT JOIN booking_details d ON d.booking_id=b.id WHERE b.id=?',[$id]):null;
        if ($id && !$stored) reject('missing',404);
        if($stored && $stored['start_at']===$start)$end=$stored['end_at'];
        $count=$guests??($stored['guests']??null);
        if ($table && $count!==null && $count>$table['seats']) reject('guests');
        if($id && one("SELECT booking FROM visit_state WHERE booking=? AND status IN ('done','absent')",[$id]))reject('invalid',409);
        $other=occupiedPeriods($start,$end,$id?:'');
        foreach ($other as $row) if (bookingTableKey($row['label'])===$key) reject('overlap',409);
        $bookingId=$id?:(!$visitor && $requestId?$requestId:bin2hex(random_bytes(16)));
        if ($id) query('UPDATE bookings SET label=?,table_key=?,start_at=?,end_at=?,note=? WHERE id=?',[$label,$key,$start,$end,$note,$id]);
        else query('INSERT INTO bookings(id,label,table_key,start_at,end_at,note) VALUES(?,?,?,?,?,?)',[$bookingId,$label,$key,$start,$end,$note]);
        if ($guests!==null) query('INSERT INTO booking_details(booking_id,owner,guests,request_id) VALUES(?,?,?,?)
            ON CONFLICT(booking_id) DO UPDATE SET guests=excluded.guests',[$bookingId,$visitor['id']??null,$guests,$requestId]);
        if($remind)query('INSERT INTO visit_state(booking,remind) VALUES(?,1)',[$bookingId]);
        if($id && $stored && ($stored['start_at']!==$start || $stored['label']!==$label || $stored['end_at']!==$end))query("UPDATE visit_state SET confirmed=0,delivery='' WHERE booking=?",[$id]);
        if($id && ($stored['start_at']!==$start || $stored['end_at']!==$end || $stored['label']!==$label))notifyReleasedPlace($stored['label']);
        if($visitor)query('DELETE FROM waitlist WHERE owner=? AND place=? AND start_at<=? AND end_at>?',[$visitor['id'],$key,$start,$start]);
        if(!$stored)queueBookingMail($bookingId,'Новая бронь');
        elseif($stored['start_at']!==$start || $stored['label']!==$label || $stored['guests']!=$count)
            queueBookingMail($bookingId,'Бронь изменена');
        $isNew=(bool)$visitor && !$stored && empty($visitor['admin']);
        if($isNew){
            try{
                require_once __DIR__.'/traffic.php';
                trafficRecord('booking');
            }catch(Throwable $e){ /* Never fail a reservation because of analytics. */ }
        }
        return ['ok'=>true,'id'=>$bookingId,'created'=>$isNew];
    });
}
function myVisits($user) {
    $now=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d H:i');
    $rows=query( "SELECT b.id,b.label,b.start_at,d.guests,coalesce(s.confirmed,0) AS confirmed,coalesce(s.status,'booked') AS status FROM bookings b JOIN booking_details d ON d.booking_id=b.id LEFT JOIN visit_state s ON s.booking=b.id WHERE d.owner=? AND b.end_at>? AND coalesce(s.status,'booked') IN ('booked','arrived') ORDER BY b.start_at" ,[$user['id'],$now])->fetchAll();
    return ['bookings'=>$rows,'waitlist'=>myWaitlist($user)];
}
function removeBooking($id,$owner=null,$expected=null){
    $label=transaction(function()use($id,$owner,$expected){
        $row=bookingMailDetails($id);
        if(!$row)return null;
        if($expected!==null && ($row['start_at']!==$expected['start_at'] || $row['label']!==$expected['label']
            || (int)$row['guests']!==(int)$expected['guests'] || $row['start_at']<=venueNow()->format('Y-m-d H:i')))return null;
        $sql='DELETE FROM bookings WHERE id=?';$args=[$id];
        if($owner!==null){
            $sql.=" AND id IN (SELECT booking_id FROM booking_details WHERE owner=?) AND NOT EXISTS(SELECT 1 FROM visit_state WHERE booking=bookings.id AND status<>'booked')";
            $args[]=$owner;
        }
        if(!query($sql,$args)->rowCount())return null;
        queueBookingMail($id,'Бронь отменена',$row);
        return $row['label'];
    });
    notifyReleasedPlace($label);
    return $label!==null;
}
