<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
final class ApiException extends RuntimeException {}
function reject($code,$status=400){throw new ApiException($code,$status);}

function stockHttp($url,$headers,$payload=null) {
    $ch=curl_init($url);
    curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20,
        CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_HTTPHEADER=>$headers,CURLOPT_FOLLOWLOCATION=>false]);
    if ($payload!==null) {
        curl_setopt($ch,CURLOPT_POST,true);
        curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($payload,JSON_THROW_ON_ERROR));
    }
    $raw=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE); curl_close($ch);
    if ($status===401) reject('stock-auth',422);
    if ($status===403) reject('stock-rights',422);
    if (!$status || $status>=500 || $status===429 || !is_string($raw)) reject('stock-source',503);
    if ($status<200 || $status>=300) reject($payload!==null?'stock-auth':'stock-source',422);
    $data=json_decode($raw,true,256,JSON_BIGINT_AS_STRING);
    if (!is_array($data) || isset($data['error'])) reject($payload!==null?'stock-auth':'stock-format',422);
    return $data;
}
require_once __DIR__.'/retail-source.php';
final class SabyStockSource {
    use RetailSource;
    private $credentials,$token,$http;
    function __construct($secret,$token='', $http='stockHttp') {
        $this->credentials=is_array($secret)?$secret:['secret_key'=>$secret];
        $this->token=$token; $this->http=$http;
    }
    function token(){return $this->token;}
    private function authorize(){
        $r=($this->http)('https://online.sbis.ru/oauth/service/',['Content-Type: application/json','Accept: application/json'],$this->credentials);
        $token=$r['token']??$r['access_token']??'';
        if (!is_string($token)||$token===''||preg_match('/[\x00-\x20\x7f]/',$token)) reject('stock-auth',422);
        $this->token=$token;
    }
    private function get($path,$query=[]) {
        $parts=[];
        foreach($query as $key=>$values) foreach((array)$values as $v) $parts[]=rawurlencode($key).'='.rawurlencode((string)$v);
        $url='https://api.sbis.ru/retail/'.$path.($parts?'?'.implode('&',$parts):'');
        if (!$this->token)$this->authorize();
        try {return ($this->http)($url,['X-SBISAccessToken: '.$this->token,'Accept: application/json']);}
        catch(ApiException $e) {if($e->getMessage()!=='stock-auth')throw $e;}
        $this->authorize();
        return ($this->http)($url,['X-SBISAccessToken: '.$this->token,'Accept: application/json']);
    }
    private function rows($data,$key){
        $rows=$data[$key]??$data;
        if(!is_array($rows)||($rows!==[]&&array_keys($rows)!==range(0,count($rows)-1)))reject('stock-format',502);
        return $rows;
    }
    private function id($v) {
        if ((!is_string($v)&&!is_int($v))||!preg_match('/^[1-9][0-9]*$/D',(string)$v))reject('stock-format',502);
        return (string)$v;
    }
    private function named($row,$prefix){
        $id=$this->id($row['id']??$row[$prefix.'Id']??null);
        $name=$row['name']??$row[$prefix.'Name']??$row['shortName']??null;
        if(!is_string($name)||trim($name)==='')reject('stock-format',502);
        return ['id'=>$id,'name'=>trim($name)];
    }
    function organizations() {
        $result=[];
        foreach($this->rows($this->get('company/list'),'companies') as $row) {
            $co=$this->named($row,'company'); $list=$this->get('company/warehouses',['companyId'=>$co['id']]);
            $co['warehouses']=[];
            foreach($this->rows($list,'warehouses') as $wh) $co['warehouses'][]=$this->named($wh,'warehouse');
            $result[]=$co;
        }
        return $result;
    }
    function catalog() {
        $folders=[];$products=[];$cursors=[];$query=['pageSize'=>25,'order'=>'after'];
        do {
            $r=$this->get('v2/nomenclature/list',$query);
            $page=$this->rows($r,'nomenclatures');
            $more=$r['outcome']['hasMore']??null;
            if (!is_bool($more))reject('stock-format',502);
            foreach($page as $row){
                if(!is_array($row))reject('stock-format',502);
                $name=$row['name']??null;
                if(!is_string($name)||$name==='')reject('stock-format',502);
                $parent=(string)($row['hierarchicalParent']??'');
                if(!empty($row['isParent'])){$folders[$this->id($row['hierarchicalId']??null)]=[$name,$parent];continue;}
                $id=$this->id($row['id']??null);
                $unit=$row['unit']??'';
                if(!is_string($unit))reject('stock-format',502);
                $products[$id]=['id'=>$id,'name'=>$name,'unit'=>$unit,'parent'=>$parent];
            }
            if($more){
                $last=end($page);$cursor=$this->id($last['hierarchicalId']??null);
                if(isset($cursors[$cursor]))reject('stock-format',502);
                $cursors[$cursor]=true;$query['position']=$cursor;
            }
        } while($more);
        foreach($products as &$item){
            $parent=$item['parent'];unset($item['parent']);$path=[];$seen=[];
            while(isset($folders[$parent])){
                if(isset($seen[$parent]))reject('stock-format',502);
                $seen[$parent]=true;[$name,$parent]=$folders[$parent];$path[]=$name;
            }
            $item['category']=implode(' / ',array_reverse($path));
        }
        unset($item);
        return $products;
    }
    function inventory($company,$warehouse,$products=null) {
        if($products===null)$products=$this->catalog();
        $items=[];
        foreach(array_chunk(array_keys($products),80) as $ids){
            $r=$this->get('nomenclature/balances',['companies'=>$company,'warehouses'=>$warehouse,'nomenclatures'=>$ids]);
            $requestIds=array_fill_keys($ids,true);
            foreach($this->rows($r,'balances') as $row){
                $id=$this->id($row['nomenclature']??null);$q=$row['balance']??null;
                if(!isset($requestIds[$id])||isset($items[$id])||($q!==null&&(!is_numeric($q)||!is_finite((float)$q))))reject('stock-format',502);
                $item=$products[$id];$item['quantity']=$q===null?null:(float)$q;
                $items[$id]=$item;
            }
        }
        return array_values($items);
    }
}
