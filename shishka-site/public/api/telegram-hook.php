<?php
declare(strict_types=1);
define('SHISHKA_API',true);
ini_set('display_errors','0');
header('Cache-Control: no-store');
if(($_SERVER['REQUEST_METHOD']??'')!=='POST'||(int)($_SERVER['CONTENT_LENGTH']??0)>65536){http_response_code(404);exit;}
require_once __DIR__.'/core.php';
require_once __DIR__.'/telegram-client.php';
require_once __DIR__.'/tg-config.php';
try{
    $cfg=bookingTelegramConfig();
    if(!$cfg||!hash_equals(tgHookSecret($cfg),$_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN']??'')){http_response_code(404);exit;}
    require_once __DIR__.'/tg-inbox.php';
    $update=json_decode((string)file_get_contents('php://input',false,null,0,65537),true,32);
    $input=is_array($update)?tgPrivateInput($update,explode(':',$cfg['token'])[0]):null;
    if(!$input){http_response_code(200);exit;}
    require_once __DIR__.'/registration.php';
    require_once __DIR__.'/recovery.php';
    require_once __DIR__.'/bookings.php';
    require_once __DIR__.'/visit-tools.php';
    require_once __DIR__.'/seating.php';
    require_once __DIR__.'/tg-guest.php';
    $_SESSION=['csrf'=>''];
    tgProcessInput($cfg,$input);
    http_response_code(200);
}catch(Throwable $e){error_log('Guest bot request deferred');http_response_code(503);}
