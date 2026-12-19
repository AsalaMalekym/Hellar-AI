(() => {
  'use strict';
  const ui=window.Shishka, t=ui.t;
  const esc=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  const msg=key=>esc(t(key));
  const icons={
    room:'<path d="M3 3h18v18H3v-6m0-4V3m5 4h4v3H8zm6 7h4v4h-4z"/>',
    people:'<circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2m1-15a3 3 0 0 1 0 6m1 3a5 5 0 0 1 4 5"/>'
  };
  const icon=name=>'<svg viewBox="0 0 24 24" aria-hidden="true">'+icons[name]+'</svg>';
  const $=id=>dialog.querySelector('#'+id);
  const dialog=document.createElement('dialog');
  dialog.id='floor-dialog';dialog.setAttribute('aria-labelledby','floor-title');
  document.body.append(dialog);
  let layout=[],availability=null,selected='',csrf='',sequence=0,loadingLayout=null,refreshTimer=null;
  let sending=false,receipt=null,attempt=null,myOpen=false,focusBack=null;
  let mailVisit='',mailAction='',reminder=false,offerEnd='';
  const errorText={closed:'Вне часов работы',past:'Выберите будущее время',invalid:'Проверьте дату и время',overlap:'Место только что заняли. Выберите другое время.',guests:'Укажите количество гостей',limit:'Попробуйте позже',login:'Для бронирования войдите в аккаунт.',missing:'Нет данных о занятости'};
  const draftKey='shishka.visit.draft',editKey='shishka.visit.edit';
  function readDraft(key){try{return JSON.parse(sessionStorage.getItem(key));}catch{return null;}}
  function writeDraft(key,value){try{if(value)sessionStorage.setItem(key,JSON.stringify(value));else sessionStorage.removeItem(key);}catch{}}
  async function request(action,params,post=false){
    const opts={credentials:'same-origin',cache:'no-store'};
    let url='api/index.php?action='+action;
    if(post){opts.method='POST';opts.headers={'Content-Type':'application/json','X-CSRF-Token':csrf};opts.body=JSON.stringify(params);}
    else if(params)url+='&'+new URLSearchParams(params);
    const res=await fetch(url,opts);
    const json=await res.json().catch(()=>{throw Error('offline');});
    if(!res.ok||json.error)throw Error(json.error||'offline');
    return json;
  }
  function moscowNow(date=new Date()){
    const parts=Object.fromEntries(new Intl.DateTimeFormat('en-GB',{timeZone:'Europe/Moscow',year:'numeric',month:'2-digit',day:'2-digit',hour:'2-digit',minute:'2-digit',hourCycle:'h23'}).formatToParts(date).map(p=>[p.type,p.value]));
    return {date:parts.year+'-'+parts.month+'-'+parts.day,time:parts.hour+':'+parts.minute};
  }
  function defaults(){
    const start=Math.ceil((Date.now()+60000)/1800000)*1800000;
    const a=moscowNow(new Date(start));
    return {date:a.date,from:a.time};
  }
  function slot(){return {date:$('floor-date').value,from:$('floor-from').value};}
  function valid(s){return s.date&&s.from;}
  function isPast(s){const n=moscowNow();return s.date+' '+s.from<n.date+' '+n.time;}
  function note(key){const n=$('floor-notice');if(n){n.hidden=!key;n.textContent=key?t(key):'';}}
  function field(key,id,type,value){
    return '<label>'+msg(key)+'<input id="'+id+'" type="'+type+'" required value="'+esc(value)+'"></label>';
  }
  function drawing(){
    const chairs=[[75,33],[120,32],[75,96],[120,95],[303,31],[322,93],[280,106],[313,105],[299,166],
      [25,198],[25,234],[132,198],[132,234],[269,190],[269,224],[269,252],[369,190],[369,224],[369,252]];
    return '<svg class="drawing" viewBox="0 0 400 420" aria-hidden="true"><path class="wall" d="M15 101 16 19 385 17 386 402 15 403 15 160"/><path class="pencil" d="M19 101 20 23 382 21 382 398 19 400 19 161M15 101l37 17m-37 40c20-1 35-18 37-40"/>'+
      '<path class="bench" d="M139 308 373 305 375 340 140 344z"/><path class="bench" d="M30 329l23-1 1 60-23 2z"/>'+
      chairs.map(([x,y])=>'<rect class="chair" x="'+x+'" y="'+y+'" rx="3" width="13" height="10"/>').join('')+
      [181,256,330].map(x=>'<circle class="chair" cx="'+x+'" cy="365" r="8"/>').join('')+'</svg>';
  }
  function createModal(s){
    dialog.innerHTML='<div class="floor-wrap"><div class="floor-head"><h2 id="floor-title">'+msg('План зала')+'</h2><div class="floor-head-links"><button type="button" class="floor-text-button" id="floor-my" hidden>'+msg('Мои бронирования')+'</button><button class="floor-close" id="floor-close" aria-label="'+msg('Закрыть')+'">×</button></div></div>'+
    '<div class="floor-time">'+field('Дата','floor-date','date',s.date)+field('Время прихода','floor-from','time',s.from)+'<label>'+msg('Гостей')+'<select id="floor-party">'+Array.from({length:6},(_,i)=>'<option>'+String(i+1)+'</option>').join('')+'</select></label><small class="floor-zone" id="floor-zone"></small></div>'+
    '<section class="floor-mine" id="floor-mine" hidden></section><div class="floor-layout"><div><div class="floor-map" role="group" aria-label="'+msg('План зала')+'">'+drawing()+
    '<span class="floor-fixture floor-door">'+msg('Вход')+'</span><span class="floor-fixture floor-till">'+msg('Касса')+'</span><div id="floor-places"></div></div>'+
    '<div class="floor-legend"><span><i class="free"></i>'+msg('Свободно')+'</span><span><i class="busy"></i>'+msg('Занято')+'</span></div></div>'+
    '<div><p class="floor-notice" id="floor-notice" role="status" hidden></p><section class="floor-details" id="floor-details" aria-live="polite"></section></div></div></div>';
    $('floor-party').value=String(Math.min(6,Math.max(1,Number(s.guests)||1)));
    $('floor-party').onchange=()=>{receipt=null;attempt=null;paint();};
    $('floor-close').onclick=()=>{if(!sending)dialog.close();};
    $('floor-my').onclick=()=>{myOpen=!myOpen;showMine();};
    for(const id of ['floor-date','floor-from']) $(id).oninput=()=>{offerEnd='';receipt=null;attempt=null;refresh(true);};
    $('floor-places').onclick=e=>{
      const b=e.target.closest('[data-table]');if(!b||sending)return;
      selected=b.dataset.table;receipt=null;attempt=null;note('');paint();
      if(matchMedia('(max-width:680px)').matches)$('floor-details').scrollIntoView({block:'nearest',behavior:'smooth'});
    };
  }
  function placeButtons(){
    $('floor-places').innerHTML=layout.map(p=>'<button type="button" class="floor-place floor-'+p.id+'" data-table="'+p.id+'"><strong>'+esc(p.label)+'</strong><small><i class="state-dot"></i>'+p.seats+'</small></button>').join('');
  }
  function paint(){
    const closed=availability&&!availability.admin&&!availability.withinHours;
    $('floor-zone').textContent=t('Время по Москве')+(closed?' · '+t('Вне часов работы'):'');
    for(const place of layout){
      const b=dialog.querySelector('[data-table="'+place.id+'"]');if(!b)continue;
      const entry=availability?.tables[place.id];const status=closed?'closed':entry?(entry.busy?'busy':'free'):'unknown';
      b.dataset.state=status;b.setAttribute('aria-pressed',String(selected===place.id));
      b.setAttribute('aria-label',place.label+', '+t('Мест')+' '+place.seats+', '+t(closed?'Вне часов работы':entry?(entry.busy?'Занято':'Свободно'):'Нет данных о занятости'));
    }
    $('floor-my').hidden=!availability?.signedIn;
    if(!availability?.signedIn){myOpen=false;$('floor-mine').hidden=true;}
    details();
  }
  async function loadLayout(){
    if(!layout.length){
      if(!loadingLayout)loadingLayout=fetch('room.json').then(r=>{if(!r.ok)throw Error('offline');return r.json();}).finally(()=>{loadingLayout=null;});
      layout=await loadingLayout;
    }
  }
  async function refresh(reset=false,initial=false){
    const seq=++sequence,s=slot();
    if(reset){availability=null;note('');paint();}
    if(!valid(s)){availability=null;paint();note('Проверьте дату и время');return;}
    try{
      await loadLayout();
      if(!dialog.open||seq!==sequence)return;
      if(!$('floor-places').children.length){placeButtons();paint();}
      const data=await request('floor',initial?{...s,initial:'1'}:s);
      if(!dialog.open||seq!==sequence)return;
      if(data.slot){
        $('floor-date').value=data.slot.date;
        $('floor-from').value=data.slot.from;
      }
      csrf=data.csrf;
      const changed=!availability||JSON.stringify(availability)!==JSON.stringify(data);
      if(!availability)note('');availability=data;if(changed)paint();
    }catch{
      if(!dialog.open||seq!==sequence)return;
      availability=null;paint();note('Нет данных о занятости');
    }
  }
  function renderBooking(b){
    return '<div class="floor-schedule"><b>'+esc(b.start_at)+'</b>'+
      [b.guest_name,b.email,b.note,b.guests?t('Гостей')+' '+b.guests:''].filter(Boolean).map(v=>'<span dir="auto">'+esc(v)+'</span>').join('')+
      '<button class="floor-text-button" data-edit-visit="'+esc(b.id)+'">'+msg('Редактировать')+'</button></div>';
  }
  async function alternatives(host,p){
    const guests=Number($('floor-party').value);
    try{
      const r=await request('suggestions',{...slot(),table:p.id,guests});if(!host.isConnected)return;
      host.textContent='';
      const heading=document.createElement('h4');heading.textContent=t('Свободные варианты');host.append(heading);
      if(!r.options.length){const text=document.createElement('p');text.textContent=t('На ближайшую неделю вариантов нет.');host.append(text);return;}
      for(const option of r.options){
        const button=document.createElement('button');button.type='button';button.className='floor-text-button';
        button.textContent=option.label+' · '+visitTime(option.start);
        button.onclick=()=>{offerEnd='';selected=option.table;$('floor-date').value=option.start.slice(0,10);$('floor-from').value=option.start.slice(11);receipt=null;attempt=null;refresh(true);};
        host.append(button);
      }
    }catch{if(host.isConnected)host.textContent=t('Данные временно недоступны');}
  }
  function details(){
    const box=$('floor-details'),p=layout.find(x=>x.id===selected),state=availability?.tables[selected];
    if(receipt){box.innerHTML='<div class="floor-detail-stack"><h3>'+msg('Бронь подтверждена')+'</h3><p>'+esc(receipt.place)+' · '+esc(visitTime(receipt.date+' '+receipt.from))+'</p><p class="floor-sub">'+msg('Гостей')+' '+esc(receipt.guests)+'</p><button type="button" id="floor-calendar" class="button gold">'+msg('Добавить в календарь')+'</button><button type="button" id="floor-again" class="button outline">'+msg('Выбрать другое место')+'</button></div>';
      $('floor-calendar').onclick=()=>downloadVisit(receipt.id,receipt.place,receipt.date+' '+receipt.from);
      $('floor-again').onclick=()=>{receipt=null;selected='';paint();};return;
    }
    if(!p){box.innerHTML='<div class="floor-intro">'+icon('room')+'<h3>'+msg('Выберите место на схеме')+'</h3></div>'+(!availability?'<button class="floor-text-button" id="floor-retry">'+msg('Обновить')+'</button>':'');retry();return;}
    let html='<h3>'+esc(p.label)+'</h3><p class="floor-sub">'+msg('Мест')+' · '+p.seats+'</p>';
    if(!state){box.innerHTML=html+'<p class="floor-sub">'+msg('Нет данных о занятости')+'</p><button class="floor-text-button" id="floor-retry">'+msg('Обновить')+'</button>';retry();return;}
    if(availability.admin||availability.withinHours)html+='<p class="floor-status"><i class="'+(state.busy?'busy':'free')+'"></i>'+msg(state.busy?'Место занято на выбранное время.':'Место свободно на выбранное время.')+'</p>';
    const tooSmall=Number($('floor-party').value)>p.seats;
    if(state.busy||tooSmall||(!availability.admin&&!availability.withinHours)){
      if(tooSmall)html+='<p>'+msg('Недостаточно мест')+'</p>';
      if(!availability.withinHours)html+='<p>'+msg('Вне часов работы')+'</p>';
      const s=slot();
      const upcoming=!isPast(s);
      const canWait=!availability.admin&&state.busy&&!tooSmall&&availability.withinHours&&upcoming;
      if(canWait)html+='<button class="button outline" type="button" id="wait-toggle">'+msg(state.waiting?'Убрать из листа ожидания':'Сообщить, если освободится')+'</button>';
      box.innerHTML=html+(availability.admin?(state.bookings||[]).map(renderBooking).join(''):'')+'<div id="floor-options" class="floor-detail-stack">'+msg('Загрузка')+'</div>';
      if(canWait)$('wait-toggle').onclick=async e=>{
        if(!availability.signedIn){loginForPlace();return;}
        const b=e.currentTarget;b.disabled=true;
        try{
          const result=await request(state.waiting?'leave-waitlist':'waitlist',state.waiting?{id:state.waiting}:{...s,table:p.id,guests:Number($('floor-party').value)},true);
          await refresh();
          note(result.available?'Столик освободился':state.waiting?'Сохранено':'Сообщим на вашу почту, когда столик освободится.');
          window.dispatchEvent(new Event('floor-change'));
          if(myOpen)showMine();
        }catch(err){note(errorText[err.message]||'Попробуйте позже');}
        finally{if(b.isConnected)b.disabled=false;}
      };
      alternatives($('floor-options'),p);
      box.querySelectorAll('[data-edit-visit]').forEach(b=>b.onclick=()=>editVisit(b.dataset.editVisit,state.bookings));
      return;
    }
    if(!availability.admin&&isPast(slot())){box.innerHTML=html+'<p class="floor-sub">'+msg('Выберите будущее время')+'</p>';return;}
    if(!availability.signedIn){box.innerHTML=html+'<div class="floor-detail-stack"><p class="floor-sub">'+msg('Для бронирования войдите в аккаунт.')+'</p><button class="button gold" id="floor-login">'+msg('Войти и продолжить')+'</button></div>';
      $('floor-login').onclick=loginForPlace;return;
    }
    const previousNote=box.querySelector('[name=note]')?.value||'';
    box.innerHTML=html+'<form id="floor-form">'+(!availability.admin?'<label class="reminder-option"><input type="checkbox" name="remind" '+(reminder?'checked':'')+'>'+msg('Напомнить по почте за 2 часа')+'</label>':'')+
      (availability.admin?'<label>'+msg('Гость или комментарий')+'<input name="note" maxlength="120"></label>':'')+'<button class="button gold" type="submit">'+msg(availability.admin?'Добавить бронь':'Подтвердить бронь')+'</button></form>';
    const form=$('floor-form');
    if(form.elements.remind)form.elements.remind.onchange=()=>{reminder=form.elements.remind.checked;};
    if(form.elements.note)form.elements.note.value=previousNote;
    form.onsubmit=e=>{e.preventDefault();submitReservation(form,p);};
  }
  function loginForPlace(){
    writeDraft(draftKey,{...slot(),table:selected,guests:Number($('floor-party').value),offerEnd});
    if(/\/account\.(?:html|php)$/.test(location.pathname)){dialog.close();window.dispatchEvent(new Event('floor-login'));}
    else location.assign('account.html#booking');
  }
  function retry(){const b=$('floor-retry');if(b)b.onclick=()=>refresh(true);}
  async function submitReservation(form,p){
    if(sending||!availability||availability.tables[p.id].busy)return;
    const s=slot(),admin=availability.admin,count=Number($('floor-party').value);
    const parameters={...s,guests:count};
    const key=JSON.stringify([s,p.id,count,form.elements.note?.value||'']);
    if(!attempt||attempt.key!==key)attempt={key,id:Array.from(crypto.getRandomValues(new Uint8Array(16)),v=>v.toString(16).padStart(2,'0')).join('')};
    const payload=admin?{...parameters,label:p.label,note:form.elements.note.value,requestId:attempt.id}:{...parameters,table:p.id,remind:reminder,requestId:attempt.id};
    sending=true;form.querySelector('button').disabled=true;note('');
    const controls=dialog.querySelectorAll('.floor-time input,.floor-time select');controls.forEach(el=>el.disabled=true);
    try{
      const saved=await request(admin?'book':'reserve',payload,true);
      if(!admin&&saved.created)window.dispatchEvent(new Event('guest-booked'));
      receipt={...s,id:saved.id,place:p.label,guests:count};attempt=null;window.dispatchEvent(new Event('floor-change'));
      await refresh();if(dialog.open){details();if(myOpen)showMine();}
    }catch(e){
      if(dialog.open){await refresh();note(errorText[e.message]||'Попробуйте позже');}
    }finally{sending=false;controls.forEach(el=>el.disabled=false);if(form.isConnected)form.querySelector('button').disabled=false;}
  }
  function downloadVisit(id,label,start){
    const timestamp=value=>Date.parse(value.replace(' ','T')+':00+03:00');
    const begin=timestamp(start);
    const utc=ms=>new Date(ms).toISOString().replace(/[-:]/g,'').replace(/\.\d{3}/,'');
    const escaped=value=>String(value).replace(/\\/g,'\\\\').replace(/\r\n|[\r\n]/g,'\\n').replace(/[,;]/g,'\\$&');
    const encoder=new TextEncoder();
    function fold(line){
      let current='',length=0,lines=[];
      for(const char of line){
        const bytes=encoder.encode(char).length;
        if(length+bytes>75){lines.push(current);current=' ';length=1;}
        current+=char;length+=bytes;
      }
      return [...lines,current].join('\r\n');
    }
    const body=['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//Shishka//Reservations//RU','BEGIN:VEVENT','UID:'+id+'@shishka.shop','DTSTAMP:'+utc(Date.now()),'DTSTART:'+utc(begin),'SUMMARY:'+escaped(t('Шишка')+' · '+label),'LOCATION:'+escaped('Рязань, Краснорядская улица, 5'),'END:VEVENT','END:VCALENDAR'].map(fold).join('\r\n')+'\r\n';
    const url=URL.createObjectURL(new Blob([body],{type:'text/calendar;charset=utf-8'}));
    const link=document.createElement('a');link.href=url;link.download='shishka-'+start.slice(0,10)+'.ics';
    document.body.append(link);link.click();link.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
  }
  function editVisit(id,rows){
    const b=rows.find(x=>x.id===id);if(!b)return;
    if(/\/account\.(?:html|php)$/.test(location.pathname)){dialog.close();window.dispatchEvent(new CustomEvent('floor-edit',{detail:b}));}
    else{writeDraft(editKey,{id,date:b.start_at.slice(0,10)});location.assign('account.html#admin');}
  }
  function visitTime(stamp){
    const time=new Date(stamp.replace(' ','T')+':00+03:00');
    return new Intl.DateTimeFormat(ui.prefs.lang,{day:'numeric',month:'long',weekday:'short',hour:'2-digit',minute:'2-digit',timeZone:'Europe/Moscow'}).format(time);
  }
  async function showMine(external=null){
    const box=external||$('floor-mine');
    if(!external){box.hidden=!myOpen;if(!myOpen)return;}
    const changed=async()=>{
      if(dialog.open)await refresh();
      if(!external&&dialog.open&&myOpen)await showMine();
      window.dispatchEvent(new Event('floor-change'));
    };
    const report=()=>{if(external)window.alert(t('Попробуйте позже'));else note('Попробуйте позже');};
    box.innerHTML='<h3>'+msg('Мои бронирования')+'</h3><p class="floor-sub">'+msg('Загрузка')+'</p>';
    try{
      const [r]=await Promise.all([request('my-visits'),loadLayout()]);if((!external&&!myOpen)||!box.isConnected)return;
      box.innerHTML='<h3>'+msg('Мои бронирования')+'</h3>'+(r.bookings.length?r.bookings.map(b=>'<div class="floor-row" data-mine="'+esc(b.id)+'" tabindex="-1"><div><b>'+esc(b.label)+'</b><small>'+esc(visitTime(b.start_at))+' · '+msg('Гостей')+' '+b.guests+'</small></div><div class="visit-actions"><button class="floor-text-button" data-calendar="'+esc(b.id)+'">'+msg('Добавить в календарь')+'</button>'+(Number(b.confirmed)?'<span>'+msg('Визит подтверждён')+'</span>':b.status==='booked'&&b.start_at>moscowNow().date+' '+moscowNow().time?'<button class="floor-text-button" data-confirm="'+esc(b.id)+'">'+msg('Подтверждаю визит')+'</button>':'')+(b.status==='booked'?'<button class="floor-text-button" data-cancel="'+esc(b.id)+'">'+msg('Отменить бронь')+'</button>':'')+'</div></div>').join(''):'<p class="floor-sub">'+msg('У вас пока нет броней')+'</p>');
      if(r.waitlist?.length){
        box.insertAdjacentHTML('beforeend','<h3>'+msg('Лист ожидания')+'</h3>'+r.waitlist.map(w=>'<div class="floor-row"><div><b>'+esc(layout.find(p=>p.id===w.place)?.label||w.place)+'</b><small>'+esc(visitTime(w.start_at))+'</small></div><button type="button" class="floor-text-button" data-leave="'+esc(w.id)+'">'+msg('Убрать из листа ожидания')+'</button></div>').join(''));
        for(const b of box.querySelectorAll('[data-leave]'))b.onclick=async()=>{
          b.disabled=true;try{await request('leave-waitlist',{id:b.dataset.leave},true);await changed();}catch{b.disabled=false;report();}
        };
      }
      if(!external&&mailVisit){const row=box.querySelector('[data-mine="'+CSS.escape(mailVisit)+'"]');if(row){const action=row.querySelector(mailAction==='cancel'?'[data-cancel]':'[data-confirm]');(action||row).focus();row.scrollIntoView({block:'nearest'});}mailVisit='';}
      for(const button of box.querySelectorAll('[data-confirm]'))button.onclick=async()=>{
        button.disabled=true;try{await request('confirm-visit',{id:button.dataset.confirm},true);await changed();}catch{button.disabled=false;report();}
      };
      for(const button of box.querySelectorAll('[data-calendar]'))button.onclick=()=>{
        const visit=r.bookings.find(row=>row.id===button.dataset.calendar);
        if(visit)downloadVisit(visit.id,visit.label,visit.start_at);
      };
      for(const b of box.querySelectorAll('[data-cancel]')) b.onclick=()=>{
        if(!window.confirm(t('Подтвердить отмену?')))return;
        b.disabled=true;request('cancel-visit',{id:b.dataset.cancel},true).then(async()=>{receipt=null;await changed();}).catch(()=>{b.disabled=false;report();});
      };
    }catch{if(box.isConnected)box.textContent=t('Попробуйте позже');}
  }
  function open(opts={}){
    if(dialog.open)return;
    offerEnd=opts.offerEnd||'';
    if(offerEnd){
      const n=moscowNow(),now=n.date+' '+n.time;
      if(offerEnd<=now)offerEnd='';
      else if(opts.date+' '+opts.from<=now){
        const next=moscowNow(new Date(Date.now()+60000));
        const from=next.date+' '+next.time<offerEnd?next:n;
        opts={...opts,date:from.date,from:from.time};
      }
    }
    mailVisit=opts.highlight||'';mailAction=opts.intent||'';reminder=false;
    selected=opts.table||'';availability=null;receipt=null;attempt=null;myOpen=false;focusBack=document.activeElement;
    const s={...defaults(),...opts};createModal(s);dialog.showModal();dialog.scrollTop=0;paint();
    if(!opts.mine)window.dispatchEvent(new Event('guest-hall'));
    const mineBox=$('floor-mine');
    refresh(false,!opts.date&&!opts.from).then(()=>{if(opts.mine&&dialog.open&&mineBox.isConnected&&availability?.signedIn){myOpen=true;showMine();}});
    refreshTimer=setInterval(()=>{if(!document.hidden&&!sending)refresh();},30000);
  }
  function resume(){const d=readDraft(draftKey);writeDraft(draftKey,null);open(d||{});}
  dialog.addEventListener('cancel',e=>{if(sending)e.preventDefault();});
  dialog.addEventListener('click',e=>{if(e.target===dialog&&!sending){const r=dialog.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)dialog.close();}});
  dialog.addEventListener('close',()=>{if(dialog.open)return;clearInterval(refreshTimer);sequence++;if(focusBack?.isConnected)focusBack.focus({preventScroll:true});});
  window.addEventListener('pagehide',()=>{
    if(dialog.open){clearInterval(refreshTimer);dialog.close();}
    ++sequence;clearInterval(refreshTimer);availability=null;receipt=null;myOpen=false;dialog.replaceChildren();
  });
  document.addEventListener('visibilitychange',()=>{if(!document.hidden&&dialog.open&&!sending)refresh();});
  const preview=document.querySelector('.table-preview');
  let previewSlot=null;
  function setupPreview(){
    const time=preview.querySelector('time'),label=preview.querySelector('strong');
    let onScreen=true,timer,controller;
    function render(data){
      previewSlot=null;
      time.hidden=true;time.removeAttribute('datetime');time.textContent='';
      label.textContent=t('План зала');preview.removeAttribute('aria-label');
      if(!data||!/^\d{4}-\d{2}-\d{2}$/.test(data.date)||!/^([01]\d|2[0-3]):[0-5]\d$/.test(data.from)
        ||typeof data.today!=='boolean'||!Number.isInteger(data.free)||!Number.isInteger(data.total)
        ||data.total<1||data.free<0||data.free>data.total)return;
      const {date,from,free,total}=data,lang=ui.prefs.lang;
      const day=data.today?t('Сегодня'):new Intl.DateTimeFormat(lang,{timeZone:'UTC',day:'numeric',month:'short'}).format(new Date(date+'T00:00:00Z'));
      time.dateTime=date+'T'+from+'+03:00';time.textContent=day+', '+from;time.hidden=false;
      if(lang==='ru'){
        const noun=new Intl.PluralRules('ru').select(free);
        label.textContent=free===0?'Все столики заняты':free+' '+(noun==='one'?'свободный столик':noun==='few'?'свободных столика':'свободных столиков');
      }else{
        const titles={en:'Tables available',de:'Freie Tische',fr:'Tables libres',es:'Mesas libres',it:'Tavoli liberi',pt:'Mesas livres',tr:'Boş masalar',ar:'الطاولات المتاحة',zh:'可订桌位',ja:'空きテーブル',ko:'예약 가능 테이블',hi:'खाली टेबल',bn:'খালি টেবিল',ur:'دستیاب میزیں',id:'Meja tersedia',vi:'Bàn trống',fa:'میزهای آزاد',uk:'Вільні столики'};
        label.textContent=(titles[lang]||t('Свободно'))+' \u2066'+free+'/'+total+'\u2069';
      }
      preview.setAttribute('aria-label',t('План зала')+'. '+time.textContent+'. '+label.textContent);
      previewSlot={date,from};
    }
    function stop(){
      clearTimeout(timer);
      controller?.abort();controller=null;
      render(null);
    }
    async function update(){
      stop();
      if(!onScreen||document.hidden||dialog.open)return;
      const current=controller=new AbortController();
      const timeout=setTimeout(()=>current.abort(),8000);
      try{
        const response=await fetch('api/index.php?action=table-preview',{cache:'no-store',signal:current.signal});
        if(!response.ok)throw Error('offline');
        const result=await response.json();
        if(controller===current&&!current.signal.aborted)render(result.preview);
      }catch{ /* Keep the ordinary floor link when freshness cannot be verified. */ }
      finally{
        clearTimeout(timeout);
        if(controller===current){controller=null;timer=setTimeout(update,60000);}
      }
    }
    try{render(JSON.parse(preview.dataset.preview));}catch{render(null);}
    timer=setTimeout(update,60000);
    if('IntersectionObserver' in window)new IntersectionObserver(([entry])=>{
      if(onScreen===entry.isIntersecting)return;
      onScreen=entry.isIntersecting;
      if(onScreen)update();else stop();
    },{rootMargin:'100px'}).observe(preview);
    document.addEventListener('visibilitychange',update);
    window.addEventListener('pagehide',stop);
    window.addEventListener('pageshow',e=>{if(e.persisted)update();});
    window.addEventListener('floor-change',update);
    dialog.addEventListener('close',update);
  }
  if(preview)ui.ready.then(setupPreview);
  document.addEventListener('click',e=>{
    const b=e.target.closest('[data-open-floor]');if(!b)return;
    e.preventDefault();
    if(b===preview&&previewSlot&&!isPast(previewSlot))open(previewSlot);
    else open(b.hasAttribute('data-floor-mine')?{mine:true}:b.dataset.floorDate?{date:b.dataset.floorDate}:{});
  });
  window.ShishkaFloor={open,resume,showVisits:(box,token)=>{csrf=token;return showMine(box);},hasDraft:()=>!!readDraft(draftKey),takeEdit:()=>{const e=readDraft(editKey);writeDraft(editKey,null);return e;}};
  function openBookingLink(){
    if(location.hash==='#booking'){open();return;}
    if(!location.hash.startsWith('#booking?'))return;
    const params=new URLSearchParams(location.hash.slice(9)),stamp=/^\d{4}-\d{2}-\d{2} (?:[01]\d|2[0-3]):[0-5]\d$/;
    const start=params.get('start'),end=params.get('end'),table=params.get('table'),guests=Number(params.get('guests'));
    if(!stamp.test(start)||!stamp.test(end)||end<=start||!/^\w{1,32}$/.test(table)||!Number.isInteger(guests)||guests<1||guests>6)return;
    if(dialog.open){clearInterval(refreshTimer);dialog.close();}
    open({date:start.slice(0,10),from:start.slice(11),table,guests,offerEnd:end});
  }
  if(!/\/account\.(?:html|php)$/.test(location.pathname)){
    ui.ready.then(openBookingLink);
    window.addEventListener('hashchange',openBookingLink);
  }
})();
