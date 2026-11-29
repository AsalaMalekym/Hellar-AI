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
        CREATE TABLE IF NOT EXISTS claims(code TEXT PRIMARY KEY, owner TEXT NOT NULL REFERENCES users(id));
        CREATE TABLE IF NOT EXISTS attempts(k TEXT PRIMARY KEY, bucket INTEGER NOT NULL, n INTEGER NOT NULL);
        CREATE TABLE IF NOT EXISTS bookings(id TEXT PRIMARY KEY, label TEXT NOT NULL, table_key TEXT NOT NULL, start_at TEXT NOT NULL, end_at TEXT NOT NULL, note TEXT NOT NULL);
        CREATE INDEX IF NOT EXISTS booking_period ON bookings(table_key,start_at,end_at);
        CREATE TABLE IF NOT EXISTS orders(id TEXT PRIMARY KEY, owner TEXT NOT NULL REFERENCES users(id), provider TEXT NOT NULL, currency TEXT NOT NULL, amount INTEGER NOT NULL, credit INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'pending', external_id TEXT, url TEXT, created INTEGER NOT NULL, UNIQUE(provider,external_id));
        CREATE INDEX IF NOT EXISTS order_history ON orders(owner,created);");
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
    $user=isset($_SESSION['uid']) ? one('SELECT id,login,name,theme,lang,currency,admin FROM users WHERE id=?',[$_SESSION['uid']]) : null;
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
function booking($p) {
    $date=parseDate(value($p,'date',10)); $from=value($p,'from',5); $to=value($p,'to',5);
    foreach ([$from,$to] as $t) if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D',$t)) reject('invalid');
    $label=value($p,'label',96); $note=value($p,'note',360);
    if ($label==='' || $from===$to) reject('invalid');
    $start=$date->format('Y-m-d').' '.$from;
    $end=($to<$from?$date->modify('+1 day'):$date)->format('Y-m-d').' '.$to;
    $key=preg_replace('/\s+/u',' ',strtr(strtolower($label),array_combine(preg_split('//u','АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ',-1,PREG_SPLIT_NO_EMPTY),preg_split('//u','абвгдеёжзийклмнопрстуфхцчшщъыьэюя',-1,PREG_SPLIT_NO_EMPTY))));
    $id=value($p,'id',40) ?: bin2hex(random_bytes(16));
    return transaction(function() use($id,$label,$key,$start,$end,$note){
        if(one('SELECT id FROM bookings WHERE table_key=? AND start_at<? AND end_at>? AND id<>?',[$key,$end,$start,$id])) reject('overlap',409);
        query('INSERT INTO bookings VALUES(?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET label=excluded.label,table_key=excluded.table_key,start_at=excluded.start_at,end_at=excluded.end_at,note=excluded.note',[$id,$label,$key,$start,$end,$note]);
        return ['ok'=>true];
    });
}
