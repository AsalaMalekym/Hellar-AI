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
  function showRows(){
    const body=$('results');
    body.replaceChildren();
    const items=snapshot?.items||[];
    const query=$('search').value.trim().toLocaleLowerCase(ui.prefs.lang);
    const filtered=items.filter(item=>[item.name,item.category].some(text=>String(text||'').toLocaleLowerCase(ui.prefs.lang).includes(query)));
    $('count').textContent=strings('items')+' · '+(query?number(filtered.length)+' / ':'')+number(items.length);
    if(!filtered.length){body.append(plain('p',query?ui.t('Ничего не найдено'):strings('empty'),'subtle'));return;}
    const collator=new Intl.Collator(ui.prefs.lang,{numeric:true,sensitivity:'base'});
    filtered.sort((a,b)=>collator.compare(a.category||'',b.category||'')||collator.compare(a.name,b.name));
    const table=document.createElement('table');table.className='stock-table';
    const header=table.createTHead().insertRow();
    for(const [name,cl] of [['material',''],['quantity','stock-qty'],['unit','stock-unit']]){
      const el=plain('th',strings(name),cl);el.scope='col';header.append(el);
    }
    let section,lastGroup;
    for(const item of filtered){
      const category=item.category||strings('uncategorized');
      if(lastGroup!==category){
        section=table.createTBody();
        const heading=plain('th',category,'stock-group');heading.scope='rowgroup';heading.colSpan=3;heading.dir='auto';
        section.insertRow().append(heading);lastGroup=category;
      }
      const row=section.insertRow();
      const name=plain('td',item.name);name.dir='auto';
      const qty=plain('td',Number.isFinite(item.quantity)?number(item.quantity):'—','stock-qty');
      const unit=plain('td',item.unit||'—');unit.dir='auto';
      row.append(name,qty,unit);
    }
    body.append(table);
  }
  function paint(){
    const meta=[];
    $('warehouse').textContent=snapshot?.warehouse||'';
    if(snapshot?.configured){
      meta.push(strings('cadence'));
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
    if(!active||pending)return;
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
  window.addEventListener('pagehide',()=>{
    ++version;clearInterval(timer);active=false;owner=null;snapshot=null;requestError='';
    $('search').value='';pending=false;paint();
  });
  document.addEventListener('visibilitychange',onVisible);
  $('refresh').onclick=refresh;
  $('search').oninput=showRows;
  return {
    show(nextOwner,show){
      if(language!==ui.prefs.lang){language=ui.prefs.lang;document.querySelectorAll('[data-stock-text]').forEach(el=>{el.textContent=strings(el.dataset.stockText);});}
      if(nextOwner===owner&&show===active){if(active)paint();return;}
      ++version;clearInterval(timer);owner=nextOwner;active=Boolean(show&&owner);
      snapshot=null;requestError='';$('search').value='';pending=false;paint();
      if(active){
        refresh();
        timer=setInterval(onVisible,60000);
      }
    }
  };
};
