<?php
declare(strict_types=1);
// Only the point's default or an explicitly named retail price list. The warehouse catalogue is never a price source.
trait RetailSource {
    function retailList() {
        $r=$this->get('point/list',['withPrices'=>'true','pageSize'=>100]);
        $points=$this->rows($r,'salesPoints');
        if(!empty($r['outcome']['hasMore']))reject('retail-point');
        if(count($points)>1){
            $points=array_values(array_filter($points,static function($p){
                return preg_match('/Краснорядская[\s,.]*(?:д(?:ом)?[.\s]*)?5(?:$|[\s,])/iu',$p['address']??'')
                    && preg_match('/Рязан/iu',($p['locality']??'').' '.($p['address']??''));
            }));
        }
        if(count($points)!==1)reject('retail-point');
        $p=$points[0];
        $point=$this->id($p['id']??null);
        $price=$p['defaultPriceList']??null;
        $verify=false;
        if(!$price){
            $lists=$this->get('nomenclature/price-list',['pointId'=>$point,
                'actualDate'=>(new DateTimeImmutable('now',new DateTimeZone('Europe/Moscow')))->format('Y-m-d'),'pageSize'=>100]);
            if(!empty($lists['outcome']['hasMore']))reject('retail-many');
            $active=$lists['priceLists']??$lists['prices']??$lists['priceList']??$lists['pricelists']??null;
            if($active===null){
                // Only accept one explicit collection of named lists in the response envelope.
                unset($lists['outcome']);
                if(array_is_list($lists))$active=$lists;
                elseif(count($lists)===1)$active=reset($lists);
            }
            if(!is_array($active)||!array_is_list($active))reject('retail-schema');
            if(!$active)reject('retail-default');
            $matches=[];$standard=[];
            foreach($active as $list){
                $name=trim($list['name']??'');
                if(preg_match('/^(?:розничн(?:ая цена|ые цены|ый прайс(?:-лист)?)|розница|меню шишка|меню для сайта|прайс для сайта|меню|цена продажи|продажная цена|цена розничная)$/iuD',$name))$matches[]=$list;
                if(preg_match('/^(?:базовая цена|основной прайс(?:-лист)?|основная цена|прайс-лист|основной|стандартный прайс-лист|базовый прайс-лист)$/iuD',$name))$standard[]=$list;
            }
            if(!$matches&&count($active)===1&&count($standard)===1)$matches=$standard;
            if(!$matches&&count($active)===1){
                $label=trim($active[0]['name']??'');
                if($label===''||preg_match('/закуп|себестоим|входн|поставщи|оптов|внутрен|персонал|сырь|покупк|склад|расход|акци|доставк|purchase|wholesale|cost/iu',$label))reject('retail-unverified');
                $matches=$active;
                $verify=true;
            }
            if(count($matches)!==1)reject('retail-ambiguous');
            $price=$matches[0]['id']??null;
        }
        if(!$price)reject('retail-zero');
        $price=$this->id($price);
        $all=$this->retailPageSet($point,$price,false);
        $online=$this->retailPageSet($point,$price,true);
        $keys=array_column($online,'price','key');
        $full=array_column($all,'price','key');
        // A failed availability read must never clear the previous stop list.
        if(!$all||!$online||array_diff_key($keys,$full))reject('retail-empty');
        if(count($keys)!==count($online)||count($full)!==count($all))reject('stock-format');
        foreach($all as &$item){
            $item['verify']=$verify;
            $key=$item['key'];
            $item['stopped']=!array_key_exists($key,$keys);
            if(!$item['stopped']&&$item['price']!==$keys[$key])reject('stock-format');
        }
        return $all;
    }
    private function retailPageSet($point,$price,$excludeStopped){
        $query=['pointId'=>$point,'priceListId'=>$price,'pageSize'=>25,'order'=>'after','noStopList'=>$excludeStopped?'true':'false'];
        $seen=[];$items=[];$folders=[];
        do {
            $r=$this->get('v2/nomenclature/list',$query);
            $page=$this->rows($r,'nomenclatures');
            $more=$r['outcome']['hasMore']??null;
            if(!is_bool($more)||count($seen)>100)reject('stock-format');
            foreach($page as $row){
                if(!is_array($row))reject('stock-format');
                $title=$row['name']??'';
                $parent=(string)($row['hierarchicalParent']??'');
                if(!empty($row['isParent'])){
                    $folders[$this->id($row['hierarchicalId']??null)]=[$title,$parent];
                    continue;
                }
                $id=$this->id($row['id']??null);
                $modifiers=$row['modifiers']??[];
                $required=!is_array($modifiers);
                if(!$required)foreach($modifiers as $mod){
                    if(!is_array($mod)||!is_numeric($mod['minCount']??null)||$mod['minCount']!=0)$required=true;
                }
                // Characteristics alone are not variants. Refuse independent prices or SKUs.
                $attributes=$row['attributes']??[];
                $variant=!is_array($attributes);
                if(!$variant)array_walk_recursive($attributes,static function($v,$key)use(&$variant){
                    if(preg_match('/price|cost|sku|nomenclature|barcode|variant|modifier|цена|артикул/iu',(string)$key))$variant=true;
                });
                $items[]=['key'=>hash('sha256',"retail:$point:$price:$id"),'name'=>$title,
                    'price'=>$row['cost']??null,'unit'=>$row['unit']??'','parent'=>$parent,
                    'published'=>$row['published']??null,'noFlag'=>!array_key_exists('published',$row),
                    'attributes'=>!empty($row['attributes']),'modifiers'=>!empty($modifiers),'required'=>$required,
                    'variant'=>$required||$variant];
            }
            if($more){
                $last=end($page);$cursor=$this->id($last['hierarchicalId']??null);
                if(isset($seen[$cursor]))reject('stock-format');
                $seen[$cursor]=true;$query['position']=$cursor;
            }
        }while($more);

        foreach($items as &$row){
            $parent=$row['parent'];unset($row['parent']);$path=[];
            while($parent!==''&&$parent!=='0'){
                if(!isset($folders[$parent])||count($path)>10){
                    $row['unknownParent']=true;$row['variant']=true;break;
                }
                [$title,$parent]=$folders[$parent];$path[]=$title;
            }
            $row['category']=implode(' / ',array_reverse($path));
        }
        return $items;
    }
}
