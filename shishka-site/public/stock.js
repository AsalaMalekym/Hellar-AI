'use strict';
window.createShishkaStock=function({api,ui}) {
  const $=id=>document.getElementById('stock-'+id);
  let owner=null,active=false,version=0,pending=false,snapshot=null,requestError='',language='',timer;
  const strings=key=>(window.ShishkaStockLanguages[ui.prefs.lang]||window.ShishkaStockLanguages.ru)[key];
  const number=value=>new Intl.NumberFormat(ui.prefs.lang,{maximumFractionDigits:20}).format(value);
  const stamp=seconds=>new Intl.DateTimeFormat(ui.prefs.lang,{timeZone:'Europe/Moscow',dateStyle:'short',timeStyle:'short'}).format(seconds*1000);
  function message(element,text){element.hidden=!text;element.textContent=text;}
  function problem(code){
    const errors={'stock-warehouse':'wrongWarehouse','stock-source':'source','stock-format':'format'};
    if(errors[code])return strings(errors[code]);
    if(code==='invalid')return ui.t('Проверьте введённые данные');
    if(code==='limit')return ui.t('Слишком много попыток. Попробуйте позже.');
    return ui.t('Данные временно недоступны');
  }
  function plain(tag,text,cl){
    const el=document.createElement(tag);el.textContent=text;
    if(cl)el.className=cl;
    return el;
  }
  let editing=null,view='all';
  function selectView(next) {
    view=next;
    for(const button of $('views').children) button.setAttribute('aria-pressed',String(button.dataset.view===view));
    $('location').parentElement.hidden=$('category').parentElement.hidden=view!=='all';
  }
  for(const button of $('views').children)button.onclick=()=>{
    resetFilters();selectView(button.dataset.view);showRows();
  };
  const collate=(a,b)=>a.localeCompare(b,ui.prefs.lang,{numeric:true,sensitivity:'base'});
  function groups(){
    return snapshot?.warehouses|| (snapshot?.warehouse?[{key:'legacy',warehouse:snapshot.warehouse,items:snapshot.items}]:[]);
  }
  function options(id,entries,label){
    const select=$(id),prior=select.value;
    const choices=[['',ui.t(label)],...entries];
    if(select.options.length===choices.length&&choices.every(([v,n],i)=>select.options[i].value===v&&select.options[i].text===n))return;
    select.replaceChildren(...choices.map(([value,name])=>{const opt=plain('option',name);opt.value=value;return opt;}));
    if(choices.some(([v])=>v===prior))select.value=prior;
  }
  function editMinimum(row,warehouse){
    editing=row.key;
    $('editor-item').textContent=[warehouse,row.name,row.unit].filter(Boolean).join(' · ');
    $('input').value=row.minimum??'';
    message($('editor-error'),'');
    $('editor').showModal();$('input').focus();
  }
  $('editor-close').onclick=()=>$('editor').close();
  $('editor').addEventListener('close',()=>{editing=null;});
  $('editor-form').onsubmit=async e=>{
    e.preventDefault();
    if(!editing||!active)return;
    const generation=version,button=e.submitter||$('editor-form').querySelector('[type="submit"]'),key=editing;
    if(button.disabled)return;
    const minimum=$('input').value===''?null:$('input').valueAsNumber;
    button.disabled=true;
    try{
      await api('stock-minimum',{key,minimum});
      if(generation!==version)return;
      ++version;pending=false;
      for(const group of groups())for(const row of group.items)if(row.key===key)row.minimum=minimum;
      if(editing===key)$('editor').close();
      paint();await refresh();
    }catch(err){if(generation===version&&editing===key)message($('editor-error'),problem(err.message));}
    finally{button.disabled=false;}
  };
  function showRows(){
    const body=$('results'),all=groups();
    options('location',all.map(g=>[g.key,g.warehouse]),'Все склады');
    const selected=all.filter(g=>!$('location').value||g.key===$('location').value);
    const categories=new Set(selected.flatMap(g=>g.items.map(i=>i.category||strings('uncategorized'))));
    options('category',Array.from(categories).sort(collate).map(c=>[c,c]),'Все категории');
    const query=$('search').value.trim().toLocaleLowerCase(ui.prefs.lang);
    const category=$('category').value,buy=$('buy').checked;
    const rows=[];
    for(const group of selected)for(const item of group.items){
      if(view==='tobacco'&&!item.tobacco || view==='menu'&&!item.onMenu)continue;
      const cat=item.category||strings('uncategorized');
      const shortage=Number.isFinite(item.quantity)&&Number.isFinite(item.minimum)?Math.max(0,item.minimum-item.quantity):null;
      if(category&&cat!==category||buy&&!(shortage>0))continue;
      if(query&&![item.name,cat,group.warehouse].some(text=>text.toLocaleLowerCase(ui.prefs.lang).includes(query)))continue;
      rows.push({item,group,cat,shortage});
    }
    body.replaceChildren();
    const total=all.reduce((n,g)=>n+g.items.length,0);
    $('count').textContent=strings('items')+' · '+number(rows.length)+(rows.length!==total?' / '+number(total):'');
    if(!rows.length){
      body.append(plain('p',view==='menu'&&!buy&&!query?ui.t('Список для гостей пуст или временно недоступен.'):buy&&!query?ui.t('Нет позиций ниже заданного минимума.'):query||category?ui.t('Ничего не найдено'):strings('empty'),'subtle'));return;
    }
    rows.sort((a,b)=>collate(a.group.warehouse,b.group.warehouse)||a.group.key.localeCompare(b.group.key)||collate(a.cat,b.cat)||collate(a.item.name,b.item.name));
    const table=document.createElement('table');table.className='stock-table';
    const header=table.createTHead().insertRow();
    const headers=[strings('material'),strings('quantity'),ui.t('Минимум')];
    if(buy)headers.push(ui.t('К закупке'));
    for(const [index,label] of headers.entries()){
      const el=plain('th',label,index?'stock-qty':'');el.scope='col';header.append(el);
    }
    let section,lastGroup,lastCategory;
    for(const {item,group,cat,shortage} of rows){
      if(group.key!==lastGroup||cat!==lastCategory){
        section=table.createTBody();
        const heading=plain('th',[group.warehouse,cat].join(' · '),'stock-group');heading.scope='rowgroup';heading.colSpan=headers.length;heading.dir='auto';
        section.insertRow().append(heading);lastGroup=group.key;lastCategory=cat;
      }
      const row=section.insertRow();
      const name=plain('td',item.name);name.dir='auto';
      const amount=n=>Number.isFinite(n)?[number(n),item.unit].filter(Boolean).join(' '):'—';
      const qty=plain('td',amount(item.quantity),'stock-qty');
      const minimum=plain('td','','stock-qty');
      if(item.key){
        const change=plain('button',Number.isFinite(item.minimum)?amount(item.minimum):ui.t('Задать'),'stock-edit');
        change.type='button';change.setAttribute('aria-label',[ui.t('Минимальный остаток'),group.warehouse,item.name,change.textContent].join(' · '));
        change.onclick=()=>editMinimum(item,group.warehouse);minimum.append(change);
      }else minimum.textContent='—';
      row.append(name,qty,minimum);
      if(buy)row.append(plain('td',amount(shortage),'stock-qty'));
    }
    body.append(table);
  }
  let applying=false;
  function paintRetail(){
    const data=snapshot?.retail;
    $('retail').hidden=!data;
    $('apply').disabled=applying||pending;
    $('history').replaceChildren();
    $('sync').textContent='';
    const manual=$('manual'),workflow=$('workflow');
    if(manual&&workflow){
      const repo=data?.workflowRepo;
      manual.hidden=!active||!owner||typeof repo!=='string'||!/^[-\w]+\/[-\w.]+$/.test(repo);
      if(manual.hidden){
        manual.open=false;
        workflow.removeAttribute('href');
      }else{
        workflow.href='https://github.com/'+repo+'/actions/workflows/shishka-stock.yml';
      }
    }
    if(!data)return;
    const reasons={
      'stock-rights':'Нет доступа к розничным ценам.',
      'stock-auth':'Проверьте доступ приложения Saby.',
      'retail-default':'Нет действующего прайса.',
      'retail-ambiguous':'Нужно уточнить розничный прайс точки.',
      'retail-unverified':'Назначьте розничный прайс по умолчанию.',
      'retail-point':'Не удалось определить точку продаж.',
      'retail-unmatched':'Нет однозначных совпадений с опубликованными товарами.',
      review:'Выгрузка требует проверки.'
    };
    const lines=[data.at?'Выгрузка Saby от '+stamp(data.at)+' МСК · позиций: '+data.count+'.':'Успешных обновлений пока нет.'];
    if(data.appliedAt)lines.push('Применено на сайте '+stamp(data.appliedAt)+' МСК.');
    if(data.code)lines.push(reasons[data.code]||'Обновление недоступно. Сохранены прежние цены.');
    if(data.attempt&&data.attempt!==data.at)lines.push('Последняя попытка · '+stamp(data.attempt)+' МСК.');
    const age=data.age??(Date.now()/1000-data.at);
    if(data.at&&age>900)lines.push('С момента выгрузки прошло '+Math.floor(age/60)+' мин.');
    if(data.at&&age>3600)lines.push('Цены сохранены. Стоп-лист временно не используется.');
    $('sync').textContent=lines.join(' ');
    for(const row of data.changes||[]){
      // An existing binding is logged only when its price or stop flag changes.
      const price=row.to+' ₽';
      let change;
      if(row.from===row.to){
        change=(row.stopped?'Добавлено в стоп-лист':'Убрано из стоп-листа')+' · '+price;
      }else{
        change=(row.from===null?'привязка ':row.from+' ₽ → ')+price+(row.stopped?' · нет в наличии':'');
      }
      $('history').append(plain('li',stamp(row.at)+' · '+row.name+' · '+change));
    }
    if(!data.changes?.length)$('history').append(plain('li','Изменений пока нет'));
  }
  $('apply').onclick=async()=>{
    if(!active||!owner||applying||pending||!snapshot)return;
    const current=version;
    applying=true;$('apply').disabled=true;
    try{
      const data=await api('retail-refresh',{});
      if(current===version&&snapshot){
        const prior=snapshot.retail?.at||0;
        snapshot.retail=data;paintRetail();
        if(!data.code)$('sync').textContent+=data.at>prior?' Меню обновлено.':' Более свежей выгрузки на сайте пока нет.';
      }
    }catch(e){if(current===version)$('sync').textContent=problem(e.message);}
    finally{applying=false;$('apply').disabled=pending;}
  };
  function paint(){
    paintRetail();
    const meta=[];
    $('warehouse').textContent=groups().length===1?groups()[0].warehouse:'';
    if(snapshot?.configured){
      if(!snapshot.updatedAt)meta.push(strings('cadence'));
      if(snapshot.updatedAt)meta.push(strings('asof')+' · '+stamp(snapshot.updatedAt)+' ('+strings('msk')+')');
      if((snapshot.error||requestError)&&snapshot.lastAttempt)meta.push(strings('attempt')+' · '+stamp(snapshot.lastAttempt)+' ('+strings('msk')+')');
    }
    $('meta').replaceChildren(...meta.map(text=>plain('span',text)));
    const error=requestError||snapshot?.error;
    const state=[];
    if(error)state.push(problem(error));
    if(snapshot&&!snapshot.updatedAt&&!error)state.push(strings('awaiting'));
    if(snapshot?.updatedAt&&Date.now()/1000-snapshot.updatedAt>900)state.push(strings('stale'));
    if(!snapshot&&!error)state.push(ui.t('Данные загружаются'));
    message($('status'),state.join(' '));
    $('catalog').hidden=!snapshot?.updatedAt;
    $('refresh').disabled=pending;
    if(snapshot?.updatedAt)showRows();
    else {$('results').replaceChildren();$('count').textContent='';}
  }
  async function refresh(){
    if(!active||pending||(applying&&snapshot))return;
    const current=version;
    pending=true;$('refresh').disabled=true;
    try{
      const data=await api('stock');
      if(current!==version)return;
      snapshot=data;requestError='';
    }catch(e){
      if(current!==version)return;
      requestError=e.message;
      if(['login','denied'].includes(requestError))snapshot=null;
    }finally{if(current===version){pending=false;paint();}}
  }
  function onVisible(){if(!document.hidden&&active)refresh();}
  function resetFilters(){
    selectView('all');$('search').value='';$('location').replaceChildren();$('category').replaceChildren();$('buy').checked=false;
    if($('editor').open)$('editor').close();
  }
  window.addEventListener('pagehide',()=>{
    ++version;clearInterval(timer);active=false;owner=null;snapshot=null;requestError='';
    resetFilters();pending=false;paint();
  });
  document.addEventListener('visibilitychange',onVisible);
  $('refresh').onclick=refresh;
  $('search').oninput=showRows;
  for(const id of ['location','category','buy'])$(id).onchange=showRows;
  return {
    show(nextOwner,show){
      if(language!==ui.prefs.lang){language=ui.prefs.lang;document.querySelectorAll('[data-stock-text]').forEach(el=>{el.textContent=strings(el.dataset.stockText);});}
      if(nextOwner===owner&&show===active){if(active)paint();return;}
      ++version;clearInterval(timer);owner=nextOwner;active=Boolean(show&&owner);
      snapshot=null;requestError='';resetFilters();pending=false;paint();
      if(active){
        refresh();
        timer=setInterval(onVisible,60000);
      }
    }
  };
};
