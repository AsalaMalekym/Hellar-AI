<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')||!getenv('SHISHKA_PRIVATE_DIR'))exit(2);
require_once __DIR__.'/../public/api/traffic.php';
(function(){
    $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0 (Android; Mobile)';
    $_SESSION=[];
    assert(trafficReport('7')['totals']['visits']===0);
    foreach(['page','page','phone','phone','vk','telegram','route','hall'] as $event){
        trafficEvent(['event'=>$event,'source'=>$event==='page'?'telegram':'direct'],null);
    }
    trafficRecord('booking');
    trafficRecord('booking');
    $r=trafficReport('30');
    $t=$r['totals'];
    assert(count($r['days'])===30 && $t['visits']===1 && $t['views']===2 && $t['mobile']===1);
    assert($r['sources'][0]['source']==='telegram' && $t['phone']===1 && $t['route']===1 && $t['hall']===1 && $t['telegram']===1 && $t['vk']===1);
    assert($t['bookings']===2 && $t['converted']===1 && $r['days'][29]['bookings']==2);
    foreach(['booking','bad'] as $event){
        try{trafficEvent(['event'=>$event],null);throw new Exception('invalid event accepted');}
        catch(ApiException $e){assert($e->getMessage()==='invalid');}
    }
    $_SESSION['traffic']['last']-=1801;
    trafficEvent(['event'=>'page'],null);
    assert(trafficReport('1')['totals']['visits']===2);
    trafficEvent(['event'=>'page'],['admin'=>1]);
    assert(trafficReport('1')['totals']['visits']===1);
    $_SERVER['HTTP_USER_AGENT']='ExampleBot';
    trafficEvent(['event'=>'page'],null);
    $_SERVER['HTTP_USER_AGENT']='Mozilla/5.0';
    $_SERVER['HTTP_DNT']='1';
    trafficEvent(['event'=>'page'],null);
    unset($_SERVER['HTTP_DNT']);
    assert(trafficReport('1')['totals']['visits']===1);
    assert(trafficCounter()==='115090356');
    trafficSetCounter(['counter'=>'12345678']);
    assert(trafficCounter()==='12345678');
    try{trafficSetCounter(['counter'=>'1example']);throw new Exception('invalid counter accepted');}
    catch(ApiException $e){assert($e->getMessage()==='invalid');}
    trafficSetCounter(['counter'=>'']);
    assert(trafficCounter()==='');
    query('DELETE FROM traffic_visits WHERE id=?',[one('SELECT id FROM traffic_visits LIMIT 1')['id']]);
    $_SESSION=[];
    echo "Verified visit windows, sources, contacts, repeat bookings, filters and analytics settings.\n";
})();
