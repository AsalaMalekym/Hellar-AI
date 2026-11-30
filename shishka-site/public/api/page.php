<?php
declare(strict_types=1);
if (!defined('SHISHKA_PAGE') || !in_array(SHISHKA_PAGE,['menu','account'],true)) { http_response_code(404); exit; }
define('SHISHKA_API',true);
require __DIR__.'/core.php';
require __DIR__.'/captcha.php';
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: private, no-store, max-age=0');
header('Vary: Cookie');
sessionOpen();
$entered=enteredSite();
session_write_close();
if (!$entered) {
    $gate=file_get_contents(__DIR__.'/../index.html');
    echo str_replace('<html lang="ru">','<html lang="ru" data-entry-routed>',$gate);
    exit;
}
require __DIR__.'/pages/'.SHISHKA_PAGE.'.php';
