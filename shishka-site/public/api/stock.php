<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }
require_once __DIR__.'/assortment.php';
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
    $minimums=query('SELECT item_key,minimum FROM stock_minimums')->fetchAll(PDO::FETCH_KEY_PAIR);
    $groups=[];$legacy=[];
    $visible=array_column(guestAssortment($data,$failure,time())['brands'],'name','id');
    foreach(($data['warehouses']??($data?[$data]:[])) as $group){
        $rows=[];
        foreach($group['items'] as $row){
            if(!is_array($row)||!isset($row['name'])||!array_key_exists('quantity',$row))reject('stock-format',503);
            $item=['name'=>$row['name'],'unit'=>$row['unit']??'','category'=>$row['category']??'','quantity'=>$row['quantity']];
            if(menuLocation($group['warehouse']) && isTobaccoRow($row)){
                $id=menuPhotoId($row);
                $item['tobacco']=true;
                $item['onMenu']=isset($visible[$id]) && menuInStock($row);
            }
            if(isset($row['key'])){
                $item['key']=$row['key'];
                $item['minimum']=isset($minimums[$row['key']])?(float)$minimums[$row['key']]:null;
            }
            $rows[]=$item;
        }
        $groups[]=['key'=>$group['key']??'legacy','warehouse'=>$group['warehouse'],'items'=>$rows];
        if($group['warehouse']===($data['warehouse']??''))$legacy=$rows;
    }
    return ['configured'=>(bool)($data||$failure),'warehouse'=>$data['warehouse']??'','updatedAt'=>$updated,'lastAttempt'=>$problem?$attempt:$updated,'error'=>$problem?$failure['error']:null,'warehouses'=>$groups,'items'=>$legacy];
}
function saveStockMinimum($p){
    $key=value($p,'key',64);
    if(!preg_match('/^[a-f0-9]{64}$/D',$key)||!array_key_exists('minimum',$p))reject('invalid');
    $min=$p['minimum'];
    if($min!==null && ((!is_int($min)&&!is_float($min))||!is_finite((float)$min)||$min<0||$min>1e12))reject('invalid');
    $snapshot=stockReadFile('snapshot');
    foreach(($snapshot['warehouses']??[]) as $group)foreach($group['items'] as $row){
        if(($row['key']??'')!==$key)continue;
        if($min===null)query('DELETE FROM stock_minimums WHERE item_key=?',[$key]);
        else query('INSERT INTO stock_minimums(item_key,minimum) VALUES(?,?) ON CONFLICT(item_key) DO UPDATE SET minimum=excluded.minimum',[$key,$min]);
        return ['ok'=>true];
    }
    reject('invalid',404);
}
