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
