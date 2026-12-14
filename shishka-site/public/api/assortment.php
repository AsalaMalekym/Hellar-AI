<?php
declare(strict_types=1);
if (!defined('SHISHKA_API')) { http_response_code(404); exit; }

// Only approved display names and local photo IDs may leave the stock area.
// A combined Saby line cannot establish availability of any individual brand.
function menuBrands() {
    return [
        'blackburn'=>'BlackBurn', 'bonche'=>'Bonche', 'chabacco'=>'Chabacco',
        'darkside'=>'Darkside', 'deus'=>'Deus', 'dogma'=>'Dogma', 'duft'=>'Duft',
        'jent'=>'Jent', 'mattpear'=>'MattPear', 'musthave'=>'Must Have',
        'satyr'=>'Satyr', 'sebero'=>'Sebero', 'spectrum'=>'Spectrum',
        'starline'=>'Starline', 'trofimoff'=>'Trofimoff’s', 'wto'=>'WTO',
        'nash'=>'Наш / БАЗА / Rustpunk', 'hooligan'=>'Хулиган'
    ];
}

function menuLocation($warehouse) {
    return is_string($warehouse) && preg_match('/^(?:ул(?:ица)?)?краснорядская(?:д(?:ом)?)?5$/iuD',
        preg_replace('/[\s\p{Z}.,]+/u','',$warehouse))===1;
}

function isTobaccoRow($row) {
    return is_array($row) && is_string($row['category']??null)
        && preg_match('~^\s*(?:Материалы\s*/\s*)?Табак(?:\s*/.*)?\s*$~iuD',$row['category'])===1;
}

function menuPhotoId($row) {
    if (!isTobaccoRow($row) || !is_string($row['name']??null)) return null;
    $name=preg_replace('/^\s*Табак\s+|\s*\(сырь[её]\)\s*$/iu','',$row['name']);
    $name=strtolower(preg_replace('/[\s\p{Z}’\x27]+/u','',$name));
    if (preg_match('/^Наш\(\+БАЗА\+rustpunk\)$/iuD',$name)) return 'nash';
    if (preg_match('/^Хулиган$/iuD',$name)) return 'hooligan';
    if ($name==='trofimoffs') return 'trofimoff';
    return preg_match('/^[a-z]+$/D',$name) && !in_array($name,['nash','hooligan'],true)
        && isset(menuBrands()[$name]) ? $name : null;
}

function menuInStock($row) {
    $q=$row['quantity']??null;
    return (is_float($q)||is_int($q)) && is_finite($q) && $q>0;
}

function menuSnapshotAvailable($data,$problem,$now) {
    $stamp=$data['updatedAt']??null;
    return is_int($stamp) && $stamp<=$now+60 && $stamp>$now-86400
        && (!$problem || (int)($problem['lastAttempt']??0)<=$stamp);
}

function guestAssortment($data,$problem,$now) {
    $unavailable=['updatedAt'=>null,'brands'=>[]];
    if(!menuSnapshotAvailable($data,$problem,$now)) return $unavailable;
    $ids=[]; $found=false; $known=false;
    foreach(($data['warehouses']??[]) as $warehouse) {
        if(!menuLocation($warehouse['warehouse']??null)) continue;
        if($found || !is_array($warehouse['items']??null)) return $unavailable;
        $found=true;
        foreach($warehouse['items'] as $row) {
            $id=menuPhotoId($row);
            if(!$id || !isset($row['quantity'])) continue;
            $known=true;
            if(menuInStock($row)) $ids[$id]=true;
        }
    }
    if(!$known) return $unavailable;
    $brands=[];
    foreach(menuBrands() as $id=>$name) if(isset($ids[$id])) $brands[]=['id'=>$id,'name'=>$name];
    return ['updatedAt'=>$data['updatedAt'],'brands'=>$brands];
}
