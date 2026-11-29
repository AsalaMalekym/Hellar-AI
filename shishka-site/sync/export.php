<?php
declare(strict_types=1);
require __DIR__.'/stock-source.php';
function chooseStockWarehouse($orgs,$companyId,$warehouseId,$label) {
    $matches=[];
    foreach($orgs as $org){
        if($companyId!==''&&(string)$org['id']!==$companyId)continue;
        foreach($org['warehouses'] as $w){
            $match=$warehouseId!==''?(string)$w['id']===$warehouseId:preg_match('/^'.preg_quote($label,'/').'$/iu',trim($w['name']));
            if($match)$matches[]=[$org['id'],$w];
        }
    }
    if(count($matches)!==1) reject('stock-warehouse',422);
    return $matches[0];
}
function exportBalances(){
    $secret=trim((string)getenv('SABY_SERVICE_KEY'));
    if($secret==='')reject('stock-auth',422);
    $source=new SabyStockSource($secret);
    [$org,$warehouse]=chooseStockWarehouse($source->organizations(),(string)getenv('SABY_COMPANY_ID'),(string)getenv('SABY_WAREHOUSE_ID'),getenv('SABY_WAREHOUSE_NAME')?:'табак');
    $items=$source->inventory($org,$warehouse['id']);
    return ['warehouse'=>$warehouse['name'],'items'=>$items,'updatedAt'=>time()];
}
if(realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__){
    try {
        $snapshot=exportBalances();
        echo json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    } catch(Throwable $e){
        $errors=['stock-auth','stock-rights','stock-format','stock-warehouse','stock-source'];
        $code=in_array($e->getMessage(),$errors,true)?$e->getMessage():'stock-source';
        fwrite(STDERR,$code."\n");exit(1);
    }
}
