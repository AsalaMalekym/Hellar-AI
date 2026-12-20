<?php
declare(strict_types=1);
if (!defined('SHISHKA_PAGE') || !in_array(SHISHKA_PAGE,['menu','account'],true)) { http_response_code(404); exit; }
define('SHISHKA_API',true);
require __DIR__.'/core.php';
require_once __DIR__.'/traffic.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('Vary: Cookie');
sessionOpen();
$trafficCsrf=$_SESSION['csrf'];
$counterId='';
try {
    if((int)(currentUser(false)['admin']??0)===1){
        trafficExcludeAdmin();
        $trafficCsrf='';
    }elseif(SHISHKA_PAGE==='menu'){
        $counterId=trafficCounter();
    }
}catch(Throwable $e){ $trafficCsrf=''; }
session_write_close();
$localDate=(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
$holidayLights=$localDate>='2026-12-01' && $localDate<'2027-01-15';
require __DIR__.'/pages/'.SHISHKA_PAGE.'.php';
