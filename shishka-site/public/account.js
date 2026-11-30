(async () => {
  'use strict';
  const ui=window.Shishka; await ui.ready;
  const t=ui.t, $=id=>document.getElementById(id), sheet=$('sheet'), content=$('sheet-content');
  const icons={
    vk: '<path fill="currentColor" stroke="none" d="M2 5h3.8c.3 4.7 2.4 7.8 4.1 8.2V5h3.6v4.8c1.8-.2 3.6-2.5 4.3-4.8h3.6c-.6 2.8-2.5 5.3-4.6 6.8 2.1 1.1 4.4 3.3 5.2 6.2h-4c-.9-2.3-2.5-4-4.5-4.3V18h-.5C6.5 18 2.7 13.7 2 5Z"/>',
    tg: '<path fill="currentColor" stroke="none" d="m2.3 10.4 17.9-7c1.2-.4 1.9.2 1.5 1.9L18.6 20c-.2 1.1-.8 1.4-1.7.8l-5.1-3.8-2.4 2.3c-.3.3-.5.5-.9.5l.4-5.2 9.4-8.5c.4-.4 0-.5-.5-.2L6.2 13.3 2 12c-1.2-.3-1.2-1.1.3-1.6Z"/>',
    phone: '<path d="m5.2 3.1 2.7-.1 1.6 4-1.7 1.8a13 13 0 0 0 7.4 7.4l1.8-1.8 4 1.7-.1 2.6a2.4 2.4 0 0 1-2.6 2.3C10.3 20.2 3.8 13.7 3 5.7a2.4 2.4 0 0 1 2.2-2.6Z"/>',

    stock:'<path d="M3 8 12 3l9 5v12H3zM7 20v-9h10v9M7 14h10m-10 3h10"/>',
    wallet:'<path d="M3 7V5a2 2 0 0 1 2-2h12v4M3 7h16a2 2 0 0 1 2 2v10H5a2 2 0 0 1-2-2z"/><path d="M21 11h-6v4h6"/><circle cx="17.5" cy="13" r=".5"/>',
    user:'<circle cx="12" cy="8" r="3.5"/><path d="M4.5 21v-2a7.5 7.5 0 0 1 15 0v2"/>',
    menu:'<path d="M3 5c3-.8 6-.2 9 1.6 3-1.8 6-2.4 9-1.6v14c-3-.8-6-.3-9 1.3-3-1.6-6-2.1-9-1.3zM12 6.6v13"/>',
    settings:'<path d="M3 7h7m4 0h7M3 17h3m5 0h10"/><circle cx="12" cy="7" r="2.3"/><circle cx="8.5" cy="17" r="2.3"/>',
    calendar:'<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4m10-4v4M3 10h18"/>',
    down:'<path d="m6 9 6 6 6-6"/>',close:'<path d="m6 6 12 12M18 6 6 18"/>',plus:'<path d="M12 5v14M5 12h14"/>',
    globe:'<circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/>',
    sun:'<circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19m0-14-1.5 1.5m-11 11L5 19"/>',
    moon:'<path d="M20 14a8 8 0 0 1-10-11A9 9 0 1 0 20 14z"/>',
    screen:'<rect x="3" y="4" width="18" height="13" rx="2"/><path d="M12 17v3m-5 1h10"/>',
    payment:'<rect x="2" y="5" width="20" height="14" rx="2.5"/><path d="M2 10h20M6 15h3"/>',
    bank:'<path d="m3 9 9-6 9 6zM5 11v7m5-7v7m4-7v7m5-7v7M3 21h18"/>',
    refresh:'<path d="M20 7a8 8 0 1 0 0 10M20 3v5h-5"/>',
    receipt:'<path d="M5 3h14v18l-3-1.5-4 1.5-4-1.5L5 21zM8 8h8m-8 4h8m-8 4h5"/>'
  };
  const icon=name=>'<i data-ai="'+name+'" aria-hidden="true"><svg viewBox="0 0 24 24">'+icons[name]+'</svg></i>';
  document.querySelectorAll('[data-ai]').forEach(el=>{el.innerHTML='<svg aria-hidden="true" viewBox="0 0 24 24">'+icons[el.dataset.ai]+'</svg>';});
  function esc(v) {return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
  function msg(k){return esc(t(k));}
  function storeInvite(v){try{if(v) sessionStorage.setItem('shishka.invite',v);else sessionStorage.removeItem('shishka.invite');}catch{}}
  const resetToken=new URLSearchParams(location.hash.slice(1)).get('reset');
  if(resetToken)history.replaceState(null,'',location.pathname+location.search);
  let visitFromMail=/^#visits-(confirm|cancel)-([a-f0-9]{32})$/.exec(location.hash);
  const initialInvite=new URLSearchParams(location.hash.slice(1)).get('invite');
  let invite='';try{invite=sessionStorage.getItem('shishka.invite')||'';}catch{}
  if(initialInvite){if(/^[A-Za-z0-9_-]{40,64}$/.test(initialInvite)){invite=initialInvite;storeInvite(invite);}history.replaceState(null,'',location.pathname+location.search+'#wallet');}
  let user=null,csrf='',connected=false, page='wallet',wallet=null,bookings=[],bookingSerial=0;
  let methods={yoo:{active:false,currencies:['RUB']},tbank:{active:false,currencies:['RUB']},cloud:{active:false,currencies:['RUB']}};
  const providerNames={yoo:'ЮKassa',tbank:'Т-Банк',cloud:'CloudPayments'};
  const errors={'reset-link':'Ссылка недействительна. Запросите новую.',closed:'Вне часов работы',past:'Выберите будущее время',captcha:'Проверка браузера не прошла. Попробуйте ещё раз.',offline:'Данные временно недоступны',https:'Для входа используйте HTTPS',credentials:'Неверная почта или пароль.',invalid:'Проверьте введённые данные',exists:'Этот адрес уже зарегистрирован',guests:'Укажите количество гостей',overlap:'Время пересекается с другой бронью',denied:'Недостаточно прав',limit:'Слишком много попыток. Попробуйте позже.',login:'Войдите, чтобы открыть кошелёк.',rates:'Курсы временно недоступны',service:'Платёжный сервис временно недоступен',mail:'Письмо не удалось отправить. Попробуйте позже.',code:'Код неверный или срок действия истёк',csrf:'Повторить'};
  function notice(key,inSheet=false){const el=$(inSheet?'sheet-error':'feedback');el.textContent=key?t(key):'';el.hidden=!key;}
  function showError(e){if(e.message==='captcha-required')return;notice(errors[e.message]||errors.offline,sheet.open);}
  async function api(action,data,query='',retry=true) {
    const options={credentials:'same-origin',cache:'no-store'};
    if(data!==undefined){options.method='POST';options.headers={'Content-Type':'application/json','X-CSRF-Token':csrf};options.body=JSON.stringify(data);}
    const res=await fetch('api/index.php?action='+action+query,options);
    const json=await res.json().catch(()=>{throw Error('offline');});
    if(json.error==='entry'){location.reload();throw Error('entry');}
    const stockAction=action==='stock'||action==='stock-minimum';
    if(retry && (json.error==='csrf'||(json.error==='login'&&user)||(json.error==='denied'&&stockAction&&user)) && action!=='state') {
      const former=user?.id||null,formerAdmin=Number(user?.admin)||0;
      const state=await api('state',undefined,'',false);
      user=state.user;csrf=state.csrf;methods=state.methods;connected=true;
      if((user?.id||null)!==former){wallet=null;render();throw Error('login');}
      if(formerAdmin!==(Number(user?.admin)||0))render();
      if(json.error==='csrf')return api(action,data,query,false);
    }
    const stockSnapshot=stockAction&&typeof json.configured==='boolean'&&Array.isArray(json.items);
    if(!res.ok||(json.error&&!stockSnapshot)) throw Error(json.error||'offline');
    return json;
  }
  function dateText(value,opts={}){return new Intl.DateTimeFormat(ui.prefs.lang,{timeZone:'Europe/Moscow',...opts}).format(value);}
  function today(){return new Intl.DateTimeFormat('sv-SE',{timeZone:'Europe/Moscow',dateStyle:'short'}).format(new Date());}
  function langName(code,locale=code){try{return new Intl.DisplayNames([locale],{type:'language'}).of(code)||code;}catch{return code;}}
  function ccName(code,locale=ui.prefs.lang){try{return new Intl.DisplayNames([locale],{type:'currency'}).of(code)||code;}catch{return code;}}
  function chargeMoney(minor,cc){return new Intl.NumberFormat(ui.prefs.lang,{style:'currency',currency:cc}).format(Number(minor)/100);}
  function displayStatic(){
    document.querySelectorAll('[data-t]').forEach(el=>{el.dataset.t=el.dataset.t||el.textContent.trim();el.textContent=t(el.dataset.t);});
    document.querySelectorAll('[aria-label]').forEach(el=>{el.dataset.aria=el.dataset.aria||el.getAttribute('aria-label');el.setAttribute('aria-label',t(el.dataset.aria));});
    document.title=t('Личный кабинет')+' · '+t('Шишка');
  }
  const inventory=window.createShishkaStock({api,ui});
  function setPage(want){
    const admin=Number(user?.admin)===1;
    page=want==='settings'||(admin&&['admin','stock'].includes(want))?want:'wallet';
    for(const el of document.querySelectorAll('[data-page]')){el.hidden=el.hasAttribute('data-admin')&&!admin;if(el.dataset.page===page)el.setAttribute('aria-current','page');else el.removeAttribute('aria-current');}
    for(const s of ['wallet','settings','admin','stock']) $('panel-'+s).hidden=s!==page;
    inventory.show(admin?user.id:null,page==='stock');
    if(page==='admin') loadBookings().catch(showError);
  }
  function empty(key){return '<div class="empty">'+icon('receipt')+'<span>'+msg(key)+'</span></div>';}
  let alertOwner=null,alertRequest=0;
  async function loadAlerts(){
    const owner=alertOwner;if(!owner||document.hidden)return;
    const seq=++alertRequest;
    try{
      const r=await api('stock-alerts');
      if(seq!==alertRequest||owner!==alertOwner)return;
      $('inventory-notices').hidden=!r.alerts.length;
      $('inventory-notice-list').innerHTML=r.alerts.map(a=>'<div class="line-row"><div><b>'+esc(a.material)+'</b><small>'+esc(a.warehouse)+' · '+msg('К закупке')+' '+esc(new Intl.NumberFormat(ui.prefs.lang,{maximumFractionDigits:6}).format(a.minimum-a.quantity))+' '+esc(a.unit)+'</small></div><button class="subbtn" data-read="'+esc(a.item_key)+'" data-created="'+esc(a.created)+'">'+msg('Прочитано')+'</button></div>').join('');
    }catch{}
  }
  $('inventory-notice-list').onclick=e=>{const b=e.target.closest('[data-read]');if(b)guarded(b,async()=>{await api('stock-read',{key:b.dataset.read,created:Number(b.dataset.created)});await loadAlerts();})(e);};
  setInterval(loadAlerts,60000);document.addEventListener('visibilitychange',loadAlerts);
  function render(){
    const owner=Number(user?.admin)===1?user.id:null;
    if(owner!==alertOwner){alertOwner=owner;++alertRequest;$('inventory-notices').hidden=true;$('inventory-notice-list').replaceChildren();if(owner)loadAlerts();}
    displayStatic();
    $('user-title').textContent=user?user.name:t('Гость');
    $('balance').textContent=wallet&&user?ui.money(wallet.balance/100):'—';
    $('balance-note').textContent=!user?t('Войдите, чтобы открыть кошелёк.'):wallet?(ui.prefs.currency==='RUB'?t('Сумма в рублях'):chargeMoney(wallet.balance,'RUB')):t('Нет данных о балансе');
    $('methods-list').innerHTML=Object.entries(methods).map(([id,m])=>'<button class="method-row" data-method="'+id+'"'+(m.active?'':' disabled')+'><span class="method-mark">'+icon(id==='cloud'?'payment':'bank')+'</span><span><b>'+providerNames[id]+'</b><small>'+msg(id==='cloud'?'Банковская карта':'СБП в рублях')+'</small></span>'+(m.active?'':'<span class="provider-note">'+msg('Подключение ожидается')+'</span>')+'</button>').join('');
    $('my-visits').hidden=!user;
    const unavailable=connected&&Object.values(methods).every(m=>!m.active);
    $('topup-button').disabled=unavailable;
    $('topup-button').querySelector('span').textContent=t(unavailable?'Пополнение временно недоступно':'Пополнить');
    $('refresh').hidden=!user;
    if(!user||!wallet||!wallet.orders.length) $('history').innerHTML=empty(!user?'Доступно после входа':!wallet?'Нет данных о балансе':'Операций пока нет');
    else $('history').innerHTML=wallet.orders.map(o=>'<div class="line-row"><div><b>'+msg('Пополнение')+' · '+providerNames[o.provider]+'</b><small>'+esc(dateText(new Date(o.created*1000),{dateStyle:'short',timeStyle:'short'}))+' · '+msg(({pending:'В процессе',paid:'Зачислено',canceled:'Отменено'})[o.status])+'</small></div><div><b>'+esc(chargeMoney(o.amount,o.currency))+'</b><small>'+msg('К зачислению')+' '+esc(chargeMoney(o.credit,'RUB'))+'</small></div>'+(o.status==='pending'?'<div class="row-buttons">'+(o.url?'<a class="subbtn" href="'+esc(o.url)+'">'+msg('Продолжить оплату')+'</a>':'')+'<button class="subbtn" data-check="'+esc(o.id)+'">'+msg('Проверить статус')+'</button></div>':'')+'</div>').join('');
    $('lang-value').textContent=langName(ui.prefs.lang);
    $('currency-value').textContent=ui.prefs.currency;
    $('rate-note').textContent=ui.fx.date?t('По курсу Банка России')+' · '+dateText(new Date(ui.fx.date+'T12:00:00Z'),{dateStyle:'medium'}):t('Курсы временно недоступны');
    document.querySelectorAll('[data-theme-pick]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.themePick===ui.prefs.theme)));
    setPage(location.hash.slice(1));
  }
  function openSheet(title,html){
    notice('',true); $('sheet-title').textContent=t(title); content.innerHTML=html;
    if(!sheet.open) sheet.showModal(); document.body.classList.add('lock');sheet.scrollTop=0;
  }
  $('close-sheet').onclick=()=>sheet.close(); sheet.addEventListener('close',()=>document.body.classList.remove('lock'));
  sheet.addEventListener('click',e=>{if(e.target===sheet){const b=sheet.getBoundingClientRect();if(e.clientX<b.left||e.clientX>b.right||e.clientY<b.top||e.clientY>b.bottom)sheet.close();}});
  const button=(key,id,primary=false)=>'<button type="button" id="'+id+'" class="acc-btn '+(primary?'primary':'')+'">'+msg(key)+'</button>';
  const submit=key=>'<button type="submit" class="acc-btn primary">'+msg(key)+'</button>';
  const field=(key,name,attrs)=>'<label><span>'+msg(key)+'</span><input name="'+name+'" '+attrs+'></label>';
  function guarded(el,fn){return async e=>{e?.preventDefault(); if(el?.disabled)return; if(el)el.disabled=true;notice('',sheet.open);try{await fn(e);}catch(err){showError(err);}finally{if(el?.isConnected)el.disabled=false;}};}
  function onForm(fn){const f=content.querySelector('form');f.onsubmit=guarded(f.querySelector('[type=submit]'),()=>fn(Object.fromEntries(new FormData(f))));}
  async function loadWallet(){if(user)wallet=await api('wallet'); render();}
  async function syncState(){
    const r=await api('state');connected=true;csrf=r.csrf;user=r.user;methods=r.methods;
    if(user){await ui.set(user);try{await loadWallet();}catch(e){wallet=null;render();showError(e);}}else {wallet=null;render();}
  }
  function attachCheck(root,purpose,onVerified){
    return window.ShishkaCaptcha.mount(root,{lang:ui.prefs.lang,purpose,onVerified,
      request:async(action,payload)=>{if(!connected)await syncState();return api(action,payload);}
    });
  }
  function auth(mode='login',email=''){
    const register=mode==='register';
    openSheet(register?'Регистрация':'Войти по почте','<form>'+field('Электронная почта','email','type="email" autocomplete="email" autocapitalize="none" spellcheck="false" required maxlength="254" value="'+esc(email)+'"')+(register?'':field('Пароль','password','type="password" autocomplete="current-password" required'))+'<div id="auth-check"></div>'+submit(register?'Получить код':'Войти')+'</form><button id="switch-auth" class="subbtn">'+msg(register?'Войти':'Создать аккаунт')+'</button>');
    if(!register){
      content.insertAdjacentHTML('beforeend',button('Забыли пароль?','forgot-password'));
      $('forgot-password').onclick=()=>recover(content.querySelector('[name=email]').value);
    }
    const check=attachCheck($('auth-check'),register?'request-code':'login');
    $('switch-auth').onclick=()=>auth(register?'login':'register',content.querySelector('[name=email]').value);
    onForm(async data=>{
      if(!connected) await syncState();
      const captchaPass=check.take();
      if(register){const r=await api('request-code',{email:data.email,lang:ui.prefs.lang,captchaPass});codeForm(data.email,r);}
      else {await api('login',{...data,captchaPass}); await afterAuth();}
    });
  }
  function recover(email=''){
    openSheet('Восстановление пароля','<form>'+field('Электронная почта','email','type="email" autocomplete="email" required maxlength="254" value="'+esc(email)+'"')+'<div id="reset-check"></div>'+submit('Отправить ссылку')+'</form>');
    const check=attachCheck($('reset-check'),'request-reset');
    onForm(async data=>{
      await api('request-reset',{email:data.email,captchaPass:check.take()});
      openSheet('Проверьте почту','<p>'+msg('Если адрес зарегистрирован, на него придёт ссылка для смены пароля.')+'</p>'+button('Войти','back-login'));
      $('back-login').onclick=()=>auth('login',data.email);
    });
  }
  function newPassword(token){
    openSheet('Восстановление пароля','<form>'+field('Новый пароль','password','type="password" autocomplete="new-password" minlength="10" maxlength="72" placeholder="'+msg('От 10 символов')+'" required')+submit('Сохранить')+'</form>'+button('Отправить ссылку','reset-again'));
    $('reset-again').onclick=()=>recover();
    onForm(async data=>{
      await api('reset-password',{token,password:data.password});await syncState();auth();notice('Пароль изменён. Войдите снова.',true);
    });
  }
  function codeForm(email,challenge) {
    openSheet('Проверьте почту','<form><p class="subtle">'+msg('Мы отправили шестизначный код на указанную почту. Он действует 10 минут.')+' <b dir="auto">'+esc(email)+'</b></p>'+
      field('Код из письма','code','type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" minlength="6" maxlength="6" required')+
      field('Имя для отображения','name','autocomplete="nickname" maxlength="40" required')+
      field('Пароль','password','type="password" autocomplete="new-password" minlength="10" maxlength="72" placeholder="'+msg('От 10 символов')+'" required')+submit('Подтвердить и создать аккаунт')+
      '</form><div id="resend-check" hidden></div><div class="form-actions"><button id="resend" class="subbtn"></button><button id="change-email" class="subbtn">'+msg('Изменить почту')+'</button></div>');
    const resend=$('resend');let until=Date.now()+challenge.resendIn*1000;
    function tick(){if(!resend.isConnected){clearInterval(timer);return;}const n=Math.max(0,Math.ceil((until-Date.now())/1000));resend.disabled=n>0;resend.textContent=t('Отправить код ещё раз')+(n?' ('+n+')':'');}
    const timer=setInterval(tick,1000);tick();
    resend.onclick=()=>{
      const panel=$('resend-check');panel.hidden=false;resend.hidden=true;
      const check=attachCheck(panel,'request-code',async()=>{
        try{
          challenge=await api('request-code',{email,lang:ui.prefs.lang,captchaPass:check.take()});
          until=Date.now()+challenge.resendIn*1000;
          if(!panel.isConnected)return;
          content.querySelector('[name=code]').value='';notice('Код отправлен',true);
        }catch(e){if(panel.isConnected)showError(e);}
        finally{if(panel.isConnected){panel.hidden=true;panel.replaceChildren();resend.hidden=false;tick();}}
      });
      check.focus();
    };
    $('change-email').onclick=()=>auth('register',email);
    onForm(async data=>{await api('register',{...ui.prefs,...data,email,challenge:challenge.challenge});await afterAuth();});
  }
  function openMailVisit(){
    history.replaceState(null,'',location.pathname+location.search+'#booking');
    window.ShishkaFloor.open({mine:true,highlight:visitFromMail[2],intent:visitFromMail[1]});visitFromMail=null;
  }
  async function afterAuth(){await syncState();if(invite) profile();else {sheet.close();if(visitFromMail)openMailVisit();else if(window.ShishkaFloor.hasDraft())window.ShishkaFloor.resume();}}
  function profile(){
    if(!user){auth();return;}
    openSheet('Профиль','<form>'+field('Имя для отображения','name','required maxlength="40" value="'+esc(user.name)+'"')+'<p class="subtle" dir="auto">'+esc(user.login)+'</p>'+submit('Сохранить')+'</form><div class="sheet-stack">'+(invite?button('Активировать доступ администратора','claim',true):'')+button('Выйти','logout')+'</div>');
    onForm(async d=>{user=(await api('profile',d)).user;render();sheet.close();notice('Сохранено');});
    if(invite)$('claim').onclick=guarded($('claim'),async()=>{user=(await api('owner',{token:invite})).user;storeInvite('');invite='';sheet.close();location.hash='admin';render();});
    $('logout').onclick=guarded($('logout'),async()=>{await api('logout',{});user=null;wallet=null;connected=false;render();sheet.close();await syncState();});
  }
  $('user-button').onclick=profile;
  async function savePrefs(next){
    if(user){const p={...ui.prefs,...next};const r=await api('preferences',p);user=r.user;}
    await ui.set(next);render();if(sheet.open)sheet.close();notice(user?'Настройки сохранены в профиле.':'Настройки сохранены на этом устройстве.');
  }
  function picker(kind){
    const lang=kind==='lang',set=lang?ui.supported:Object.keys(ui.fx.rates).sort(),current=ui.prefs[kind];
    openSheet(lang?'Выберите язык':'Выберите валюту',field(lang?'Поиск языка':'Поиск валюты','search','type="search" autocomplete="off"')+'<div class="choice-list" role="listbox"></div>');
    const input=content.querySelector('input'),list=content.querySelector('.choice-list');
    function filter(){const term=input.value.toLocaleLowerCase().trim();const available=set.map(code=>{
      const label=lang?langName(code):ccName(code);const local=lang?langName(code,ui.prefs.lang):code;
      const row=label===local?label:label+' · '+local;
      const aliases=lang?[langName(code,'ru'),langName(code,'en')]:[ccName(code,'ru'),ccName(code,'en')];
      return {code,row,search:[row,code,...aliases].join(' ').toLowerCase()};
    }).filter(o=>o.search.includes(term));
    list.innerHTML=available.length?available.map(o=>'<button role="option" data-code="'+o.code+'" aria-selected="'+(o.code===current)+'">'+esc(o.row)+'</button>').join(''):empty('Ничего не найдено');}
    input.oninput=filter;list.onclick=e=>{const b=e.target.closest('[data-code]');if(b)guarded(b,()=>savePrefs({[kind]:b.dataset.code}))(e);};filter();input.focus();
  }
  $('pick-lang').onclick=()=>picker('lang');$('pick-currency').onclick=()=>picker('currency');
  for(const b of document.querySelectorAll('[data-theme-pick]')) b.onclick=guarded(b,()=>savePrefs({theme:b.dataset.themePick}));
  function topup(preferred){
    if(!user){auth();return;}
    const all=Object.entries(methods), currencies=[...new Set(all.flatMap(([,v])=>v.currencies))];
    const initial=preferred&&methods[preferred]?methods[preferred].currencies[0]:(currencies.includes(ui.prefs.currency)?ui.prefs.currency:'RUB');
    openSheet('Пополнить','<form><label><span>'+msg('Валюта оплаты')+'</span><select name="currency">'+currencies.map(c=>'<option'+(initial===c?' selected':'')+'>'+c+'</option>').join('')+'</select></label>'+
      field('Сумма','amount','type="number" required step="0.01" min="0.01" inputmode="decimal" value="'+(initial==='RUB'?'500':'10')+'"')+'<label><span>'+msg('Способ оплаты')+'</span><select name="provider"></select></label>'+
      '<div class="pairline"><span>'+msg('К зачислению')+'</span><strong id="credit"></strong></div><p class="subtle" id="payment-hint"></p>'+submit('Перейти к оплате')+'</form>');
    const f=content.querySelector('form'), cc=f.elements.currency,provider=f.elements.provider,amount=f.elements.amount,submitButton=f.querySelector('[type=submit]');
    let oldKey='',id='';
    function estimate(){
      const available=methods[provider.value]?.active, fx=ui.fx.rates[cc.value],value=Number(amount.value),credit=Math.round(Math.round(value*100)*fx);
      $('credit').textContent=fx&&value>0?chargeMoney(credit,'RUB'):'—';
      $('payment-hint').textContent=!available?t('Нет подключённых способов для этой валюты'):t('Сумма зачисления фиксируется при создании платежа.')+' '+t('Допустимая сумма')+' '+chargeMoney(1000,'RUB')+' – '+chargeMoney(10000000,'RUB');
      submitButton.disabled=!available||!Number.isFinite(credit)||credit<1000||credit>10000000;
    }
    function methodOptions(){
      const options=all.filter(([,v])=>v.currencies.includes(cc.value));
      provider.innerHTML=options.map(([k,m])=>'<option value="'+k+'"'+(!m.active?' disabled':'')+'>'+providerNames[k]+' · '+msg(k==='cloud'?'Банковская карта':'СБП')+(!m.active?' · '+msg('Подключение ожидается'):'')+'</option>').join('');
      const pick=options.find(([k,m])=>k===preferred&&m.active)||options.find(([,m])=>m.active);if(pick)provider.value=pick[0];estimate();
    }
    cc.onchange=methodOptions;provider.onchange=estimate;amount.oninput=estimate;methodOptions();
    onForm(async data=>{
      const signature=JSON.stringify(data);
      if(signature!==oldKey){id=Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');oldKey=signature;}
      const order=await api('topup',{...data,id,rateDate:ui.fx.date});
      if(order.url) location.assign(order.url);else {sheet.close();await loadWallet();}
    });
  }
  $('balance-link').onclick=e=>{if(!user){e.preventDefault();auth();}};
  $('topup-button').onclick=()=>topup(); $('methods-list').onclick=e=>{const item=e.target.closest('[data-method]');if(item)topup(item.dataset.method);};
  $('refresh').onclick=guarded($('refresh'),async()=>{if(wallet){const pending=wallet.orders.filter(o=>o.status==='pending').slice(0,5);for(const o of pending)await api('check',{id:o.id});}await loadWallet();});
  $('history').onclick=e=>{const b=e.target.closest('[data-check]');if(b)guarded(b,async()=>{await api('check',{id:b.dataset.check});await loadWallet();})(e);};
  $('book-date').value=today();
  const statusText={booked:'Бронь',arrived:'Гости пришли',done:'Стол освободился',absent:'Не пришли'};
  function shiftButtons(b){
    const now=new Date(),start=new Date(b.start_at.replace(' ','T')+':00+03:00'),end=new Date(b.end_at.replace(' ','T')+':00+03:00');
    const actions=b.status==='arrived'?['done']:b.status==='booked'&&start<=now?(now<end?['arrived','absent']:['absent']):[];
    return '<div class="row-buttons">'+actions.map(s=>'<button type="button" class="subbtn" data-status="'+s+'" data-visit="'+esc(b.id)+'">'+msg(statusText[s])+'</button>').join('')+'</div>';
  }
  async function loadBookings(){
    const serial=++bookingSerial, date=$('book-date').value;
    if(!date)return;
    $('booking-list').innerHTML=empty('Данные загружаются');
    try{const r=await api('bookings',undefined,'&date='+encodeURIComponent(date));
      if(serial!==bookingSerial)return;bookings=r.bookings;
      $('booking-list').innerHTML=bookings.length?bookings.map(b=>'<div class="line-row"><div><b>'+msg('Столик')+' · '+esc(b.label)+'</b><small>'+esc(b.start_at)+' – '+esc(b.end_at.slice(0,10)===b.start_at.slice(0,10)?b.end_at.slice(11):b.end_at)+'</small></div><div dir="auto">'+[Number(b.walk_in)?t('Гости с улицы'):'',t(statusText[b.status]||'Бронь'),Number(b.confirmed)?t('Визит подтверждён'):'',b.guest_name,b.email,b.guests?t('Гостей')+' '+b.guests:'',b.note].filter(Boolean).map(v=>'<small>'+esc(v)+'</small>').join('')+'</div>'+shiftButtons(b)+(['done','absent'].includes(b.status)?'':'<button class="acc-btn" data-edit="'+esc(b.id)+'">'+msg('Редактировать')+'</button>')+'</div>').join(''):empty('Броней на эту дату нет');
    }catch(e){if(serial===bookingSerial)$('booking-list').innerHTML=empty('Данные временно недоступны');throw e;}
  }
  let tableNames;
  function bookForm(b){
    openSheet(b?'Редактировать':'Добавить бронь','<form>'+field('Дата','date','type="date" required value="'+esc(b?b.start_at.slice(0,10):$('book-date').value)+'"')+field('Столик','label','required list="floor-table-names" maxlength="32" placeholder="'+msg('Название или номер')+'" value="'+esc(b?.label||'')+'"')+
      '<div class="paired">'+field('Начало','from','type="time" required value="'+esc(b?b.start_at.slice(11):'18:00')+'"')+field('Окончание','to','type="time" required value="'+esc(b?b.end_at.slice(11):'20:00')+'"')+'</div><p id="night" class="subtle" hidden>'+msg('Следующий день')+'</p>'+
      '<datalist id="floor-table-names"></datalist>'+field('Гостей','guests','type="number" min="1" step="1" value="'+esc(b?.guests||'')+'"')+field('Гость или комментарий','note','maxlength="120" value="'+esc(b?.note||'')+'"')+submit('Сохранить')+'</form>'+(b?'<button id="delete-book" class="subbtn">'+msg('Удалить бронь')+'</button>':''));
    const f=content.querySelector('form');
    const suggestions=content.querySelector('datalist');
    if(!tableNames)tableNames=fetch('room.json').then(r=>r.json()).catch(e=>{tableNames=null;throw e;});
    tableNames.then(rows=>{for(const row of rows)suggestions.append(new Option(row.label,row.label));}).catch(()=>{});
    function night(){ $('night').hidden=!f.elements.to.value||f.elements.to.value>=f.elements.from.value; } f.oninput=night;night();
    onForm(async d=>{if(!d.guests)delete d.guests;await api('book',{...d,id:b?.id||''});$('book-date').value=d.date;sheet.close();await loadBookings();notice('Сохранено');});
    if(b)$('delete-book').onclick=()=>{openSheet('Подтвердить удаление?','<p>'+msg('Столик')+' '+esc(b.label)+' · '+esc(b.start_at)+'</p><div class="form-actions">'+button('Удалить','yes-delete',true)+button('Отмена','no-delete')+'</div>');$('no-delete').onclick=()=>bookForm(b);$('yes-delete').onclick=guarded($('yes-delete'),async()=>{await api('delete',{id:b.id});sheet.close();await loadBookings();});};
  }
  $('shift-today').onclick=()=>{$('book-date').value=today();loadBookings().catch(showError);};
  async function walkInForm(preferred=''){
    const info=await api('walk-in');
    const tables=Object.entries(info.tables);
    if(!info.close||tables.every(([,p])=>p.busy)){
      openSheet('Гости с улицы','<p>'+msg(info.close?'Сейчас все столики заняты.':'Вне часов работы')+'</p>');return;
    }
    const options=tables.map(([id,p])=>'<option value="'+esc(id)+'" '+(p.busy?'disabled':'')+'>'+esc(p.label)+(p.busy?' · '+msg('Занято'):'')+'</option>').join('');
    openSheet('Гости с улицы','<form><label>'+msg('Столик')+'<select name="table">'+options+'</select></label><p class="subtle" id="walk-limit" aria-live="polite"></p>'+
      field('Гостей','guests','type="number" min="1" required step="1" value="1"')+
      field('Окончание','until','type="datetime-local" required')+submit('Посадить гостей')+'</form>');
    const f=content.querySelector('form'),fields=f.elements;
    fields.table.value=tables.find(([id,p])=>id===preferred&&!p.busy)?.[0]||tables.find(([,p])=>!p.busy)[0];
    const update=()=>{
      const p=info.tables[fields.table.value];
      $('walk-limit').textContent=t(p.next?'Следующая бронь':'Свободно до закрытия')+' · '+(p.until.slice(0,10)===info.now.slice(0,10)?p.until.slice(11):p.until);
      fields.guests.max=String(p.seats);fields.guests.value=Math.min(Number(fields.guests.value)||1,p.seats);
      fields.until.min=info.now.replace(' ','T');fields.until.max=p.until.replace(' ','T');fields.until.value=p.suggested.replace(' ','T');
    };
    update();fields.table.onchange=update;
    const requestId=Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('');
    onForm(async d=>{
      try{await api('walk-in',{...d,until:d.until.replace('T',' '),requestId});}
      catch(e){if(['closed','overlap','past'].includes(e.message))await walkInForm(d.table);throw e;}
      $('book-date').value=today();sheet.close();await loadBookings();notice('Гости пришли');
    });
  }
  $('walk-in').onclick=guarded($('walk-in'),()=>walkInForm());
  $('edit-hours').onclick=guarded($('edit-hours'),async()=>{
    const {week}=await api('hours');
    const days=Array.from({length:7},(_,i)=>new Intl.DateTimeFormat(ui.prefs.lang,{weekday:'long',timeZone:'UTC'}).format(new Date(Date.UTC(2024,0,1+i))));
    openSheet('Часы работы','<form>'+days.map((day,i)=>{
      const times=week?.[i],closed=week!==null&&times===null;
      return '<fieldset class="hours-day"><legend>'+esc(day)+'</legend><label><input type="checkbox" name="off'+i+'" '+(closed?'checked':'')+'>'+msg('Выходной')+'</label><div class="paired">'+field('Начало','a'+i,'type="time" value="'+esc(times?.[0]||'')+'"')+field('Окончание','b'+i,'type="time" value="'+esc(times?.[1]||'')+'"')+'</div></fieldset>';
    }).join('')+submit('Сохранить')+'</form>');
    const f=content.querySelector('form');
    const toggle=()=>days.forEach((_,i)=>{for(const k of ['a','b']){const el=f.elements[k+i];el.disabled=f.elements['off'+i].checked;el.required=!el.disabled;}});
    f.onchange=toggle;toggle();
    onForm(async()=>{await api('opening-hours',{week:days.map((_,i)=>f.elements['off'+i].checked?null:[f.elements['a'+i].value,f.elements['b'+i].value])});sheet.close();notice('Сохранено');});
  });
  $('book-date').onchange=()=>loadBookings().catch(showError);$('add-book').onclick=()=>bookForm();
  $('admin-floor').onclick=()=>window.ShishkaFloor.open({date:$('book-date').value||today()});
  window.addEventListener('floor-change',()=>{if(page==='admin')loadBookings().catch(showError);});
  window.addEventListener('floor-edit',e=>{if(Number(user?.admin)===1)bookForm(e.detail);});
  window.addEventListener('floor-login',()=>auth());
  $('booking-list').onclick=e=>{const status=e.target.closest('[data-status]');
    if(status){if(!window.confirm(t(statusText[status.dataset.status])+'?'))return;guarded(status,async()=>{await api('visit-status',{id:status.dataset.visit,status:status.dataset.status});await loadBookings();})(e);return;}
    const b=e.target.closest('[data-edit]');if(b)bookForm(bookings.find(x=>x.id===b.dataset.edit));};
  window.addEventListener('hashchange',()=>{
    const token=new URLSearchParams(location.hash.slice(1)).get('reset');
    if(token){history.replaceState(null,'',location.pathname+location.search);newPassword(token);return;}
    const mail=/^#visits-(confirm|cancel)-([a-f0-9]{32})$/.exec(location.hash);
    if(mail){visitFromMail=mail;if(user)openMailVisit();else auth();return;}
    notice('');setPage(location.hash.slice(1));
  });
  window.addEventListener('shishka-rates',render);
  window.addEventListener('pageshow',e=>{if(e.persisted)syncState().catch(showError);});
  window.addEventListener('pageshow',e=>{if(e.persisted)location.reload();});
  window.addEventListener('pagehide',()=>{
    ++bookingSerial;bookings=[];user=null;wallet=null;connected=false;
    content.replaceChildren();if(sheet.open)sheet.close();$('booking-list').replaceChildren();render();
  });
  render();
  try{
    await syncState();
    if(resetToken)newPassword(resetToken);
    else if(visitFromMail){if(user)openMailVisit();else auth();}
    else if(invite) profile();
    else if(location.hash==='#booking'){
      if(window.ShishkaFloor.hasDraft()&&!user)auth();else window.ShishkaFloor.resume();
    }else if(location.hash==='#admin'&&Number(user?.admin)===1){
      const edit=window.ShishkaFloor.takeEdit();
      if(edit){$('book-date').value=edit.date;await loadBookings();const row=bookings.find(b=>b.id===edit.id);if(row)bookForm(row);}
    }
    const id=new URLSearchParams(location.search).get('payment');
    if(id&&user&&/^[a-f0-9]{32}$/.test(id)){await api('check',{id});await loadWallet();history.replaceState(null,'',location.pathname+'#wallet');}
  }catch(e){showError(e);}
})();
