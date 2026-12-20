<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}
require_once __DIR__.'/stock.php';

// A local card is the publication allowlist. Do not copy upstream names, images or arbitrary fields.
function retailCards(){
    $js=file_get_contents(__DIR__.'/../catalog.js');
    if(!preg_match('/window\.shishkaMenu\s*=\s*(\[.*\])\s*;?\s*$/sD',$js,$m))reject('stock-format',503);
    $cards=json_decode($m[1],true,64,JSON_THROW_ON_ERROR);
    $map=[];
    foreach($cards as $card){
        $id=$card['id'];
        if(isset($map[$id]))reject('stock-format',503);
        if(is_int($card['price']))$map[$id]=$card;
    }
    return $map;
}
function retailState(){
    $raw=one("SELECT v FROM venue_settings WHERE k='retail_v1'");
    return $raw?json_decode($raw['v'],true,64,JSON_THROW_ON_ERROR):['at'=>null,'items'=>[],'changes'=>[]];
}
function retailMerge($old,$feed,$cards,$now){
    $at=$feed['at']??0;
    if(!is_int($at)||$at>$now+60||$at<$now-3600||$at<=($old['at']??0)||empty($feed['rows'])||!is_array($feed['rows']))return $old;
    $ids=[];$keys=[];$next=[];$log=$old['changes'];
    $bound=array_column($old['items'],'id','key');
    foreach($feed['rows'] as $row){
        $id=$row['id']??null;$key=$row['key']??null;$price=$row['price']??null;
        if(!is_string($id)||!is_string($key)||!preg_match('/^[a-f0-9]{64}$/D',$key)
          ||isset($keys[$key])||isset($ids[$id])||!is_int($price)||$price<1||$price>100000||!is_bool($row['stopped']??null))return $old;
        $ids[$id]=$keys[$key]=true;
        if(!isset($cards[$id]))continue;
        $card=$cards[$id];$prior=$old['items'][$id]??null;
        // Pin the scoped Saby ID on first exact match, never rebind on a name alone.
        if(isset($bound[$key])&&$bound[$key]!==$id)return $old;
        if(!$prior&&$price!==$card['price'])continue;
        if($prior&&($key!==$prior['key']||$prior['name']!==$card['name']))return $old;
        $before=$prior['price']??$card['price'];
        if($price>2*$before||2*$price<$before)return $old;
        $next[$id]=['id'=>$id,'name'=>$card['name'],'key'=>$key,'price'=>$price,'stopped'=>$row['stopped']];
        if(!$prior||$before!==$price||$row['stopped']!==$prior['stopped']){
            array_unshift($log,['at'=>$at,'name'=>$card['name'],'from'=>$prior?$before:null,'to'=>$price,'stopped'=>$row['stopped']]);
        }
    }
    foreach($old['items'] as $id=>$item)if(isset($cards[$id])&&!isset($next[$id]))return $old;
    if(!$next)return $old;
    // Keep source time for freshness and delivery checks. A replay must not reset either clock.
    return ['at'=>$at,'appliedAt'=>$now,'items'=>$next,'changes'=>array_slice($log,0,100)];
}
function retailApply(){
    $feed=stockReadFile('retail');
    if(!$feed)return;
    $cards=retailCards();
    transaction(static function()use($feed,$cards){
        $old=retailState();
        $new=retailMerge($old,$feed,$cards,time());
        if($new!==$old)query("INSERT INTO venue_settings(k,v) VALUES('retail_v1',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v",
            [json_encode($new,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
    });
}
function retailAdmin(){
    $state=retailState();$failure=stockReadFile('retail-problem');$feed=stockReadFile('retail');
    $last=$state['at'];$attempt=max($last??0,$failure['at']??0,$feed['at']??0);
    $code=$attempt>($last??0)?(($failure['at']??0)===$attempt?$failure['code']:'review'):null;
    return ['at'=>$last,'appliedAt'=>$state['appliedAt']??null,'age'=>$last?max(0,time()-$last):null,
        'attempt'=>$attempt,'code'=>$code,'count'=>count($state['items']),'changes'=>$state['changes'],
        'workflowRepo'=>'AsalaMalekym/Hellar-AI'];
}
function retailPublic(&$asOf=null){
    // Stamp and prices must describe the same accepted transaction, even during a refresh.
    $asOf=null;
    $state=retailState();$items=[];
    if(!$state['at'])return [];
    $cards=retailCards();
    foreach($state['items'] as $id=>$row){
        if(($cards[$id]['name']??null)!==$row['name'])continue;
        $items[$id]=[$row['price'],$row['stopped']&&$state['at']>=time()-3600];
    }
    if($items)$asOf=$state['at'];
    return $items;
}
