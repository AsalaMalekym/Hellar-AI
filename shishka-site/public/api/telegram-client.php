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

// No Telegram descriptions, request URLs or response bodies in exceptions or logs.
final class BookingTelegramFailure extends RuntimeException{
    public $retryAfter;
    public $migration;
    public function __construct(string $reason,int $retryAfter=0,?string $migration=null){
        parent::__construct($reason);
        $this->retryAfter=$retryAfter;
        $this->migration=$migration;
    }
}

function telegramResponse(int $status,$raw){
    if(!is_string($raw)||$status===0)throw new BookingTelegramFailure('network');
    $data=json_decode($raw,true,64,JSON_BIGINT_AS_STRING);
    if($status===200&&($data['ok']??null)===true&&isset($data['result']))return $data['result'];
    $params=$data['parameters']??[];
    $moved=(string)($params['migrate_to_chat_id']??'');
    if(preg_match('/^-[1-9][0-9]{4,15}$/D',$moved))throw new BookingTelegramFailure('migrated',0,$moved);
    $code=(int)($data['error_code']??$status);
    if($code===429)throw new BookingTelegramFailure('rate_limited',max(1,(int)($params['retry_after']??90)));
    if($code===401)throw new BookingTelegramFailure('unauthorized');
    if($code===403)throw new BookingTelegramFailure('forbidden');
    if($code===400)throw new BookingTelegramFailure('rejected');
    throw new BookingTelegramFailure($code>=500?'unavailable':'invalid_response');
}

function telegramRequest(array $config,string $method,array $params=[]){
    if(!bookingTelegramValid($config)||!in_array($method,['getMe','getChat','sendMessage','editMessageText','answerCallbackQuery','getChatAdministrators','getChatMember','pinChatMessage','getChatMemberCount','setMyDescription','setMyShortDescription','setMyCommands','setWebhook','getWebhookInfo'],true))throw new InvalidArgumentException();
    // Never log a request URL, response body, exception or trace containing bot credentials.
    $endpoint='https://api.telegram.org/bot'.$config['token'].'/'.$method;
    // Reuse connections only for lookups. On a reused connection libcurl can
    // transparently replay a POST when the peer drops the response.
    $lookup=in_array($method,['getMe','getChat','getChatMember','getChatMemberCount'],true);
    static $ch=null;
    if(!$ch)$ch=curl_init($endpoint);
    if(!$ch)throw new BookingTelegramFailure('network');
    curl_reset($ch);
    if(!curl_setopt_array($ch,[
        CURLOPT_URL=>$endpoint,CURLOPT_RETURNTRANSFER=>true,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
        CURLOPT_FRESH_CONNECT=>!$lookup,CURLOPT_CONNECTTIMEOUT=>4,CURLOPT_TIMEOUT=>10,
        CURLOPT_HTTPHEADER=>['Content-Type: application/json'],
        CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode((object)$params,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)
    ]))throw new BookingTelegramFailure('network');
    $raw=curl_exec($ch);
    // Retry transport failures of read-only lookups once. A lost send receipt
    // is never grounds to issue a second sendMessage in the same attempt.
    if($raw===false&&$lookup){
        $raw=curl_exec($ch);
    }
    return telegramResponse((int)curl_getinfo($ch,CURLINFO_RESPONSE_CODE),$raw);
}

function bookingTelegramCall(array $config,string $method,array $params):array{
    $result=telegramRequest($config,$method,$params);
    if(!is_array($result))throw new BookingTelegramFailure('invalid_response');
    return $result;
}

function bookingTelegramPrivateGroup(array $config,array $chat):bool{
    return (string)($chat['id']??'')===$config['chat']
        && in_array($chat['type']??'',['group','supergroup'],true)
        && empty($chat['username']) && empty($chat['active_usernames']);
}

// Same bot and upgraded private staff group verified during initial setup.
function bookingTelegramPinned(array $config):bool{
    $bot=explode(':',$config['token'])[0];
    return hash_equals('170e2b29999cdfe3fd2c0b1b63e97dd3282f20bffb53c688615f1d61c7387aa6',hash('sha256',$bot.':'.$config['chat']));
}

function bookingTelegramCheck(array $config):void{
    $target=['chat_id'=>$config['chat']];
    if(!bookingTelegramPinned($config)){
        // A read of the bot's own membership can succeed on an inactive basic
        // group. getChatMemberCount also reports a migrated destination.
        try{telegramRequest($config,'getChatMemberCount',$target);}
        catch(BookingTelegramFailure $e){
            if($e->getMessage()!=='forbidden')throw $e;
        }
        throw new BookingTelegramFailure('route_mismatch');
    }
    $chat=bookingTelegramCall($config,'getChat',$target);
    if(!bookingTelegramPrivateGroup($config,$chat))throw new BookingTelegramFailure('not_private');
    $bot=(int)explode(':',$config['token'])[0];
    $member=bookingTelegramCall($config,'getChatMember',$target+['user_id'=>$bot]);
    $role=$member['status']??'';
    if(($member['user']['id']??null)!==$bot||empty($member['user']['is_bot'])||
       !in_array($role,['administrator','member','restricted'],true)||
       ($role==='restricted'&&(empty($member['is_member'])||empty($member['can_send_messages'])))||
       ($role==='member'&&isset($chat['permissions'])&&empty($chat['permissions']['can_send_messages'])))
        throw new BookingTelegramFailure('forbidden');
}

function sendBookingTelegram(array $config,string $text):bool{
    // The guest-request path must use the same pinned destination as the worker.
    if(!bookingTelegramPinned($config))throw new BookingTelegramFailure('route_mismatch');
    // Do not continue delivering if the group has been made public.
    $chat=bookingTelegramCall($config,'getChat',['chat_id'=>$config['chat']]);
    if(!bookingTelegramPrivateGroup($config,$chat))throw new BookingTelegramFailure('not_private');
    $message=bookingTelegramCall($config,'sendMessage',[
        'chat_id'=>$config['chat'],'text'=>$text,'protect_content'=>true,
        'link_preview_options'=>['is_disabled'=>true]
    ]);
    return isset($message['message_id']) && (string)($message['chat']['id']??'')===$config['chat'];
}
