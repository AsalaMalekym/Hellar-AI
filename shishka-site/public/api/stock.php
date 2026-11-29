<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }
function stockReadFile($name) {
    $path=__DIR__.'/stock-cache/'.$name.'.php';
    if(!is_file($path))return null;
    $prefix="<?php http_response_code(404); exit; __halt_compiler();\n";
    $raw=file_get_contents($path);
    if(!is_string($raw)||strncmp($raw,$prefix,strlen($prefix))!==0)reject('stock-format',503);
    $v=json_decode(substr($raw,strlen($prefix)),true,128);
    if(!is_array($v))reject('stock-format',503);
    return $v;
}
function stockStatus() {
    $data=stockReadFile('snapshot'); $failure=stockReadFile('problem');
    $updated=$data['updatedAt']??null;$attempt=$failure['lastAttempt']??null;
    $problem=$failure && (!$updated || $attempt>$updated);
    $rows=[];
    foreach(($data['items']??[]) as $row){
        if(!is_array($row) || !isset($row['name']) || !array_key_exists('quantity',$row))reject('stock-format',503);
        $rows[]=['name'=>$row['name'],'unit'=>$row['unit']??'','category'=>$row['category']??'','quantity'=>$row['quantity']];
    }
    return ['configured'=>(bool)($data||$failure),'warehouse'=>$data['warehouse']??'','updatedAt'=>$updated,'lastAttempt'=>$problem?$attempt:$updated,'error'=>$problem?$failure['error']:null,'items'=>$rows];
}
