<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

// One Moscow service night. Keep the saved weekly schedule and explicit closures intact.
const NEW_YEAR_START='2026-12-31 18:00';
const NEW_YEAR_END='2027-01-01 06:00';

function venueNow(){return new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow'));}
function weeklyHours(){
    $row=one("SELECT v FROM venue_settings WHERE k='hours'");
    if($row)return json_decode($row['v'],true);
    return array_fill(0,7,['11:00','23:00']);
}
function saveHours($p){
    $week=$p['week']??null;
    if(!is_array($week)||array_keys($week)!==range(0,6))reject('invalid');
    foreach($week as $day){
        if($day===null)continue;
        if(!is_array($day)||array_keys($day)!==[0,1])reject('invalid');
        foreach($day as $time)if(!is_string($time)||!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time))reject('invalid');
    }
    query("INSERT INTO venue_settings(k,v) VALUES('hours',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v",[json_encode($week)]);
    return ['ok'=>true];
}
function openingWindows($week,$start,$end){
    if($week===null)return [[$start,$end]];
    $windows=[];
    $origin=parseDate(substr($start,0,10))->modify('-1 day');
    for($date=$origin;$date->format('Y-m-d')<=substr($end,0,10);$date=$date->modify('+1 day')){
        $shift=$week[(int)$date->format('N')-1];if($shift===null)continue;
        if($date->format('Y-m-d')===substr(NEW_YEAR_START,0,10)){
            $a=NEW_YEAR_START;$b=NEW_YEAR_END;
        }else{
            [$open,$close]=$shift;
            $a=$date->format('Y-m-d').' '.$open;
            $b=($close<=$open?$date->modify('+1 day'):$date)->format('Y-m-d').' '.$close;
        }
        $last=count($windows)-1;
        if($last>=0 && $windows[$last][1]>=$a)$windows[$last][1]=max($windows[$last][1],$b);
        else $windows[]=[$a,$b];
    }
    return $windows;
}
function duringHours($start,$end){
    foreach(openingWindows(weeklyHours(),$start,$end) as [$a,$b])if($a<=$start && $end<=$b)return true;
    return false;
}
// The venue allocates a service window internally. Guests choose only arrival.
function reservationEnd($start){
    return (new DateTimeImmutable($start,new DateTimeZone('Europe/Moscow')))->modify('+2 hours')->format('Y-m-d H:i');
}
function nextVisitSlot(DateTimeImmutable $now){
    $start=$now->setTimestamp((int)(ceil(($now->getTimestamp()+60)/1800)*1800));
    $stamp=$start->format('Y-m-d H:i');
    foreach(openingWindows(weeklyHours(),$stamp,$start->modify('+7 days')->format('Y-m-d H:i')) as [$open,$close]){
        $from=max($stamp,$open);
        if($from>=$close)continue;
        return ['date'=>substr($from,0,10),'from'=>substr($from,11)];
    }
    return null;
}
function hoursInfo(){
    $week=weeklyHours();$now=venueNow();$stamp=$now->format('Y-m-d H:i');$next=null;$open=false;
    if($week!==null)foreach(openingWindows($week,$stamp,$now->modify('+8 days')->format('Y-m-d H:i')) as [$a,$b]){
        if($b<=$stamp)continue;
        $open=$a<=$stamp;$next=$open?$b:$a;break;
    }
    return ['week'=>$week,'open'=>$open,'next'=>$next];
}
function occupiedPeriods($start,$end,$except=''){
    return query("SELECT b.id,b.label,b.start_at,coalesce(s.ended_at,b.end_at) AS end_at FROM bookings b
        LEFT JOIN visit_state s ON s.booking=b.id WHERE b.start_at<? AND coalesce(s.ended_at,b.end_at)>?
        AND coalesce(s.status,'booked')<>'absent' AND b.id<>? ORDER BY b.start_at",[$end,$start,$except])->fetchAll();
}
function suggestPlaces($p){
    [$start,$end]=visitPeriod($p);$layout=roomLayout();$preferred=value($p,'table',32);
    $guests=filter_var($p['guests']??null,FILTER_VALIDATE_INT);
    if(!isset($layout[$preferred])||!$guests||$guests<1||$guests>6)reject('invalid');
    $zone=new DateTimeZone('Europe/Moscow');
    $a=new DateTimeImmutable($start,$zone);
    $from=max($start,venueNow()->format('Y-m-d H:i'));
    $limit=$a->modify('+7 days')->format('Y-m-d H:i');
    if($from>$limit)return ['options'=>[]];
    $spans=openingWindows(weeklyHours(),$from,$limit);$occupied=[];
    foreach(occupiedPeriods($from,$limit) as $row)$occupied[bookingTableKey($row['label'])][]=$row;
    $options=[];
    foreach($layout as $id=>$table){
        if($table['seats']<$guests)continue;
        foreach($spans as [$open,$close]){
            $cursor=max($from,$open);$stop=min($close,$limit);
            $finish=static function($s)use($close){return min($close,reservationEnd($s));};
            foreach($occupied[$id]??[] as $busy){
                if($busy['end_at']<=$cursor)continue;
                if($busy['start_at']>=$finish($cursor))break;
                $cursor=$busy['end_at'];
            }
            $until=$finish($cursor);
            if($cursor>=$stop || $until>$stop)continue;
            $options[]=['table'=>$id,'label'=>$table['label'],'start'=>$cursor,'seats'=>$table['seats']];
            break;
        }
    }
    usort($options,static function($a,$b){return [$a['start'],$a['seats'],$a['label']]<=>[$b['start'],$b['seats'],$b['label']];});
    $visible=array_slice($options,0,3);
    foreach($options as $o)if($o['table']===$preferred&&!in_array($o,$visible,true)){
        if(count($visible)===3)array_pop($visible);
        $visible[]=$o;
    }
    return ['options'=>$visible];
}
function changeVisitStatus($p){
    $id=value($p,'id',40);$next=value($p,'status',12);
    if(!in_array($next,['arrived','done','absent'],true))reject('invalid');
    return transaction(function()use($id,$next){
        $row=one("SELECT b.label,b.start_at,b.end_at,coalesce(s.status,'booked') AS status FROM bookings b LEFT JOIN visit_state s ON s.booking=b.id WHERE b.id=?",[$id]);
        if(!$row)reject('missing',404);
        if($row['status']===$next)return ['ok'=>true];
        $now=venueNow()->format('Y-m-d H:i');
        $allowed=$next==='done'?$row['status']==='arrived':$row['status']==='booked';
        if(!$allowed||$now<$row['start_at']||($next==='arrived' && $now>=$row['end_at']))reject('invalid',409);
        $ended=$next==='done'?min($row['end_at'],$now):null;
        query('INSERT INTO visit_state(booking,status,ended_at) VALUES(?,?,?) ON CONFLICT(booking) DO UPDATE SET status=excluded.status, ended_at=excluded.ended_at',[$id,$next,$ended]);
        if($next==='done'||$next==='absent')notifyReleasedPlace($row['label']);
        return ['ok'=>true];
    });
}
