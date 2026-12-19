<?php
declare(strict_types=1);
// Only the point's default sales price list. The warehouse catalogue is never a price source.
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
        if(!$price)reject('retail-default');
        $price=$this->id($price);
        $query=['pointId'=>$point,'priceListId'=>$price,'pageSize'=>25,'order'=>'after','noStopList'=>'false'];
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
                $items[]=['key'=>hash('sha256',"retail:$point:$price:$id"),'name'=>$title,
                    'price'=>$row['cost']??null,'unit'=>$row['unit']??'','parent'=>$parent,
                    'variant'=>!empty($row['modifiers'])||!empty($row['attributes'])];
            }
            if($more){
                $last=end($page);$cursor=$this->id($last['hierarchicalId']??null);
                if(isset($seen[$cursor]))reject('stock-format');
                $seen[$cursor]=true;$query['position']=$cursor;
            }
        }while($more);
        if(!$items)reject('retail-empty');
        foreach($items as &$row){
            $parent=$row['parent'];unset($row['parent']);$path=[];
            while($parent!==''&&$parent!=='0'){
                if(!isset($folders[$parent])||count($path)>10){$row['variant']=true;break;}
                [$title,$parent]=$folders[$parent];$path[]=$title;
            }
            $row['category']=implode(' / ',array_reverse($path));
        }
        return $items;
    }
}
