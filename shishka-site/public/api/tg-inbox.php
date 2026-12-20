<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

// Do not process staff group traffic, arbitrary third-party chats or forwarded commands.
function tgPrivateInput(array $u,string $bot):?array{
    $cb=$u['callback_query']??null;
    $m=$cb['message']??$u['message']??null;
    $from=$cb['from']??$m['from']??null;
    $id=(string)($from['id']??'');
    if(!is_int($u['update_id']??null)||!is_array($m)||!is_array($from)||!empty($from['is_bot'])||
       ($m['chat']['type']??'')!=='private'||!preg_match('/^[1-9][0-9]{0,15}$/D',$id)||
       $id!==(string)($m['chat']['id']??'')||isset($m['forward_origin'])||isset($m['via_bot']))return null;
    if($cb!==null&&(!is_string($cb['id']??null)||!is_string($cb['data']??null)||strlen($cb['data'])>64||
        (string)($m['from']['id']??'')!==$bot||empty($m['message_id'])))return null;
    $username=$from['username']??'';
    $name=is_string($username)&&preg_match('/^[A-Za-z0-9_]{1,32}$/D',$username)?'@'.$username:'Telegram ID '.$id;
    return ['id'=>$id,'name'=>$name,'update'=>$u['update_id'],'message'=>$m['message_id']??0,
        'callback'=>$cb['id']??null,'data'=>trim((string)($cb['data']??$m['text']??''))];
}

function tgPrivateUser(array $input):array{
    $key='tg:'.$input['id'];
    // Not an email. This guest identity is inaccessible via web login or email recovery.
    query("INSERT INTO users(id,login,hash,name,theme,lang,currency,admin) VALUES(?,?,'!',?,'dark','ru','RUB',0)
        ON CONFLICT(id) DO UPDATE SET name=excluded.name WHERE users.admin=0 AND users.login=excluded.login",
        [$key,$key,$input['name']]);
    $who=one('SELECT id,login,name,admin FROM users WHERE id=? AND login=? AND admin=0',[$key,$key]);
    if(!$who)throw new RuntimeException();
    return $who;
}

function tgAcceptUpdate(array $input):bool{
    db()->exec('CREATE TABLE IF NOT EXISTS tg_delivered(id INTEGER PRIMARY KEY,stamp INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS tg_update_expiry ON tg_delivered(stamp)');
    return transaction(static function()use($input){
        $now=time();
        query('DELETE FROM tg_delivered WHERE stamp<?',[$now-172800]);
        if(!query('INSERT OR IGNORE INTO tg_delivered VALUES(?,?)',[$input['update'],$now])->rowCount())return false;
        $key=hash('sha256','tg-rate:'.$input['id']);
        $bucket=intdiv($now,60);
        query('INSERT INTO attempts(k,bucket,n) VALUES(?,?,1) ON CONFLICT(k) DO UPDATE SET
            n=CASE WHEN bucket=excluded.bucket THEN n+1 ELSE 1 END,bucket=excluded.bucket',[$key,$bucket]);
        return (int)one('SELECT n FROM attempts WHERE k=?',[$key])['n']<=60;
    });
}

function tgProcessInput(array $cfg,array $in):void{
    if(!tgAcceptUpdate($in))return;
    $isCallback=$in['callback']!==null;
    if($isCallback){
        try{telegramRequest($cfg,'answerCallbackQuery',['callback_query_id'=>$in['callback']]);}
        catch(Throwable $ignore){}
    }
    try{
        $reply=null;
        if(is_file(__DIR__.'/tg-enrol.php') && (strpos($in['data'],'/staff ')===0 || strpos($in['data'],'staff:')===0)){
            require_once __DIR__.'/tg-enrol.php';
            $reply=tgEnrolStaff($cfg,$in);
        }
        if(!$reply)$reply=tgGuestReply(tgPrivateUser($in),$in['data'],$isCallback);
    }catch(Throwable $e){
        error_log('Telegram booking action failed');
        $reply=tgVisitPage('Не удалось завершить действие. Проверьте раздел «Мои брони» перед повтором.');
    }
    $payload=['chat_id'=>$in['id'],'link_preview_options'=>['is_disabled'=>true]]+$reply;
    if($isCallback){
        try{telegramRequest($cfg,'editMessageText',$payload+['message_id'=>$in['message']]);return;}
        catch(Throwable $ignored){}
    }
    telegramRequest($cfg,'sendMessage',$payload);
}
