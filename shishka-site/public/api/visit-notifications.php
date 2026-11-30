<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

function dispatchReminders(){
    $now=venueNow();$lower=$now->format('Y-m-d H:i');$upper=$now->modify('+2 hours')->format('Y-m-d H:i');
    $due=query("SELECT s.booking FROM visit_state s JOIN bookings b ON b.id=s.booking
        WHERE s.status='booked' AND s.remind=1 AND s.confirmed=0 AND s.delivery='' AND b.start_at>? AND b.start_at<=?
        ORDER BY b.start_at LIMIT 50",[$lower,$upper])->fetchAll();
    $errors=0;$sent=0;
    foreach($due as $record){
        $row=transaction(function()use($record,$lower,$upper){
            $row=one("SELECT b.id,b.start_at,b.label,u.login,u.lang FROM bookings b JOIN booking_details d ON d.booking_id=b.id
                JOIN users u ON u.id=d.owner JOIN visit_state s ON s.booking=b.id
                WHERE b.id=? AND s.remind=1 AND s.confirmed=0 AND s.status='booked' AND s.delivery='' AND b.start_at>? AND b.start_at<=?",[$record['booking'],$lower,$upper]);
            if($row)query("UPDATE visit_state SET delivery='sending' WHERE booking=?",[$row['id']]);
            return $row;
        });
        if(!$row)continue;
        $lang=$row['lang'];$topic=venueText($lang,'Напоминание о брони').' · Шишка';
        $link='https://shishka.shop/account.html#visits-';
        $body=$row['label'].' · '.$row['start_at'].' ('.venueText($lang,'Время по Москве').")\nРязань, Краснорядская улица, 5\n\n".
            venueText($lang,'Подтверждаю визит')."\n".$link.'confirm-'.$row['id']."\n\n".venueText($lang,'Отменить бронь')."\n".$link.'cancel-'.$row['id'];
        try{
            sendVenueMail($row['login'],$topic,$body);
            query("UPDATE visit_state SET delivery='sent' WHERE booking=? AND delivery='sending'",[$row['id']]);
            ++$sent;
        }catch(ApiException $e){
            query("UPDATE visit_state SET delivery='' WHERE booking=? AND delivery='sending'",[$row['id']]);++$errors;
        }
    }
    return ['sent'=>$sent,'errors'=>$errors];
}
function updateStockAlerts(){
    return transaction(function(){
        $data=stockReadFile('snapshot');
        if(empty($data['warehouses']))return;
        $mins=query('SELECT item_key,minimum FROM stock_minimums')->fetchAll(PDO::FETCH_KEY_PAIR);
        $existing=query('SELECT item_key,created FROM stock_alerts')->fetchAll(PDO::FETCH_KEY_PAIR);
        $seen=[];
        foreach($data['warehouses'] as $group)foreach($group['items'] as $row){
            $key=$row['key']??'';
            if(!isset($mins[$key]))continue;
            // Missing measurements neither create a shortage nor clear a previous one.
            if(!is_numeric($row['quantity']??null)){if(isset($existing[$key]))$seen[$key]=true;continue;}
            if((float)$row['quantity']>=(float)$mins[$key])continue;
            $seen[$key]=true;
            query('INSERT INTO stock_alerts(item_key,warehouse,material,quantity,minimum,unit,created) VALUES(?,?,?,?,?,?,?)
                ON CONFLICT(item_key) DO UPDATE SET warehouse=excluded.warehouse,material=excluded.material,quantity=excluded.quantity,minimum=excluded.minimum,unit=excluded.unit',
                [$key,$group['warehouse'],$row['name'],$row['quantity'],$mins[$key],$row['unit'],time()]);
        }
        foreach(array_diff_key($existing,$seen) as $key=>$unused){
            query('DELETE FROM stock_alerts WHERE item_key=?',[$key]);
            query('DELETE FROM stock_alert_reads WHERE item_key=?',[$key]);
        }
    });
}
function stockNotices($user){
    $rows=query('SELECT a.* FROM stock_alerts a WHERE NOT EXISTS(SELECT 1 FROM stock_alert_reads r WHERE r.owner=? AND r.item_key=a.item_key AND r.created=a.created) ORDER BY a.created DESC,a.warehouse,a.material',[$user['id']])->fetchAll();
    return ['alerts'=>$rows];
}
