<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

// No credentials are published with the site. Provision once, outside the document root.
function bookingTelegramFile():string{
    return privateDir().'/booking-telegram.json';
}

function bookingTelegramValid(array $config):bool{
    return is_string($config['token']??null) && is_string($config['chat']??null)
        && preg_match('/^[1-9][0-9]{4,15}:[A-Za-z0-9_-]{30,100}$/D',$config['token'])
        && preg_match('/^-[1-9][0-9]{4,15}$/D',$config['chat']);
}

function bookingTelegramConfig():?array{
    $file=bookingTelegramFile();
    if(!is_file($file))return null;
    $config=json_decode((string)@file_get_contents($file),true);
    if(!is_array($config)||!bookingTelegramValid($config))throw new RuntimeException('Invalid booking notification settings');
    return $config;
}

function telegramRequest(array $config,string $method,array $params=[]){
    if(!bookingTelegramValid($config)||!in_array($method,['getMe','getChat','sendMessage','editMessageText','answerCallbackQuery','getChatAdministrators','getChatMember','pinChatMessage','getChatMemberCount','setMyDescription','setMyShortDescription','setMyCommands','setWebhook','getWebhookInfo'],true))throw new InvalidArgumentException();
    // Never log a request URL, response body, exception or trace containing bot credentials.
    $endpoint='https://api.telegram.org/bot'.$config['token'].'/'.$method;
    $response=remoteJson($endpoint,$params?:null);
    if(($response['ok']??null)!==true||!isset($response['result']))throw new RuntimeException('Delivery not confirmed');
    return $response['result'];
}

function bookingTelegramCall(array $config,string $method,array $params):array{
    $result=telegramRequest($config,$method,$params);
    if(!is_array($result))throw new RuntimeException('Unexpected Telegram reply');
    return $result;
}

function bookingTelegramPrivateGroup(array $config,array $chat):bool{
    return (string)($chat['id']??'')===$config['chat']
        && in_array($chat['type']??'',['group','supergroup'],true)
        && empty($chat['username']) && empty($chat['active_usernames']);
}

function sendBookingTelegram(array $config,string $text):bool{
    // Do not continue delivering if the group has been made public.
    $chat=bookingTelegramCall($config,'getChat',['chat_id'=>$config['chat']]);
    if(!bookingTelegramPrivateGroup($config,$chat))return false;
    $message=bookingTelegramCall($config,'sendMessage',[
        'chat_id'=>$config['chat'],'text'=>$text,'protect_content'=>true,
        'link_preview_options'=>['is_disabled'=>true]
    ]);
    return isset($message['message_id']) && (string)($message['chat']['id']??'')===$config['chat'];
}
