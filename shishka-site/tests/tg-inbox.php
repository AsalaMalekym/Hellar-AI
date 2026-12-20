<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'||!defined('SHISHKA_API')||!getenv('SHISHKA_PRIVATE_DIR'))exit(2);
require_once __DIR__.'/../public/api/tg-inbox.php';
require_once __DIR__.'/../public/api/tg-config.php';
require_once __DIR__.'/../public/api/tg-enrol.php';
(function(){
    $msg=['from'=>['id'=>916123,'username'=>'guest_test'],'chat'=>['id'=>916123,'type'=>'private'],'text'=>'/start','message_id'=>7];
    $update=['update_id'=>34,'message'=>$msg];
    $i=tgPrivateInput($update,'12345');
    assert($i['name']==='@guest_test' && $i['id']==='916123');
    assert(tgAcceptUpdate($i) && !tgAcceptUpdate($i));
    $visitor=tgPrivateUser($i);
    assert($visitor['id']==='tg:916123'&&!$visitor['admin']&&!filter_var($visitor['login'],FILTER_VALIDATE_EMAIL));
    $update['message']['chat']['type']='group';
    assert(tgPrivateInput($update,'12345')===null);
    $cb=['update_id'=>35,'callback_query'=>['id'=>'callback','from'=>['id'=>916123],'data'=>'my',
        'message'=>['message_id'=>9,'chat'=>$msg['chat'],'from'=>['id'=>12345,'is_bot'=>true]]]];
    $in=tgPrivateInput($cb,'12345');
    assert($in['name']==='Telegram ID 916123'&&$in['data']==='my');
    assert(tgPrivateInput($cb,'23456')===null);
    $cb['callback_query']['from']['id']=12;
    assert(tgPrivateInput($cb,'12345')===null);
    assert(!tgStaffAddress('other@example.invalid'));
    assert(!tgStaffCreator([['status'=>'administrator','user'=>['id'=>916123]]],'916123'));
    assert(tgStaffCreator([['status'=>'creator','user'=>['id'=>916123]]],'916123'));
    assert(tgEnrolStaff(["chat"=>"-1234567","token"=>"12345:x"],array_replace($i,['data'=>'/staff other@example.invalid']))===null);
    assert(tgEnrolStaff(["chat"=>"-1234567","token"=>"12345:x"],array_replace($in,['data'=>'staff:group:'.str_repeat('a',24)]))===null);
    $fake=['chat'=>'-1234567','token'=>'12345:x'];
    assert(tgPrepareStaff($fake,'916123','guest@example.invalid','-1234567')===null);
    assert(tgEnrolStaff($fake,['id'=>'916123','callback'=>null,'data'=>'staff:group:'.str_repeat('a',24)])===null);
    assert(tgStaffAction($fake,['id'=>'916123','callback'=>'cb','data'=>'staff:private:'.str_repeat('b',24)],null)===null);
    assert(strlen(tgHookSecret(['token'=>'test']))===64);
    echo "Passed private chat routing, deduplication, identity isolation and staff restrictions.\n";
})();
