<?php
declare(strict_types=1);
require __DIR__.'/export.php';
if(realpath($_SERVER['SCRIPT_FILENAME'])!==__FILE__)return;
try {
    $source=new SabyStockSource(stockCredentials());
    $rows=$source->retailList();
    echo json_encode(['items'=>$rows],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
}catch(Throwable $e){
    $code=$e->getMessage();
    $known=['stock-auth','stock-rights','stock-format','stock-source','retail-default','retail-zero','retail-unverified','retail-many','retail-ambiguous','retail-schema','retail-point','retail-empty'];
    fwrite(STDERR,in_array($code,$known,true)?$code:'retail-error');exit(1);
}
