<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }

final class ApiException extends RuntimeException {}
function reject($code, $status=400) { throw new ApiException($code, $status); }
function result($data, $status=200) {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
function privateDir() {
    static $path;
    if ($path) return $path;
    $root = realpath($_SERVER['DOCUMENT_ROOT']);
    $candidate = getenv('SHISHKA_PRIVATE_DIR') ?: dirname($root).'/.shishka-account';
    if (!is_dir($candidate) && !@mkdir($candidate, 0700, true) && !is_dir($candidate)) reject('offline',503);
    $path = realpath($candidate);
    if (!$path || $path === $root || strpos($path.'/', $root.'/') === 0) reject('offline',503);
    return $path;
}
function setting($key, $default='') {
    static $config;
    if ($config === null) {
        $file = privateDir().'/config.php';
        $config = is_file($file) ? require $file : [];
        if (!is_array($config)) reject('offline',503);
    }
    $v = getenv($key);
    return $v !== false ? $v : ($config[$key] ?? $default);
}
function db() {
    static $db;
    if ($db) return $db;
    $db = new PDO('sqlite:'.privateDir().'/account.sqlite', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $db->exec('PRAGMA busy_timeout=6000');
    $db->exec('PRAGMA foreign_keys=ON');
    $db->exec("CREATE TABLE IF NOT EXISTS users(id TEXT PRIMARY KEY, login TEXT UNIQUE NOT NULL, hash TEXT NOT NULL, name TEXT NOT NULL, theme TEXT NOT NULL, lang TEXT NOT NULL, currency TEXT NOT NULL, admin INTEGER NOT NULL DEFAULT 0);
        CREATE TABLE IF NOT EXISTS verification(id TEXT PRIMARY KEY,email TEXT NOT NULL,hash TEXT NOT NULL,expires INTEGER NOT NULL,sent INTEGER NOT NULL,tries INTEGER NOT NULL,session_key TEXT NOT NULL);
        CREATE INDEX IF NOT EXISTS verification_email ON verification(email,sent);
        CREATE TABLE IF NOT EXISTS password_resets(token TEXT PRIMARY KEY, owner TEXT NOT NULL REFERENCES users(id),expires INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS reset_owner ON password_resets(owner);
        CREATE TABLE IF NOT EXISTS password_versions(owner TEXT PRIMARY KEY REFERENCES users(id),version INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS venue_settings(k TEXT PRIMARY KEY,v TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS waitlist(id TEXT PRIMARY KEY,owner TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,place TEXT NOT NULL,start_at TEXT NOT NULL,end_at TEXT NOT NULL,guests INTEGER NOT NULL,retry_at INTEGER NOT NULL DEFAULT 0,sent INTEGER NOT NULL DEFAULT 0,UNIQUE(owner,place,start_at,end_at));
        CREATE INDEX IF NOT EXISTS waitlist_due ON waitlist(sent,place,end_at);
        CREATE TABLE IF NOT EXISTS walk_ins(booking TEXT PRIMARY KEY REFERENCES bookings(id) ON DELETE CASCADE);
        CREATE TABLE IF NOT EXISTS visit_state(booking TEXT PRIMARY KEY REFERENCES bookings(id) ON DELETE CASCADE,status TEXT NOT NULL DEFAULT 'booked',ended_at TEXT,remind INTEGER NOT NULL DEFAULT 0,confirmed INTEGER NOT NULL DEFAULT 0,delivery TEXT NOT NULL DEFAULT '');
        CREATE TABLE IF NOT EXISTS stock_alert_reads(owner TEXT NOT NULL REFERENCES users(id),item_key TEXT NOT NULL,created INTEGER NOT NULL,PRIMARY KEY(owner,item_key));
        CREATE TABLE IF NOT EXISTS stock_alerts(item_key TEXT PRIMARY KEY,warehouse TEXT NOT NULL,material TEXT NOT NULL,quantity REAL NOT NULL,minimum REAL NOT NULL,unit TEXT NOT NULL,created INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS stock_minimums(item_key TEXT PRIMARY KEY, minimum REAL NOT NULL CHECK(minimum>=0));
        CREATE TABLE IF NOT EXISTS verification_sends(id TEXT PRIMARY KEY, recipient TEXT NOT NULL, sent INTEGER NOT NULL);
        CREATE INDEX IF NOT EXISTS sends_recipient ON verification_sends(recipient,sent);
        CREATE INDEX IF NOT EXISTS sends_expiry ON verification_sends(sent);
        CREATE TABLE IF NOT EXISTS claims(code TEXT PRIMARY KEY, owner TEXT NOT NULL REFERENCES users(id));
        CREATE TABLE IF NOT EXISTS attempts(k TEXT PRIMARY KEY, bucket INTEGER NOT NULL, n INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS bookings(id TEXT PRIMARY KEY, label TEXT NOT NULL, table_key TEXT NOT NULL, start_at TEXT NOT NULL, end_at TEXT NOT NULL, note TEXT NOT NULL);
        CREATE TABLE IF NOT EXISTS booking_details(booking_id TEXT PRIMARY KEY REFERENCES bookings(id) ON DELETE CASCADE, owner TEXT REFERENCES users(id), guests INTEGER NOT NULL, request_id TEXT, UNIQUE(owner,request_id));
        CREATE INDEX IF NOT EXISTS booking_period ON bookings(table_key,start_at,end_at);
        CREATE TABLE IF NOT EXISTS booking_mail(id INTEGER PRIMARY KEY AUTOINCREMENT,subject TEXT NOT NULL,body TEXT NOT NULL,created INTEGER NOT NULL,retry_at INTEGER NOT NULL DEFAULT 0);");
    return $db;
}
function query($sql, $params=[]) { $q=db()->prepare($sql); $q->execute($params); return $q; }
function one($sql, $params=[]) { return query($sql,$params)->fetch() ?: null; }
function transaction(callable $fn) {
    db()->exec('BEGIN IMMEDIATE');
    try { $r=$fn(); db()->exec('COMMIT'); return $r; }
    catch (Throwable $e) { db()->exec('ROLLBACK'); throw $e; }
}
function sessionOpen() {
    ini_set('session.use_strict_mode','1');
    session_name('shishka_sid');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Lax']);
    session_start();
    if (isset($_SESSION['last']) && time()-$_SESSION['last']>86400) { $_SESSION=[]; session_regenerate_id(true); }
    $_SESSION['last']=time();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(24));
}
function currentUser($required=true) {
    $user=isset($_SESSION['uid']) ? one('SELECT u.id,u.login,u.name,u.theme,u.lang,u.currency,u.admin FROM users u LEFT JOIN password_versions v ON v.owner=u.id WHERE u.id=? AND coalesce(v.version,0)=CAST(? AS INTEGER)',[$_SESSION['uid'],(int)($_SESSION['passwordVersion']??0)]) : null;
    if(!$user && isset($_SESSION['uid']))unset($_SESSION['uid'],$_SESSION['passwordVersion']);
    if (!$user && $required) reject('login',401);
    return $user;
}
function limitAttempts($kind,$limit,$seconds) {
    $k=hash('sha256',$kind.'|'.($_SERVER['REMOTE_ADDR']??''));
    $bucket=intdiv(time(),$seconds);
    query('INSERT INTO attempts(k,bucket,n) VALUES(?,?,1) ON CONFLICT(k) DO UPDATE SET n=CASE WHEN bucket=excluded.bucket THEN n+1 ELSE 1 END,bucket=excluded.bucket',[$k,$bucket]);
    if ((int) one('SELECT n FROM attempts WHERE k=?',[$k])['n']>$limit) reject('limit',429);
}
function value($data,$key,$max=180) {
    $v=$data[$key]??'';
    if (!is_string($v) || strlen($v)>$max || preg_match('/[\x00-\x1F\x7F]/u',$v)) reject('invalid');
    return trim($v);
}
function languages() {return ['ru','en','de','fr','es','it','pt','tr','ar','zh','ja','ko','hi','bn','ur','id','vi','fa','uk'];}
function preferences($data) {
    $theme=value($data,'theme'); $lang=value($data,'lang'); $currency=value($data,'currency');
    if (!in_array($theme,['dark','light','system'],true) || !in_array($lang,languages(),true) || !isset(rates()['rates'][$currency])) reject('invalid');
    return [$theme,$lang,$currency];
}
function httpRequest($url,$payload=null,$headers=[],$auth=null) {
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>3,CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>$headers,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS]);
    if ($auth!==null) curl_setopt($ch,CURLOPT_USERPWD,$auth);
    if ($payload!==null) { curl_setopt($ch,CURLOPT_POST,true); curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($payload,JSON_UNESCAPED_UNICODE)); }
    $raw=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
    if (!is_string($raw)||$status<200||$status>299) reject('service',503);
    return $raw;
}
function remoteJson($url,$payload,$auth=null,$headers=[]) {
    $obj=json_decode(httpRequest($url,$payload,array_merge(['Content-Type: application/json'],$headers),$auth),true);
    if (!is_array($obj)) reject('service',503);
    return $obj;
}
function rates() {
    static $snapshot;
    if ($snapshot) return $snapshot;
    $base=json_decode(file_get_contents(__DIR__.'/../rates-fallback.json'),true);
    $file=privateDir().'/rates.json';
    $cached=is_file($file)? json_decode((string)@file_get_contents($file),true):null;
    if ($cached && isset($cached['rates']['USD'],$cached['date']) && $cached['date']>=$base['date']) $base=$cached;
    $lock=@fopen(privateDir().'/rates.refresh','c+');
    if ($lock && flock($lock,LOCK_EX|LOCK_NB)) {
        $last=(int)stream_get_contents($lock);
        if ($last < time()-3600) {
            rewind($lock); ftruncate($lock,0); fwrite($lock,(string)time()); fflush($lock);
            try {
                $xml=simplexml_load_string(httpRequest('https://www.cbr.ru/scripts/XML_daily.asp'), 'SimpleXMLElement', LIBXML_NONET);
                $date=$xml ? DateTimeImmutable::createFromFormat('!d.m.Y',(string)$xml['Date']) : false;
                if ($date && $date->format('Y-m-d')>=$base['date']) {
                    $fx=['RUB'=>1];
                    foreach ($xml->Valute as $v) {
                        $n=(int)$v->Nominal; $rate=(float)str_replace(',','.',(string)$v->Value);
                        if ($n>0 && $rate>0 && preg_match('/^[A-Z]{3}$/',(string)$v->CharCode)) $fx[(string)$v->CharCode]=$rate/$n;
                    }
                    if (isset($fx['USD'],$fx['EUR'])) {
                        $base=['date'=>$date->format('Y-m-d'),'rates'=>$fx];
                        $tmp=tempnam(privateDir(),'rates'); file_put_contents($tmp,json_encode($base)); rename($tmp,$file);
                    }
                }
            } catch (Throwable $ignore) {}
        }
        flock($lock,LOCK_UN);
    }
    if ($lock) fclose($lock);
    return $snapshot=$base;
}
function parseDate($date) {
    $t=DateTimeImmutable::createFromFormat('!Y-m-d',$date,new DateTimeZone('Europe/Moscow'));
    if (!$t || $t->format('Y-m-d')!==$date) reject('invalid');
    return $t;
}
