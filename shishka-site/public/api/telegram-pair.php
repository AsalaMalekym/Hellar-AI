<?php
// Short-lived delivery of a *prompt* to the existing owner. This page cannot
// accept a credential, set a password, issue a session or change an existing user.
declare(strict_types=1);
define('SHISHKA_API',true);
ini_set('display_errors','0');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
function closePairing():void{http_response_code(404);exit;}
if(time()>strtotime('2026-12-21 04:00 UTC'))closePairing();
require __DIR__.'/core.php';
require __DIR__.'/telegram-client.php';
require __DIR__.'/tg-enrol.php';
require __DIR__.'/tg-guest.php';
try{
    $cfg=bookingTelegramConfig();
    if(!$cfg)closePairing();
    $state=json_decode(one("SELECT v FROM venue_settings WHERE k='venue-enrol-20261220'")['v']??'{}',true);
    if(!empty($state['done']))closePairing();
    sessionOpen();
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Шишка · Настройка уведомлений</title><h1>Шишка · Настройка уведомлений</h1>';
    if($_SERVER['REQUEST_METHOD']==='GET'){
        echo '<p>Проверка закрытой группы и подготовка учётной записи. Выдать пароль может только владелец группы в личном чате с ботом.</p>',
            '<form method="post" autocomplete="off"><input type="hidden" name="csrf" value="'.htmlspecialchars($_SESSION['csrf']).'">',
            '<p><label>Почта администратора <input name="email" type="email" required></label></p>',
            '<p><label>Номер супергруппы <input name="group" required></label></p>',
            '<button>Проверить привязку и отправить запрос владельцу</button></form></html>';
        exit;
    }
    if($_SERVER['REQUEST_METHOD']!=='POST'||($_SERVER['HTTP_ORIGIN']??'')!=='https://shishka.shop'||
        !hash_equals($_SESSION['csrf'],$_POST['csrf']??''))exit;
    session_write_close();
    limitAttempts('tg-move',6,600);
    $email=strtolower(value($_POST,'email'));
    $group=value($_POST,'group',25);
    $bot=explode(':',$cfg['token'])[0];
    if(!tgStaffAddress($email)||!hash_equals('170e2b29999cdfe3fd2c0b1b63e97dd3282f20bffb53c688615f1d61c7387aa6',
        hash('sha256',$bot.':'.$group)))throw new RuntimeException();
    $lock=fopen(privateDir().'/pair-prompt.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException();
    $target=['chat_id'=>$group];
    $chat=telegramRequest($cfg,'getChat',$target);
    if((string)$chat['id']!==$group || $chat['type']!=='supergroup'||!empty($chat['username'])||!empty($chat['active_usernames'])||
       $chat['title']!=='Шишка | Брони с сайта')throw new RuntimeException();
    $creator='';
    foreach(telegramRequest($cfg,'getChatAdministrators',$target) as $entry){
        if($entry['status']==='creator'&&empty($entry['user']['is_bot']))$creator=(string)$entry['user']['id'];
    }
    // Only the independently verified, previously contacted Telegram creator can receive this prompt.
    if(!$creator||!hash_equals('f3a71aee46204ae6cb57fccf9a43752d8eb4e4126dc122bce70510b987246a38',
       hash('sha256','shishka.creator.20261220.'.$creator))||!one("SELECT id FROM users WHERE id=? AND login=? AND admin=0",['tg:'.$creator,'tg:'.$creator])){
        echo '<p>Получатель запроса не подтверждён. Требуется команда владельца в чате с ботом.</p>';exit;
    }
    $prior=one("SELECT v FROM venue_settings WHERE k='tg-prompt-sent'");
    if(!$prior){
        $prompt=tgPrepareStaff($cfg,$creator,$email,$group);
        if(!$prompt||empty($prompt['reply_markup']))throw new RuntimeException();
        $receipt=telegramRequest($cfg,'sendMessage',['chat_id'=>$creator,'protect_content'=>true]+$prompt);
        if(empty($receipt['message_id'])||(string)$receipt['chat']['id']!==$creator)throw new RuntimeException();
        query("INSERT INTO venue_settings(k,v) VALUES('tg-prompt-sent',?)",[(string)time()]);
    }
    $state=json_decode(one("SELECT v FROM venue_settings WHERE k='venue-enrol-20261220'")['v']??'{}',true);
    if(empty($state['members'])||bookingTelegramConfig()['chat']!==$group)throw new RuntimeException();
    echo '<p>Привязка закрытой супергруппы подтверждена. Участников — '.(int)$state['members'].'.</p>',
        '<p>'.(!empty($state['new'])?'Аккаунт администратора создан.':'Учётная запись уже была зарегистрирована. Существующий пароль не изменён.').'</p>',
        '<p>Запрос доставлен владельцу в личный чат. Пароль не выдан.</p>';
    $me=telegramRequest($cfg,'getChatMember',$target+['user_id'=>(int)$bot]);
    echo '<p>'.(!empty($me['can_pin_messages'])?'Бот может закрепить сообщение.':'Закрепление доступно через администратора группы.').'</p></html>';
}catch(Throwable $e){echo '<p>Проверка не завершена. Пароль не выдавался.</p>';}
