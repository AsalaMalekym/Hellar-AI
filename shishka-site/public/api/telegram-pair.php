<?php
declare(strict_types=1);
// Temporary single-use enrollment. The bot's valid secret AND the exact preselected
// bot/group pair are required. No arbitrary bot, destination, message or URL is accepted.
define('SHISHKA_API',true);
ini_set('display_errors','0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; form-action 'self'; style-src 'unsafe-inline'; frame-ancestors 'none'; base-uri 'none'");
header('Referrer-Policy: same-origin');
require_once __DIR__.'/core.php';
require_once __DIR__.'/telegram-client.php';
function unavailable(){http_response_code(404);exit;}
if(($_SERVER['HTTP_HOST']??'')!=='shishka.shop'||time()>strtotime('2026-12-23 23:59 UTC'))unavailable();
try{
    $file=bookingTelegramFile();
    if(is_file($file))unavailable();
    $method=$_SERVER['REQUEST_METHOD'];
    if($method==='GET'){
        sessionOpen();
        $_SESSION['telegram_pair']=bin2hex(random_bytes(24));
        $csrf=$_SESSION['telegram_pair'];
        session_write_close();
    }elseif($method==='POST'){
        if(($_SERVER['HTTP_ORIGIN']??'')!=='https://shishka.shop')unavailable();
        sessionOpen();
        if(empty($_SESSION['telegram_pair']) || !is_string($_POST['csrf']??null) ||
           !hash_equals($_SESSION['telegram_pair'],$_POST['csrf']))unavailable();
        unset($_SESSION['telegram_pair']);
        session_write_close();
        limitAttempts('pair-telegram',8,900);
        $config=['token'=>value($_POST,'token',128),'chat'=>value($_POST,'chat',18)];
        $pair='b41d866fea18feeca47f4798ffc9516b3928958f7c74b64b39b6654c96dc2008';
        if(!bookingTelegramValid($config)||!hash_equals($pair,hash('sha256',explode(':',$config['token'])[0].':'.$config['chat'])))unavailable();
        $lock=fopen($file.'.lock','c');
        if(!$lock || !flock($lock,LOCK_EX|LOCK_NB)||is_file($file))unavailable();
        $stage='проверка бота';
        $me=bookingTelegramCall($config,'getMe',[]);
        if(empty($me['is_bot'])||!hash_equals($pair,hash('sha256',$me['id'].':'.$config['chat'])))unavailable();
        $stage='проверка группы';
        $chat=bookingTelegramCall($config,'getChat',['chat_id'=>$config['chat']]);
        if(!bookingTelegramPrivateGroup($config,$chat))throw new RuntimeException();
        $stage='подготовка настроек';
        $temp=tempnam(privateDir(),'tg-');
        $json=json_encode($config,JSON_THROW_ON_ERROR);
        if(!$temp || dirname($temp)!==privateDir() || !chmod($temp,0600) || file_put_contents($temp,$json)!==strlen($json))throw new RuntimeException();
        $stage='отправка проверки';
        if(!sendBookingTelegram($config,"🔔 Проверка связи с shishka.shop\n\nСюда будут приходить уведомления о новых бронях, изменениях и отменах. Время московское.\n\nЭто тест. Столик не забронирован."))throw new RuntimeException();
        $stage='сохранение настроек';
        if(!rename($temp,$file)||bookingTelegramConfig()!==$config)throw new RuntimeException();
        echo 'Группа подключена. Telegram подтвердил доставку. Настройки сохранены.';
        exit;
    }else unavailable();
}catch(Throwable $e){
    if(!empty($temp)&&is_file($temp))@unlink($temp);
    http_response_code(503);
    echo 'Подключение не завершено. Этап — '.($stage??'проверка запроса').'.';
    exit;
}
?>
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Шишка · Подключение Telegram</title>
<style>body{background:#161511;color:#fff4db;font:17px/1.5 system-ui;max-width:28rem;margin:10vh auto;padding:1.5rem}h1{font-size:1.6rem}input,button{box-sizing:border-box;width:100%;margin:.4rem 0 1.3rem;padding:.9rem;border:1px solid #857252;border-radius:.7rem;font:inherit;background:#211e18;color:inherit}button{background:#efce8c;color:#211e18;font-weight:600;cursor:pointer}</style>
<h1>Шишка · Брони с сайта</h1>
<p>Одноразовая привязка к выбранной закрытой группе. Сайт отправит тест без создания брони.</p>
<form method="post" autocomplete="off">
<input type="hidden" name="csrf" value="<?= $csrf ?>">
<label>Номер группы<input name="chat" required maxlength="18"></label>
<label>Ключ бота<input name="token" type="password" required autocomplete="off" maxlength="128"></label>
<button>Проверить и подключить</button>
</form></html>
