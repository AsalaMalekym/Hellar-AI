'use strict';
window.createTrafficReport=({api,ui})=>{
  const panel=document.getElementById('panel-analytics');
  const el=(tag,cls,text)=>{
    const node=document.createElement(tag);
    if(cls)node.className=cls;
    if(text!=null)node.textContent=String(text);
    return node;
  };
  const button=(label,fn)=>{
    const b=el('button','acc-btn',label);b.type='button';b.onclick=fn;return b;
  };
  const date=d=>new Intl.DateTimeFormat(ui.prefs.lang,{day:'numeric',month:'short',timeZone:'UTC'}).format(new Date(d+'T12:00:00Z'));
  const pct=(hits,count)=>count?new Intl.NumberFormat(ui.prefs.lang,{style:'percent',maximumFractionDigits:1}).format(hits/count):'—';
  const labels={vk:'ВКонтакте',telegram:'Telegram',phone:'Телефон',route:'Маршрут',maps:'Карты',google:'Google',yandex:'Яндекс',
    direct:'Прямой или без метки',external:'Другие сайты',unknown:'Не определён'};
  const heading=(name,caption)=>{
    const item=el('div','report-heading');item.append(el('h3','',name),el('p','',caption));return item;
  };
  let days=7,version=0,visible=false;
  function summary(totals){
    const t=totals,box=el('div','report-summary');
    const cards=[
      ['Визиты',t.visits,'Просмотры · '+t.views],
      ['Открыли зал',t.hall,t.visits?pct(t.hall,t.visits)+' визитов':'Переходы к плану зала'],
      ['Новые брони',t.bookings,'Через сайт'],
      ['Конверсия',pct(t.converted,t.visits),'С бронью · '+t.converted]
    ];
    for(const [title,value,caption] of cards){
      const metric=el('div','report-kpi');
      metric.append(el('span','',title),el('strong','',value),el('small','',caption));
      box.append(metric);
    }
    return box;
  }
  function chart(r){
    const box=el('article','box report-chart');
    const top=heading('По дням','Выберите день на графике');
    const info=el('p','report-point');info.setAttribute('aria-live','polite');
    const grid=el('div','report-bars');grid.classList.toggle('month',r.days.length>7);
    const max=Math.max(1,...r.days.map(d=>Math.max(d.visits,d.bookings)));
    const legend=el('div','report-legend');
    legend.append(el('span','','Визиты'),el('span','','Брони'));
    top.append(legend);
    const labels=el('div','report-dates');
    for(const [i,d] of r.days.entries()){
      const noData=!r.firstDay||d.day<r.firstDay;
      const title=date(d.day)+' · '+(noData?'нет данных':'Визиты '+d.visits+' · Зал '+d.hall+' · Брони '+d.bookings);
      const select=()=>{
        for(const other of grid.children)other.setAttribute('aria-pressed',String(other===b));
        info.textContent=title;
      };
      const b=el('button','report-bar');
      b.type='button';b.title=title;b.setAttribute('aria-label',title);
      b.onclick=select;b.onfocus=select;
      if(noData)b.classList.add('untracked');
      for(const field of ['visits','bookings']){
        const bar=el('span');
        bar.style.height=d[field]?'max(4px, '+d[field]/max*100+'%)':'0';
        if(field==='visits'&&r.days.length<=7&&!noData)bar.append(el('b','',d.visits));
        b.append(bar);
      }
      grid.append(b);
      const label=el('span','',r.days.length===1?date(d.day):d.day.slice(-2));
      if(r.days.length>7&&i%5!==0&&i!==r.days.length-1)label.textContent='';
      labels.append(label);
      if(i===r.days.length-1)select();
    }
    box.append(top,grid,labels,info);
    return box;
  }
  function breakdown(name,caption,rows,count){
    const box=el('article','box report-breakdown');box.append(heading(name,caption));
    if(!rows.length)box.append(el('p','subtle','Пока нет визитов'));
    for(const [key,n] of rows){
      const row=el('div','report-row');
      row.append(el('span','',labels[key]||key),el('strong','',n));
      const meter=el('div','report-meter'),fill=el('span');
      fill.style.width=(count?Math.min(100,n*100/count):0)+'%';meter.append(fill);
      row.append(meter);box.append(row);
    }
    return box;
  }
  function settings(r){
    const box=el('details','box report-options'),head=el('summary','','Яндекс Метрика');
    head.append(el('small','',r.counter?'Счётчик № '+r.counter:'Не подключена'));
    const form=el('form','report-counter'),label=el('label','','Номер счётчика для shishka.shop');
    const input=el('input');input.name='counter';input.value=r.counter;input.placeholder='Номер из Яндекс Метрики';
    input.inputMode='numeric';input.pattern='[1-9][0-9]{0,11}';input.maxLength=12;label.append(input);
    const save=el('button','acc-btn primary','Сохранить');save.type='submit';
    const result=el('p','subtle');result.setAttribute('role','status');
    form.append(label,save);
    form.onsubmit=async e=>{
      e.preventDefault();
      const seq=version;
      if(!input.value&&!r.counter)return;
      if(!input.value&&!confirm('Отключить Яндекс Метрику на сайте?'))return;
      save.disabled=true;
      try{
        const data=await api('metrika',{counter:input.value});
        if(seq!==version)return;
        r.counter=data.counter;
        head.querySelector('small').textContent=r.counter?'Счётчик № '+r.counter:'Не подключена';
        result.textContent=r.counter?'Сохранено. Проверьте поступление данных в Яндекс Метрике.':'Счётчик отключён.';
      }catch{result.textContent='Не удалось сохранить номер. Проверьте доступ и повторите.';}
      finally{save.disabled=false;}
    };
    const external=el('a','textlink','Открыть Яндекс Метрику');
    external.href='https://metrika.yandex.ru/';external.target='_blank';external.rel='noopener noreferrer';
    box.append(head,el('p','subtle','Счётчик работает в публичном меню после согласия гостя. Личный кабинет и формы авторизации исключены. Чтобы отключить счётчик, очистите поле и сохраните.'),
      form,result,external,el('p','subtle','Идентификаторы целей JavaScript для Метрики'));
    const dl=el('dl','report-goals');
    for(const [name,id] of [['Телефон','contact_phone'],['Telegram','contact_telegram'],['ВКонтакте','contact_vk'],['Маршрут','route_start'],['План зала','booking_open'],['Бронь в меню','booking_success']]){
      dl.append(el('dt','',name),el('dd','',id));
    }
    box.append(dl);
    return box;
  }
  function content(r){
    const t=r.totals,result=el('div','report');
    const period=days===1?date(r.days[0].day):date(r.days[0].day)+' — '+date(r.days[r.days.length-1].day);
    result.append(el('p','report-range',period+' · Обновлено в '+r.updated+' МСК'),summary(t));
    if(!r.firstDay)result.append(el('p','report-note','Сбор начался. Здесь появятся данные после первого гостевого визита.'));
    else if(r.firstDay>r.days[0].day)result.append(el('p','report-note','Данные доступны с '+date(r.firstDay)+'. Дни до начала наблюдений на графике заштрихованы.'));
    const split=el('div','report-columns');
    split.append(breakdown('Источники','Первый переход за визит',r.sources.map(s=>[s.source,s.visits]),t.visits),
      breakdown('Контакты','Визиты с нажатием на кнопку',['phone','telegram','vk','route'].map(k=>[k,t[k]]),t.visits));
    result.append(chart(r),split,breakdown('Устройства','Визиты с телефона или планшета и с компьютера',[['С телефона или планшета',t.mobile],['С компьютера',t.visits-t.mobile]],t.visits),
      el('p','report-note','Визит начинается заново после 30 минут бездействия или в полночь по Москве. Повторные нажатия в одном визите считаются один раз. Конверсия — доля визитов с оформленной бронью. Учитываются новые брони гостей, включая впоследствии отменённые. Административные действия исключены.'),
      settings(r));
    return result;
  }
  async function load(){
    const seq=++version;
    const top=el('div','report-head');
    top.append(el('h2','','Аналитика'),button('Обновить',load));
    const filters=el('div','report-filters');
    for(const [n,title] of [[1,'Сегодня'],[7,'7 дней'],[30,'30 дней']]){
      const b=button(title,()=>{days=n;load();});
      b.setAttribute('aria-pressed',String(n===days));filters.append(b);
    }
    const display=el('div','report-loading','Загружаем статистику…');display.setAttribute('role','status');
    panel.replaceChildren(top,filters,display);
    try{
      const data=await api('analytics',undefined,'&days='+days);
      if(seq===version&&visible)display.replaceWith(content(data));
    }catch{
      if(seq===version)display.textContent='Не удалось загрузить статистику. Нажмите «Обновить».';
    }
  }
  return {show(value){visible=value;if(value)load();else{version++;panel.replaceChildren();}}};
};
