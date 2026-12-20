<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

function tgVisitButton(string $label,string $data):array{
    return ['text'=>$label,'callback_data'=>$data];
}
function tgVisitPage(string $text,array $rows=[]):array{
    if(!$rows)$rows=[[tgVisitButton('Забронировать столик','book'),tgVisitButton('Мои брони','my')]];
    return ['text'=>$text,'reply_markup'=>['inline_keyboard'=>$rows]];
}
function tgVisitLabel(string $date):string{
    $d=parseDate($date);
    return ['Вс','Пн','Вт','Ср','Чт','Пт','Сб'][(int)$d->format('w')].', '.$d->format('d.m');
}
function tgVisitDates(DateTimeImmutable $now):array{
    $buttons=[];
    for($i=0;$i<14;$i++){
        $day=$now->modify("+$i days");$date=$day->format('Y-m-d');
        $label=$i<2?($i?'Завтра':'Сегодня').' · '.$day->format('d.m'):tgVisitLabel($date);
        $buttons[]=tgVisitButton($label,'d:'.$date);
    }
    $rows=array_chunk($buttons,2);
    $rows[]=[tgVisitButton('‹ Меню','home'),tgVisitButton('Мои брони','my')];
    return tgVisitPage("1 из 4 · Когда вы придёте?\n\nВыберите дату по московскому времени.",$rows);
}

// Use the same calendar, occupied periods and early departures as the website.
// Fetch the whole day once, then consider only tables that fit this party.
function tgVisitChoices(array $actor,string $date,int $count,DateTimeImmutable $now):array{
    $day=parseDate($date);$begin=$date.' 00:00';$stop=$day->modify('+1 day')->format('Y-m-d H:i');
    $until=reservationEnd($stop);
    $places=array_filter(roomLayout(),static function($t)use($count){return $t['seats']>=$count;});
    uasort($places,static function($a,$b){return $a['seats']<=>$b['seats'];});
    $busy=occupiedPeriods($begin,$until);
    $own=query("SELECT b.start_at,b.end_at FROM bookings b JOIN booking_details d ON d.booking_id=b.id
        LEFT JOIN visit_state s ON s.booking=b.id WHERE d.owner=? AND b.start_at<? AND b.end_at>?
        AND coalesce(s.status,'booked') IN ('booked','arrived')",[$actor['id'],$until,$begin])->fetchAll();
    $choices=[];
    foreach(openingWindows(weeklyHours(),$begin,$until) as [$open,$close]){
        $cursor=new DateTimeImmutable(max($open,$begin),$day->getTimezone());
        while(($start=$cursor->format('Y-m-d H:i'))<min($close,$stop)){
            $cursor=$cursor->modify('+'.(30-(int)$cursor->format('i')%30).' minutes');
            if($start<=$now->format('Y-m-d H:i'))continue;
            $end=min(reservationEnd($start),$close);
            foreach($own as $r)if($r['start_at']<$end && $r['end_at']>$start)continue 2;
            $free=$places;
            foreach($busy as $r)if($r['start_at']<$end && $r['end_at']>$start)unset($free[bookingTableKey($r['label'])]);
            if($free)$choices[substr($start,11)]=$free;
        }
    }
    return $choices;
}

function tgVisitSummary(array $row):string{
    $table=roomLayout()[bookingTableKey($row['label'])]['label']??'Место у администратора';
    return tgVisitLabel(substr($row['start_at'],0,10)).' · '.substr($row['start_at'],11).' МСК'."\n".
        $table.' · Гостей — '.(int)$row['guests'];
}

// Only one active confirmation per guest. Deleting a reservation must never
// reactivate a previously pressed button, even if the request_id is gone.
function tgVisitConfirm(string $owner,array $payload):string{
    $token=bin2hex(random_bytes(16));
    query('INSERT INTO tg_guest_pending(owner,token,payload,expires) VALUES(?,?,?,?)
        ON CONFLICT(owner) DO UPDATE SET token=excluded.token,payload=excluded.payload,expires=excluded.expires',
        [$owner,$token,json_encode($payload,JSON_THROW_ON_ERROR),time()+600]);
    return 'ok:'.$token;
}
function tgVisitApply(array $actor,string $token):array{
    $data=transaction(static function()use($actor,$token){
        $r=one('SELECT payload FROM tg_guest_pending WHERE owner=? AND token=? AND expires>?',[$actor['id'],$token,time()]);
        if(!$r)return null;
        query('DELETE FROM tg_guest_pending WHERE owner=? AND token=?',[$actor['id'],$token]);
        return json_decode($r['payload'],true,16,JSON_THROW_ON_ERROR);
    });
    if(!$data)return tgVisitPage("Кнопка уже использована или устарела. Проверьте раздел «Мои брони».");
    if(isset($data['cancel'])){
        $row=$data['cancel'];
        $removed=removeBooking($row['id'],$actor['id'],$row);
        if(!$removed)return tgVisitPage('Бронь изменилась или уже недоступна для отмены. Проверьте «Мои брони».');
        return tgVisitPage("Бронь отменена.\n\n".tgVisitSummary($row));
    }
    $data['requestId']=$token;
    saveBooking($data,$actor);
    $row=['label'=>roomLayout()[$data['table']]['label'],'start_at'=>$data['date'].' '.$data['from'],'guests'=>$data['guests']];
    return tgVisitPage("✓ Бронь подтверждена\n\n".tgVisitSummary($row)."\n\n«Шишка» · Рязань, Краснорядская ул., 5\nИзменились планы? Отменить бронь можно в разделе «Мои брони».");
}

function tgVisitMine(array $actor,string $cancel,DateTimeImmutable $now):array{
    $items=myVisits($actor)['bookings'];$rows=[];$lines=['Мои брони в Telegram'];
    foreach($items as $i=>$row){
        $canCancel=$row['status']==='booked' && $row['start_at']>$now->format('Y-m-d H:i');
        $summary=tgVisitSummary($row);
        if($cancel===$row['id'] && $canCancel){
            $action=tgVisitConfirm($actor['id'],['cancel'=>$row]);
            return tgVisitPage("Отменить эту бронь?\n\n".$summary,[
                [tgVisitButton('Да, отменить бронь',$action)],[tgVisitButton('Нет, оставить','my')]]);
        }
        $lines[]=($i+1).'. '.$summary.($row['status']==='arrived'?' · В зале':'');
        if($canCancel)$rows[]=[tgVisitButton('Отменить · '.str_replace("\n",' · ',$summary),'x:'.$row['id'])];
    }
    if($cancel!=='')$lines[]='Эту бронь уже нельзя отменить.';
    elseif(!$items)$lines[]='У вас нет активных броней в этом боте.';
    $rows[]=[tgVisitButton('‹ Меню','home'),tgVisitButton('Новая бронь','book')];
    return tgVisitPage(implode("\n\n",$lines),$rows);
}

function tgGuestReply(array $actor,string $command,bool $callback):array{
    if(!preg_match('/^tg:[1-9][0-9]{0,15}$/D',$actor['id']??'')||!empty($actor['admin']))reject('denied',403);
    db()->exec('CREATE TABLE IF NOT EXISTS tg_guest_pending(owner TEXT PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
        token TEXT NOT NULL,payload TEXT NOT NULL,expires INTEGER NOT NULL)');
    $now=venueNow();$uid=$actor['id'];
    $stale='Эта кнопка устарела. Выберите дату заново или проверьте свои брони.';
    try{
        if($callback && preg_match('/^ok:([a-f0-9]{32})$/D',$command,$m))return tgVisitApply($actor,$m[1]);
        query('DELETE FROM tg_guest_pending WHERE owner=?',[$uid]);
        if(!$callback){
            $command=preg_match('/^\/(start|book|my|help)(?:@[A-Za-z0-9_]+)?(?:\s.*)?$/iD',trim($command),$m)?strtolower($m[1]):'home';
        }
        if($command==='home'||$command==='start')return tgVisitPage("«Шишка» · Рязань\nКраснорядская ул., 5\n\nВыберите дату, число гостей, время и столик. Бронь появится на сайте после подтверждения.",[
            [tgVisitButton('Забронировать столик','book')],[tgVisitButton('Мои брони','my'),tgVisitButton('Помощь','help')]]);
        if($command==='help')return tgVisitPage("Как забронировать столик\n\n/book — выбрать место и подтвердить бронь.\n/my — посмотреть или отменить бронь, созданную в этом боте.\n\nВремя московское. Брони, оформленные на сайте, доступны в личном кабинете shishka.shop.");
        if($command==='book')return tgVisitDates($now);
        if($command==='my')return tgVisitMine($actor,'',$now);
        if(preg_match('/^x:([a-f0-9]{32})$/D',$command,$m))return tgVisitMine($actor,$m[1],$now);

        if(!preg_match('/^([dgtp]):(\d{4}-\d\d-\d\d)(?::([1-6]))?(?::(\d\d:\d\d))?(?::([a-z0-9_-]{1,32}))?$/D',$command,$m))return tgVisitPage($stale);
        [, $step,$date]=$m;
        if($date<$now->format('Y-m-d')||$date>$now->modify('+13 days')->format('Y-m-d'))return tgVisitPage($stale);
        $heading=tgVisitLabel($date);
        if($step==='d'){
            $buttons=[];
            foreach(range(1,max(array_column(roomLayout(),'seats'))) as $n)$buttons[]=tgVisitButton((string)$n,"g:$date:$n");
            $rows=array_chunk($buttons,3);
            $rows[]=[tgVisitButton('‹ Другая дата','book')];
            return tgVisitPage("2 из 4 · Сколько будет гостей?\n\n".$heading,$rows);
        }
        $guests=(int)($m[3]??0);
        if(!$guests)return tgVisitPage($stale);
        $heading.=' · Гостей — '.$guests;
        $choices=tgVisitChoices($actor,$date,$guests,$now);
        if($step==='g'){
            $buttons=[];
            foreach($choices as $time=>$places)$buttons[]=tgVisitButton($time,"t:$date:$guests:$time");
            $rows=array_chunk($buttons,4);
            $rows[]=[tgVisitButton('‹ Число гостей','d:'.$date),tgVisitButton('Другая дата','book')];
            $title=$buttons?'3 из 4 · Выберите время прихода (МСК)':'Свободного времени на этот день нет. Попробуйте другую дату.';
            return tgVisitPage($title."\n\n".$heading,$rows);
        }
        $from=$m[4]??'';$places=$choices[$from]??[];
        $back=[tgVisitButton('‹ Другое время',"g:$date:$guests"),tgVisitButton('Другая дата','book')];
        if(!$places)return tgVisitPage('На это время уже нет свободных мест. Выберите другое время.',[$back]);
        if($step==='t'){
            $buttons=[];
            foreach($places as $id=>$p){
                $label=$p['label'].' · '.$p['seats'].' '.($p['seats']===1?'место':($p['seats']<5?'места':'мест'));
                $buttons[]=tgVisitButton($label,"p:$date:$guests:$from:$id");
            }
            $rows=array_chunk($buttons,2);$rows[]=$back;
            return tgVisitPage("4 из 4 · Выберите место\n\n".$heading.' · '.$from.' МСК',$rows);
        }
        $table=$m[5]??'';$backPlace=tgVisitButton('‹ Другой столик',"t:$date:$guests:$from");
        if(!isset($places[$table]))return tgVisitPage('Это место уже занято. Выберите другое.',[[$backPlace],$back]);
        $action=tgVisitConfirm($uid,compact('date','from','guests','table'));
        $summary=tgVisitSummary(['start_at'=>$date.' '.$from,'label'=>$places[$table]['label'],'guests'=>$guests]);
        return tgVisitPage("Проверьте бронь\n\n".$summary."\nРязань, Краснорядская ул., 5\n\nКоманда «Шишки» увидит ваш логин Telegram или числовой ID, если логина нет. Место закрепится за вами после подтверждения.",[
            [tgVisitButton('Подтвердить бронь',$action)],[$backPlace,tgVisitButton('В меню','home')]]);
    }catch(ApiException $e){
        $messages=['tg-limit'=>'У вас уже есть бронь на это время или три активные брони. Проверьте «Мои брони».',
            'overlap'=>'Этот столик уже заняли. Пожалуйста, выберите другое место.',
            'closed'=>'В это время заведение закрыто. Выберите другое время.',
            'past'=>'Выбранное время уже прошло. Выберите новое.','invalid'=>$stale,'guests'=>$stale];
        if(!isset($messages[$e->getMessage()]))throw $e;
        return tgVisitPage($messages[$e->getMessage()]);
    }
}
