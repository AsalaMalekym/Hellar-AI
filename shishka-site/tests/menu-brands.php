<?php
if (!defined('SHISHKA_API')) exit;
$names=['Табак BlackBurn','Табак Bonche','Табак Chabacco','Табак Darkside','Deus (сырьё)',
    'Dogma (сырьё)','Duft (сырьё)','Jent (сырьё)','MattPear (сырьё)','Must Have (сырьё)',
    'Наш (+БАЗА +Rustpunk) (сырьё)','Satyr (сырьё)','Sebero (сырьё)','Spectrum (сырьё)',
    'Starline (сырьё)','Trofimoff’s (сырьё)','WTO (сырьё)','Хулиган (сырьё)'];
$example=['name'=>'Табак Bonche','category'=>'Материалы / Табак','quantity'=>0.1,'price'=>999,'unit'=>'г','key'=>'private'];
$point=['warehouse'=>'ул. Краснорядская ,д. 5','items'=>array_map(function($name) use($example){return ['name'=>$name]+$example;},$names)];
$stamp=time();
$sample=['updatedAt'=>$stamp,'warehouses'=>[$point]];
$rows=guestAssortment($sample,null,$stamp);
assert(array_keys($rows)===['updatedAt','brands']);
assert(count($rows['brands'])===18);
assert(array_column($rows['brands'],'name','id')===menuBrands());
foreach($rows['brands'] as $brand){
    assert(array_keys($brand)===['id','name']);
    assert(is_file(__DIR__.'/../public/media/brands/'.$brand['id'].'.webp'));
}
assert(guestAssortment($sample,null,$stamp+86400)['updatedAt']===null);
assert(guestAssortment($sample,['lastAttempt'=>$stamp+1],$stamp+2)['brands']===[]);
assert(guestAssortment(null,null,$stamp)['brands']===[]);
$sample['warehouses']=[
    ['warehouse'=>'- НЕ ИСПОЛЬЗОВАТЬ','items'=>$point['items']],
    ['warehouse'=>'ул. Краснорядская, д. 5','items'=>[$example,$example,
        ['name'=>'Табак Chabacco','quantity'=>0]+$example,['name'=>'Табак Darkside','quantity'=>null]+$example,
        ['name'=>'Duft','quantity'=>-10]+$example, ['name'=>'<img>']+$example,
        ['name'=>'Табак BlackBurn','category'=>'Материалы / Чай']+$example,
        ['name'=>'Starline','category'=>'Напитки']+$example]]];
assert(guestAssortment($sample,null,$stamp)['brands']===[['id'=>'bonche','name'=>'Bonche']]);
echo "Verified 18 menu labels, thumbnails, warehouse, stock freshness and private fields.\n";
