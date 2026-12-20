<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

function tgHookSecret(array $cfg):string{
    return hash_hmac('sha256','shishka.shop/booking/webhook/v1',$cfg['token']);
}

// Only called by the existing authenticated host timer. Never print API responses.
function installGuestBot():void{
    $cfg=bookingTelegramConfig();
    if(!$cfg)return;
    $version=hash_hmac('sha256','private-bookings-v1',$cfg['token']);
    $prev=one("SELECT v FROM venue_settings WHERE k='guest_bot_version'");
    if(($prev['v']??'')===$version)return;
    if(!is_file(__DIR__.'/tg-guest.php') || !is_file(__DIR__.'/tg-inbox.php') || !is_file(__DIR__.'/telegram-hook.php'))return;
    $url='https://shishka.shop/api/telegram-hook.php';
    $me=telegramRequest($cfg,'getMe');
    if(strtolower($me['username']??'')!=='shishkashopryazanbookingbot')throw new RuntimeException();
    $existing=telegramRequest($cfg,'getWebhookInfo');
    if(!empty($existing['url']) && $existing['url']!==$url)throw new RuntimeException();
    if(telegramRequest($cfg,'setWebhook',['url'=>$url,'secret_token'=>tgHookSecret($cfg),
       'max_connections'=>4,'allowed_updates'=>['message','callback_query']])!==true)throw new RuntimeException();
    if((telegramRequest($cfg,'getWebhookInfo')['url']??'')!==$url)throw new RuntimeException();
    $commands=[['command'=>'book','description'=>'Забронировать столик'],
        ['command'=>'my','description'=>'Посмотреть или отменить бронь'],
        ['command'=>'help','description'=>'Как работает бронирование']];
    telegramRequest($cfg,'setMyCommands',['scope'=>['type'=>'all_private_chats'],'commands'=>$commands]);
    telegramRequest($cfg,'setMyShortDescription',['short_description'=>'Бронь столиков в «Шишке» · Рязань, Краснорядская ул., 5. Выберите время и место прямо в Telegram.']);
    telegramRequest($cfg,'setMyDescription',['description'=>"«Шишка» · Рязань, Краснорядская ул., 5\n\nНажмите «Старт», выберите дату, число гостей, время и свободный столик. После подтверждения бронь появится на плане зала. Посмотреть или отменить её можно в разделе «Мои брони».\n\nВремя московское."]);
    query("INSERT INTO venue_settings(k,v) VALUES('guest_bot_version',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v",[$version]);
}
