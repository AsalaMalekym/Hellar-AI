<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }

// One row per visit, independent of login IDs. Do not retain request URLs, IP or User-Agent.
function trafficSchema() {
    static $ready=false;
    if($ready)return;
    db()->exec("CREATE TABLE IF NOT EXISTS traffic_visits(
        id TEXT PRIMARY KEY, day TEXT NOT NULL, source TEXT NOT NULL,
        mobile INTEGER NOT NULL, views INTEGER NOT NULL DEFAULT 0,
        hall INTEGER NOT NULL DEFAULT 0, phone INTEGER NOT NULL DEFAULT 0,
        telegram INTEGER NOT NULL DEFAULT 0, vk INTEGER NOT NULL DEFAULT 0,
        route INTEGER NOT NULL DEFAULT 0, bookings INTEGER NOT NULL DEFAULT 0
    );
    CREATE INDEX IF NOT EXISTS traffic_by_day ON traffic_visits(day)");
    $ready=true;
}
function trafficCounter() {
    // An explicit empty setting disables the site default without changing the release.
    $id=one("SELECT v FROM venue_settings WHERE k='metrika'")['v']??'115090356';
    return preg_match('/^[1-9][0-9]{0,11}$/D',$id)?$id:'';
}
function trafficSetCounter($p) {
    $id=$p['counter']??null;
    if(!is_string($id)||($id!==''&&!preg_match('/^[1-9][0-9]{0,11}$/D',$id)))reject('invalid');
    query("INSERT INTO venue_settings(k,v) VALUES('metrika',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v",[$id]);
    return ['counter'=>$id];
}
function trafficExcludeAdmin() {
    if(!isset($_SESSION['traffic']))return;
    $s=$_SESSION['traffic'];
    unset($_SESSION['traffic']);
    try{
        trafficSchema();
        if(($s['last']??0)>time()-1800)query('DELETE FROM traffic_visits WHERE id=? AND bookings=0',[$s['id']]);
    }catch(Throwable $e){ /* An optional report cannot interrupt sign-in. */ }
}
function trafficRecord($event,$source='unknown') {
    if(($_SERVER['HTTP_DNT']??'')==='1'||($_SERVER['HTTP_SEC_GPC']??'')==='1')return;
    $ua=$_SERVER['HTTP_USER_AGENT']??'';
    if($ua===''||preg_match('/bot|crawl|spider|slurp|headless|lighthouse|uptime|monitor|preview|python|curl|wget|shishka release|facebookexternalhit/i',$ua))return;
    $sources=['vk','telegram','yandex','google','maps','direct','external'];
    if(!in_array($source,$sources,true))$source='unknown';
    $now=time();
    $day=venueNow()->format('Y-m-d');
    $s=$_SESSION['traffic']??[];
    trafficSchema();
    if(($s['last']??0)<=$now-1800||($s['day']??'')!==$day){
        $s=['id'=>bin2hex(random_bytes(16)),'day'=>$day];
        query('DELETE FROM traffic_visits WHERE day<?',[venueNow()->modify('-89 days')->format('Y-m-d')]);
    }
    $mobile=preg_match('/Android|Mobile|iPhone|iPad/i',$ua)?1:0;
    $fields=['page'=>'views','hall'=>'hall','phone'=>'phone','telegram'=>'telegram','vk'=>'vk','route'=>'route','booking'=>'bookings'];
    if(!isset($fields[$event]))reject('invalid');
    $col=$fields[$event];
    // Only bookings count repeatedly. Interactions show visits with at least one click.
    $next=in_array($col,['views','bookings'],true)?$col.'+1':'1';
    query("INSERT INTO traffic_visits(id,day,source,mobile,$col) VALUES(?,?,?,?,1)
        ON CONFLICT(id) DO UPDATE SET $col=$next,source=CASE WHEN source='unknown' THEN excluded.source ELSE source END",
        [$s['id'],$day,$source,$mobile]);
    $s['last']=$now;
    $_SESSION['traffic']=$s;
}
function trafficEvent($p,$user) {
    $event=$p['event']??null;
    if(!in_array($event,['page','hall','phone','vk','telegram','route'],true))reject('invalid');
    if((int)($user['admin']??0)===1){trafficExcludeAdmin();return ['ok'=>true];}
    limitAttempts('traffic',180,600);
    trafficRecord($event,$p['source']??'unknown');
    return ['ok'=>true];
}
function trafficReport($period) {
    if(!in_array($period,['1','7','30'],true))reject('invalid');
    trafficSchema();
    $now=venueNow();
    $start=$now->modify('-'.((int)$period-1).' days');
    $bounds=[$start->format('Y-m-d'),$now->format('Y-m-d')];
    $columns='count(*) AS visits,sum(views) AS views,sum(mobile) AS mobile,sum(hall) AS hall,
              sum(phone) AS phone,sum(telegram) AS telegram,sum(vk) AS vk,sum(route) AS route,
              sum(bookings) AS bookings,sum(bookings>0) AS converted';
    $where=' FROM traffic_visits WHERE day BETWEEN ? AND ? ';
    $series=[];
    for($i=0;$i<(int)$period;$i++) {
        $day=$start->modify("+$i days")->format('Y-m-d');
        $series[$day]=['day'=>$day,'visits'=>0,'hall'=>0,'bookings'=>0];
    }
    foreach(query("SELECT day,count(*) visits,sum(hall) hall,sum(bookings) bookings $where GROUP BY day",$bounds) as $row){
        $series[$row['day']]=$row;
    }
    $total=array_map('intval',one("SELECT $columns $where",$bounds));
    $sources=query("SELECT source, count(*) visits $where GROUP BY source ORDER BY visits DESC,source",$bounds)->fetchAll();
    return ['totals'=>$total,'days'=>array_values($series),'sources'=>$sources,'counter'=>trafficCounter(),
        'firstDay'=>one('SELECT min(day) start FROM traffic_visits')['start']??null,
        'updated'=>$now->format('H:i')];
}
