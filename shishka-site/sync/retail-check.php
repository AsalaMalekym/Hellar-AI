<?php
declare(strict_types=1);
require __DIR__.'/stock-source.php';
$source=new SabyStockSource('','fixture',static function($url){
    if(strpos($url,'point/list?')!==false)return ['salesPoints'=>[['id'=>1,'defaultPriceList'=>7]]];
    parse_str(parse_url($url,PHP_URL_QUERY),$q);
    if($q['priceListId']!=='7'||$q['pointId']!=='1')throw new Exception('scope');
    if(empty($q['position']))return ['nomenclatures'=>[['isParent'=>true,'hierarchicalId'=>9,'name'=>'Чай']],'outcome'=>['hasMore'=>true]];
    return ['nomenclatures'=>[['name'=>'Тест','hierarchicalParent'=>9,'id'=>2,'cost'=>310,'purchasePrice'=>1]],'outcome'=>['hasMore'=>false]];
});
$item=$source->retailList()[0];
if($item['price']!==310||$item['category']!=='Чай'||isset($item['purchasePrice'])||strlen($item['key'])!==64)exit(1);

$withoutDefault=new SabyStockSource('','fixture',static function($url){
    if(strpos($url,'point/list?')!==false)return ['salesPoints'=>[['id'=>1]]];
    if(strpos($url,'price-list?')!==false)return ['priceLists'=>[['id'=>'5','name'=>'Закупочная'],['id'=>'8','name'=>'Розница']]];
    parse_str(parse_url($url,PHP_URL_QUERY),$q);
    if($q['priceListId']!=='8')throw new Exception('scope');
    $items=[['name'=>'Один','id'=>2,'cost'=>310,'published'=>true]];
    if($q['noStopList']==='false')$items[]=['name'=>'Два','id'=>3,'cost'=>325,'published'=>true];
    return ['nomenclatures'=>$items,'outcome'=>['hasMore'=>false]];
});
$rows=$withoutDefault->retailList();
if($rows[0]['stopped']||!$rows[1]['stopped'])exit(1);
$characteristics=new SabyStockSource('','fixture',static function($url){
    if(strpos($url,'point/list?')!==false)return ['salesPoints'=>[['id'=>1,'defaultPriceList'=>7]]];
    $a=['name'=>'Чай','id'=>2,'cost'=>310,'published'=>null,'attributes'=>[['name'=>'Цвет','value'=>'чёрный']]];
    $b=['name'=>'Вариант','id'=>3,'cost'=>380,'attributes'=>[['name'=>'Объём','price'=>120]]];
    return ['nomenclatures'=>[$a,$b],'outcome'=>['hasMore'=>false]];
});
$rows=$characteristics->retailList();
if($rows[0]['variant']||$rows[0]['noFlag']||!$rows[1]['variant'])exit(1);

// A bad second response must not make stopped items appear available.
foreach(['empty'=>'retail-empty','duplicate'=>'stock-format','missing-price'=>'stock-format','duplicate-full'=>'stock-format'] as $fault=>$expected){
    $broken=new SabyStockSource('','fixture',static function($url)use($fault){
        if(strpos($url,'point/list?')!==false)return ['salesPoints'=>[['id'=>1,'defaultPriceList'=>7]]];
        parse_str(parse_url($url,PHP_URL_QUERY),$q);
        $item=['name'=>'Чай','id'=>2,'cost'=>310];
        $items=[$item];
        if($q['noStopList']==='true'){
            if($fault==='empty')$items=[];
            if($fault==='duplicate')$items[]=$item;
            if($fault==='missing-price')unset($items[0]['cost']);
        }elseif($fault==='duplicate-full'){
            $items[]=$item;
        }
        return ['nomenclatures'=>$items,'outcome'=>['hasMore'=>false]];
    });
    try{$broken->retailList();exit(1);}
    catch(ApiException $e){if($e->getMessage()!==$expected)exit(1);}
}
