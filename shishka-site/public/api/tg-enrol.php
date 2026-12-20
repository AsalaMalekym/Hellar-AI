<?php
declare(strict_types=1);
if(!defined('SHISHKA_API')){http_response_code(404);exit;}

// One-time enrollment of the preselected mailbox by the verified creator of the
// existing staff chat. No generic role-management or password-reset command.
function tgStaffAddress(string $email):bool{
    return hash_equals('2a32cae2b2f272fa6d1ae77d1442315f7e26cf07a2457ade17c7ff06f5be5c3a',
        hash('sha256','shishka.roster.20261220.'.$email));
}
function tgStaffCreator(array $members,string $id):bool{
    foreach($members as $m)if(($m['status']??'')==='creator'&&empty($m['user']['is_bot'])&&(string)($m['user']['id']??'')===$id)return true;
    return false;
}
function tgEnrolStaff(array $cfg,array $in):?array{
    if(time()>strtotime('2026-12-21 04:00 UTC'))return null;
    $initial=$in['callback']===null && strpos($in['data'],'/staff ')===0;
    if($initial){
        [$address,$target]=array_pad(explode(' ',strtolower(trim(substr($in['data'],7))),2),2,'');
        return tgPrepareStaff($cfg,$in['id'],$address,$target);
    }
    if(!$in['callback'])return null;
    return tgStaffAction($cfg,$in,null);
}
// A setup request only prepares the specific account and owner's private prompt.
// Password generation always needs a verified Telegram callback from that owner.
function tgPrepareStaff(array $cfg,string $owner,string $email,string $target):?array{
    if(!tgStaffAddress($email))return null;
    return tgStaffAction($cfg,['id'=>$owner],$email,$target);
}
function tgStaffAction(array $cfg,array $in,?string $request,string $target=''):?array{
    if(time()>strtotime('2026-12-21 04:00 UTC'))return null;
    $current=$cfg['chat'];
    $bot=explode(':',$cfg['token'])[0];
    $upgraded='170e2b29999cdfe3fd2c0b1b63e97dd3282f20bffb53c688615f1d61c7387aa6';
    $flag='venue-enrol-20261220';
    $initial=$request!==null;
    if($initial&&$target!=='')$cfg['chat']=$target;
    if(!hash_equals($upgraded,hash('sha256',$bot.':'.$cfg['chat'])))return null;
    $group=['chat_id'=>$cfg['chat']];
    $lock=fopen(privateDir().'/enrol-20261220.lock','c');
    if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return null;
    try{
        $state=json_decode(one('SELECT v FROM venue_settings WHERE k=?',[$flag])['v']??'{}',true);
        if(!empty($state['done']))return null;
        if(!$initial && (!$in['callback']||($state['owner']??'')!==$in['id']||($state['expires']??0)<time()||
           !preg_match('/^staff:(private|group):([a-f0-9]{24})$/D',$in['data'],$m)||!hash_equals($state['nonce'],$m[2])))return null;
        $chat=telegramRequest($cfg,'getChat',$group);
        if(!bookingTelegramPrivateGroup($cfg,$chat)||($chat['title']??'')!=='Шишка | Брони с сайта'||
           !tgStaffCreator(telegramRequest($cfg,'getChatAdministrators',$group),$in['id']))return null;
        if($initial){
            // Telegram preserved the group and its creator, but assigned a new chat ID.
            if($current!==$cfg['chat']){
                if(!hash_equals('b41d866fea18feeca47f4798ffc9516b3928958f7c74b64b39b6654c96dc2008',hash('sha256',$bot.':'.$current)))return null;
                $temp=tempnam(privateDir(),'migrate-');
                try{
                    $json=json_encode($cfg,JSON_THROW_ON_ERROR);
                    if(!$temp||dirname($temp)!==privateDir()||!chmod($temp,0600)||file_put_contents($temp,$json)!==strlen($json))throw new RuntimeException();
                    if(!sendBookingTelegram($cfg,"✅ Уведомления подключены к супергруппе.\nСюда поступают брони с сайта и из бота. Это проверка связи, столик не занят."))throw new RuntimeException();
                    if(!rename($temp,bookingTelegramFile())||bookingTelegramConfig()!==$cfg)throw new RuntimeException();
                    register_shutdown_function('deliverBookingTelegram');
                }finally{if($temp && is_file($temp))@unlink($temp);}
            }
            $members=telegramRequest($cfg,'getChatMemberCount',$group);
            if(!is_int($members)||$members<2)throw new RuntimeException();
            $state=transaction(static function()use($request,$flag,$in,$state,$members){
                $row=one('SELECT id,hash,admin FROM users WHERE login=?',[$request]);
                $fresh=!$row;
                if($row && !empty($state['new']) && $state['uid']===$row['id'] && $state['tag']===hash('sha256',$row['hash']))$fresh=true;
                if(!$row){
                    $row=['id'=>bin2hex(random_bytes(16)),'hash'=>password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT)];
                    query("INSERT INTO users(id,login,hash,name,theme,lang,currency,admin) VALUES(?,?,?,'Администратор','dark','ru','RUB',1)",[$row['id'],$request,$row['hash']]);
                }
                $record=['members'=>$members,'new'=>$fresh,'uid'=>$row['id'],'owner'=>$in['id'],'expires'=>time()+3600,
                    'tag'=>hash('sha256',$row['hash']),'nonce'=>bin2hex(random_bytes(12))];
                query('INSERT INTO venue_settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v',[$flag,json_encode($record)]);
                return $record;
            });
            $text=$state['new']?'Аккаунт администратора создан.':'Такой аккаунт уже есть. Подтверждение назначит права администратора и заменит прежний пароль сайта.';
            return tgVisitPage($text."\n\n".$request."\nУчастников группы — ".$members.".\nКуда отправить новый пароль сайта? Участники группы смогут работать с бронями, складом и аналитикой. Доступ к почте не передаётся.",[
                [tgVisitButton('Только мне в личный чат','staff:private:'.$state['nonce'])],
                [tgVisitButton('В группу «Шишка | Брони с сайта»','staff:group:'.$state['nonce'])]]);
        }
        $row=one('SELECT id,login,hash FROM users WHERE id=?',[$state['uid']]);
        if(!$row || !tgStaffAddress($row['login']) || !hash_equals($state['tag'],hash('sha256',$row['hash'])))return null;
        $shared=$m[1]==='group';
        if($shared && telegramRequest($cfg,'getChatMemberCount',$group)!==($state['members']??0))return ['text'=>'Состав группы изменился. Пароль не отправлен.'];
        $destination=$shared?$cfg['chat']:$in['id'];
        $password=rtrim(strtr(base64_encode(random_bytes(18)),'+/','-_'),'=');
        $hash=password_hash($password,PASSWORD_DEFAULT);
        if(!password_verify($password,$hash))throw new RuntimeException();
        $text="<b>Шишка · Панель администратора</b>\n\nhttps://shishka.shop/account.html#admin\n\nЛогин — <code>".htmlspecialchars($row['login'],ENT_QUOTES,'UTF-8')."</code>\nПароль сайта — <tg-spoiler>".$password."</tg-spoiler>\n\nНажмите на скрытую строку, чтобы увидеть пароль. Не передавайте доступ посторонним.";
        $sent=telegramRequest($cfg,'sendMessage',['chat_id'=>$destination,'text'=>$text,'parse_mode'=>'HTML',
            'link_preview_options'=>['is_disabled'=>true],'protect_content'=>true,'disable_notification'=>true]);
        if(empty($sent['message_id'])||(string)($sent['chat']['id']??'')!==$destination)throw new RuntimeException();
        transaction(static function()use($flag,$row,$hash,$sent){
            $id=$row['id'];
            if(!query('UPDATE users SET admin=1,hash=? WHERE id=? AND hash=?',[$hash,$id,$row['hash']])->rowCount())throw new RuntimeException();
            query('DELETE FROM password_resets WHERE owner=?',[$id]);
            query('INSERT INTO password_versions VALUES(?,1) ON CONFLICT(owner) DO UPDATE SET version=version+1',[$id]);
            query('UPDATE venue_settings SET v=? WHERE k=?',[json_encode(['done'=>true,'message'=>(int)$sent['message_id']]),$flag]);
        });
        $check=one('SELECT hash,admin FROM users WHERE id=? AND login=?',[$row['id'],$row['login']]);
        if(!$check || (int)$check['admin']!==1 || !password_verify($password,$check['hash']))throw new RuntimeException();
        $status=$shared?'в закрытую группу.':'в этот личный чат.';
        if($shared){
            $pinned=false;
            try{
                $pinned=telegramRequest($cfg,'pinChatMessage',$group+['message_id'=>$sent['message_id'],'disable_notification'=>true])===true;
            }catch(Throwable $e){}
            $status.=$pinned?' Сообщение закреплено.':' У бота не получилось закрепить сообщение. Закрепить его может администратор группы.';
        }
        return ['text'=>'Права администратора и пароль сайта проверены. Данные отправлены '.$status];
    }finally{fclose($lock);}
}
