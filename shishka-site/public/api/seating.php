<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

function joinWaitlist($p,$user){
    [$start,$end]=visitPeriod($p);
    $place=value($p,'table',32);
    $table=roomLayout()[$place]??null;
    $guests=filter_var($p['guests']??null,FILTER_VALIDATE_INT);
    if(!$table||!$guests||$guests<1||$guests>$table['seats'])reject('guests');
    return transaction(function()use($user,$place,$guests,$start,$end){
        $now=venueNow()->format('Y-m-d H:i');
        if($end<=$now)reject('past',409);
        if(!duringHours(max($now,$start),$end))reject('closed',409);
        $prior=one('SELECT id FROM waitlist WHERE owner=? AND place=? AND start_at=? AND end_at=?',[$user['id'],$place,$start,$end]);
        $occupied=false;
        foreach(occupiedPeriods(max($now,$start),$end) as $busy){
            if(bookingTableKey($busy['label'])===$place){$occupied=true;break;}
        }
        if(!$occupied)return ['available'=>true];
        if(!$prior && (int)query('SELECT COUNT(*) FROM waitlist WHERE owner=? AND end_at>? AND sent=0',[$user['id'],$now])->fetchColumn()>=20)reject('limit',429);
        $id=$prior['id']??bin2hex(random_bytes(16));
        query('INSERT INTO waitlist(id,owner,place,start_at,end_at,guests) VALUES(?,?,?,?,?,?) ON CONFLICT(owner,place,start_at,end_at) DO UPDATE SET guests=excluded.guests,retry_at=CASE WHEN waitlist.sent=1 THEN 0 ELSE waitlist.retry_at END,sent=0',
            [$id,$user['id'],$place,$start,$end,$guests]);
        return ['id'=>$id];
    });
}
function myWaitlist($user){
    return query('SELECT id,place,start_at,guests FROM waitlist WHERE owner=? AND sent=0 AND end_at>? ORDER BY start_at',[$user['id'],venueNow()->format('Y-m-d H:i')])->fetchAll();
}
function dispatchWaitlist($place=null){
    $stamp=venueNow()->format('Y-m-d H:i');
    query('DELETE FROM waitlist WHERE end_at<=?',[$stamp]);
    // Older bookings can use a localized label or an alias for the same table.
    db()->sqliteCreateFunction('room_place','bookingTableKey',1);
    $sql="SELECT w.id FROM waitlist w WHERE w.sent=0 AND w.end_at>? AND w.retry_at<=?
        AND NOT EXISTS(SELECT 1 FROM bookings b LEFT JOIN visit_state s ON s.booking=b.id
        WHERE b.start_at<w.end_at AND coalesce(s.ended_at,b.end_at)>max(w.start_at,?)
        AND coalesce(s.status,'booked')<>'absent' AND room_place(b.label)=w.place)";
    $params=[$stamp,time(),$stamp];
    if($place!==null){$sql.=' AND w.place=?';$params[]=$place;}
    $ids=query($sql.' ORDER BY w.start_at,w.rowid LIMIT '.($place===null?'60':'8'),$params)->fetchAll(PDO::FETCH_COLUMN);
    $errors=0;$sent=0;
    foreach($ids as $id){
        $row=transaction(function()use($id){
            $now=venueNow()->format('Y-m-d H:i');
            $w=one('SELECT w.*,u.login,u.lang FROM waitlist w JOIN users u ON u.id=w.owner WHERE w.id=? AND w.sent=0 AND w.retry_at<=? AND w.end_at>?',[$id,time(),$now]);
            if(!$w)return null;
            $from=max($w['start_at'],$now);
            [, $holdUntil]=visitPeriod(['date'=>substr($from,0,10),'from'=>substr($from,11)]);
            if(!duringHours($from,$holdUntil)){query('UPDATE waitlist SET retry_at=? WHERE id=?',[time()+900,$id]);return null;}
            foreach(occupiedPeriods($from,$holdUntil) as $busy)if(bookingTableKey($busy['label'])===$w['place'])return null;
            query('UPDATE waitlist SET retry_at=? WHERE id=?',[time()+300,$id]);
            $w['offer_start']=$from;
            return $w;
        });
        if(!$row)continue;
        $from=$row['offer_start'];$end=$row['end_at'];$lang=$row['lang'];
        $link='https://shishka.shop/#booking?'.http_build_query(['table'=>$row['place'],'start'=>$from,'end'=>$end,'guests'=>$row['guests']],'','&',PHP_QUERY_RFC3986);
        $subject=venueText($lang,'Столик освободился').' · '.roomLayout()[$row['place']]['label'];
        $body=$subject."\n".$from.' ('.venueText($lang,'Время по Москве').")\n\n".venueText($lang,'Чтобы занять столик, подтвердите бронь на сайте.')."\n".$link;
        try{sendVenueMail($row['login'],$subject,$body);}
        catch(ApiException $e){++$errors;continue;}
        query('UPDATE waitlist SET sent=1 WHERE id=?',[$id]);++$sent;
    }
    return ['sent'=>$sent,'errors'=>$errors];
}
function notifyReleasedPlace($label){
    if(!$label)return;
    register_shutdown_function(static function()use($label){
        if(session_status()===PHP_SESSION_ACTIVE)session_write_close();
        if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();
        try{dispatchWaitlist(bookingTableKey($label));}
        catch(Throwable $e){error_log('Waitlist dispatch deferred to scheduled check');}
    });
}

function walkInAvailability(DateTimeImmutable $now){
    $stamp=$now->format('Y-m-d H:i');
    $horizon=$now->modify('+1 day')->format('Y-m-d H:i');
    $close=null;
    foreach(openingWindows(weeklyHours(),$stamp,$horizon) as [$a,$b]){
        if($a<=$stamp && $stamp<$b){$close=min($b,$horizon);break;}
    }
    $rows=$close?occupiedPeriods($stamp,$close):[];
    $places=[];
    foreach(roomLayout() as $key=>$table){
        $busy=false;$next=null;
        foreach($rows as $row){
            if(bookingTableKey($row['label'])!==$key)continue;
            if($row['start_at']<=$stamp)$busy=true;
            elseif($next===null)$next=$row['start_at'];
        }
        $limit=$next??$close;
        $places[$key]=['label'=>$table['label'],'seats'=>$table['seats'],'busy'=>$busy,'next'=>$next,
            'until'=>$limit,'suggested'=>$limit?min($limit,$now->modify('+2 hours')->format('Y-m-d H:i')):null];
    }
    return ['now'=>$stamp,'close'=>$close,'tables'=>$places];
}
function seatWalkIn($p,$clock=null){
    $id=value($p,'requestId',32);$key=value($p,'table',32);$end=value($p,'until',16);
    $guests=filter_var($p['guests']??null,FILTER_VALIDATE_INT);$table=roomLayout()[$key]??null;
    if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!preg_match('/^\d{4}-\d\d-\d\d (?:[01]\d|2[0-3]):[0-5]\d$/D',$end)||!$table)reject('invalid');
    parseDate(substr($end,0,10));
    if(!$guests||$guests<1||$guests>$table['seats'])reject('guests');
    return transaction(function()use($id,$key,$end,$guests,$clock,$table){
        $prior=one('SELECT b.table_key,b.end_at,d.guests,w.booking FROM bookings b LEFT JOIN walk_ins w ON w.booking=b.id LEFT JOIN booking_details d ON d.booking_id=b.id WHERE b.id=?',[$id]);
        if($prior){
            if(!$prior['booking']||$prior['table_key']!==$key||$prior['end_at']!==$end||(int)$prior['guests']!==$guests)reject('invalid',409);
            return ['id'=>$id];
        }
        $info=walkInAvailability($clock??venueNow());$start=$info['now'];$place=$info['tables'][$key];
        if(!$info['close']||$end>$info['close'])reject('closed',409);
        if($end<=$start)reject('past',409);
        if($place['busy']||$end>$place['until'])reject('overlap',409);
        query("INSERT INTO bookings(id,label,table_key,start_at,end_at,note) VALUES(?,?,?,?,?,'')",[$id,$table['label'],$key,$start,$end]);
        query('INSERT INTO booking_details(booking_id,guests) VALUES(?,?)',[$id,$guests]);
        query("INSERT INTO visit_state(booking,status) VALUES(?,'arrived')",[$id]);
        query('INSERT INTO walk_ins(booking) VALUES(?)',[$id]);
        return ['id'=>$id];
    });
}
