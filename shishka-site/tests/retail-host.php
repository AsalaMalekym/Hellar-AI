<?php
if(PHP_SAPI!=='cli'||!getenv('SHISHKA_PRIVATE_DIR'))exit(2);
require_once __DIR__.'/../public/api/retail.php';
(function(){
    $cards=retailCards();$now=time();
    $base=['at'=>null,'items'=>[],'changes'=>[]];
    $r=['id'=>'raspberry','key'=>str_repeat('f',64),'price'=>320,'stopped'=>false];
    $feed=['at'=>$now-10,'rows'=>[$r]];
    $a=retailMerge($base,$feed,$cards,$now);
    assert($a['at']===$now-10 && $a['appliedAt']===$now);
    assert(retailMerge($a,$feed,$cards,$now+60)===$a);
    assert(count($a['items'])===1 && $a['items']['raspberry']['price']===320);
    $feed['at']=$now;
    $feed['rows'][0]['price']=345;
    $feed['rows'][0]['stopped']=true;
    $b=retailMerge($a,$feed,$cards,$now);
    assert($b['items']['raspberry']['price']===345 && $b['items']['raspberry']['stopped'] && count($b['changes'])===2);
    assert(retailMerge($base,$feed,$cards,$now)===$base);
    assert(retailMerge($b,$feed,$cards,$now)===$b);
    foreach([[],[$r,$r],[array_replace($r,['id'=>'internal'])],[array_replace($r,['price'=>0])],[array_replace($r,['key'=>str_repeat('a',64)])]] as $rows){
        assert(retailMerge($a,['at'=>$now,'rows'=>$rows],$cards,$now)===$a);
    }
    assert(retailMerge($a,$feed,$cards,$now+4000)===$a);
    transaction(static function()use($b){
        query("INSERT INTO venue_settings(k,v) VALUES('retail_v1',?)",[json_encode($b)]);
        assert(retailPublic($asOf)===['raspberry'=>[345,true]]);
        assert($asOf===$b['at']);
        assert(retailAdmin()['appliedAt']===$b['appliedAt']);
        assert(!isset(retailPublic()['workflowRepo']));
        $stale=$b;
        unset($stale['appliedAt']);
        $stale['at']=time()-3605;
        query("UPDATE venue_settings SET v=? WHERE k='retail_v1'",[json_encode($stale)]);
        assert(retailPublic($asOf)===['raspberry'=>[345,false]]);
        assert($asOf===$stale['at']);
        assert(retailAdmin()['appliedAt']===null && retailAdmin()['age']>3600);
        assert(strpos(json_encode(retailAdmin()),str_repeat('f',64))===false);
        query("DELETE FROM venue_settings WHERE k='retail_v1'");
        assert(retailPublic($asOf)===[] && $asOf===null);
    });
    echo "Verified scoped Retail bindings, price changes, stop flags and rollback on invalid feeds.\n";
})();
