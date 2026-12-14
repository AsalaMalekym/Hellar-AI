<?php
declare(strict_types=1);
require __DIR__.'/stock-source.php';
function chooseStockWarehouse($orgs,$companyId,$warehouseId,$label) {
    if (!$orgs) reject('stock-no-companies',422);
    $matches=[];
    $hasWarehouses=false;
    foreach($orgs as $org){
        if($companyId!==''&&(string)$org['id']!==$companyId)continue;
        foreach($org['warehouses'] as $w){
            $hasWarehouses=true;
            $match=$warehouseId!==''?(string)$w['id']===$warehouseId:preg_match('/^'.preg_quote($label,'/').'$/iu',trim($w['name']));
            if($match)$matches[]=[$org['id'],$w];
        }
    }
    if(!$hasWarehouses) reject('stock-no-warehouses',422);
    if(!$matches) reject('stock-warehouse-not-found',422);
    if(count($matches)>1) reject('stock-warehouse',422);
    return $matches[0];
}
function stockCredentials() {
    $serviceKey = trim((string)getenv('SABY_SERVICE_KEY'));
    if ($serviceKey !== '') return ['secret_key' => $serviceKey];

    $clientId = trim((string)getenv('SABY_APP_CLIENT_ID'));
    $appSecret = trim((string)getenv('SABY_APP_SECRET'));
    if ($clientId === '' || $appSecret === '') reject('stock-auth',422);
    return ['app_client_id' => $clientId, 'app_secret' => $appSecret];
}
function exportBalances(){
    $source=new SabyStockSource(stockCredentials());
    $orgs=$source->organizations();
    $company=(string)getenv('SABY_COMPANY_ID');
    if($company==='' && count($orgs)===1)$company=(string)$orgs[0]['id'];
    if($company==='')[$company]=chooseStockWarehouse($orgs,'',(string)getenv('SABY_WAREHOUSE_ID'),getenv('SABY_WAREHOUSE_NAME')?:'табак');
    $warehouses=[];$products=$source->catalog();
    foreach($orgs as $org){
        if((string)$org['id']!==(string)$company)continue;
        foreach($org['warehouses'] as $warehouse){
            $scope=$company.':'.$warehouse['id'];
            $items=$source->inventory($company,$warehouse['id'],$products);
            foreach($items as &$item){
                $item['key']=hash('sha256',$scope.':'.$item['id'].':'.$item['unit']);
                unset($item['id']);
            }
            unset($item);
            $warehouses[]=['key'=>hash('sha256',$scope),'warehouse'=>$warehouse['name'],'items'=>$items];
        }
    }
    if(!$warehouses)reject('stock-no-warehouses',422);
    return ['warehouses'=>$warehouses,'updatedAt'=>time()];
}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
    try {
        $snapshot=exportBalances();
        // Keep counts for the release check separate from the private stock file.
        define('SHISHKA_API',true);
        require_once __DIR__.'/../public/api/assortment.php';
        $cards=guestAssortment($snapshot,null,time());
        $snapshot['menuCount']=$cards['updatedAt']===null?null:count($cards['brands']);
        echo json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } catch(Throwable $e){
        $errors=['stock-auth','stock-rights','stock-format','stock-warehouse','stock-no-companies','stock-no-warehouses','stock-warehouse-not-found','stock-source'];
        $code=in_array($e->getMessage(),$errors,true)?$e->getMessage():'stock-source';
        fwrite(STDERR,$code."\n");exit(1);
    }
}
