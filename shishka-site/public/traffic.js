(() => {
  'use strict';
  const config=document.querySelector('meta[name="shishka-traffic"]');
  if(!config||navigator.globalPrivacyControl===true||navigator.doNotTrack==='1')return;
  let csrf=config.content;
  const id=Number(config.dataset.counter);
  const preference='shishka.metrika.v1';
  let loaded=false;
  const social={ 'vk.ru':'vk','vk.com':'vk','t.me':'telegram','telegram.me':'telegram' };
  const goals={phone:'contact_phone',telegram:'contact_telegram',vk:'contact_vk',route:'route_start',hall:'booking_open',booking:'booking_success'};
  function source(){
    const campaign=new URLSearchParams(location.search).get('utm_source')?.toLowerCase();
    const tags={vk:'vk',vkontakte:'vk',tg:'telegram',telegram:'telegram',yandex:'yandex',google:'google',maps:'maps',yandex_maps:'maps',google_maps:'maps'};
    if(campaign&&Object.prototype.hasOwnProperty.call(tags,campaign))return tags[campaign];
    if(!document.referrer)return 'direct';
    try{
      const h=new URL(document.referrer).hostname;
      if(h===location.hostname)return 'unknown';
      for(const [domain,group] of Object.entries(social))if(h===domain||h.endsWith('.'+domain))return group;
      if(/(^|\.)(yandex\.(ru|com)|ya\.ru)$/.test(h))return 'yandex';
      if(/(^|\.)google\.[a-z.]+$/.test(h))return 'google';
      if(/(^|\.)(2gis\.ru|maps\.apple\.com)$/.test(h))return 'maps';
    }catch{}
    return 'external';
  }
  const origin=source();
  const recent=new Map();
  function record(event){
    if(!csrf)return;
    const now=Date.now();
    if(now-(recent.get(event)||0)<1200)return;
    recent.set(event,now);
    if(event!=='booking'){
      // No raw referrer, link, search, contact, booking or user data.
      fetch('api/index.php?action=traffic',{method:'POST',credentials:'same-origin',keepalive:true,
        headers:{'X-CSRF-Token':csrf,'Content-Type':'application/json'},
        body:JSON.stringify({event,source:origin})}).catch(()=>{});
    }
    if(loaded&&goals[event])window.ym(id,'reachGoal',goals[event]);
  }
  window.trafficSession=(token,user)=>{csrf=Number(user?.admin)===1?'':token;};
  document.addEventListener('click',e=>{
    const a=e.target.closest('a[href]');
    if(!a)return;
    const event=a.protocol==='tel:'?'phone':a.classList.contains('route-option')?'route':social[a.hostname];
    if(event)record(event);
  },true);
  window.addEventListener('guest-hall',()=>record('hall'));
  window.addEventListener('guest-booked',()=>record('booking'));
  function loadCounter(){
    if(loaded||!csrf)return;
    loaded=true;
    window.ym=window.ym||function(){(window.ym.a=window.ym.a||[]).push(arguments);};
    window.ym.l=Date.now();
    const script=document.createElement('script');
    script.src='https://mc.yandex.ru/metrika/tag.js?id='+id;
    script.async=true;
    script.referrerPolicy='no-referrer';
    document.head.append(script);
    window.ym(id,'init',{defer:true,clickmap:false,trackLinks:false,webvisor:false,trackHash:false,accurateTrackBounce:true});
    const options={title:'Шишка — кальян-бар в Рязани',referer:'',params:{source:origin}};
    window.ym(id,'hit',location.origin+'/',options);
  }
  function showChoice(){
    const panel=document.createElement('aside');
    panel.className='metric-choice';panel.setAttribute('aria-label','Яндекс Метрика');
    const text=document.createElement('p');
    text.textContent='Разрешить Яндекс Метрике использовать cookie для статистики посещений? Это не влияет на бронирование. ';
    const link=document.createElement('a');
    link.href='https://yandex.ru/legal/confidential/';link.target='_blank';link.rel='noopener noreferrer';link.textContent='О данных';
    text.append(link);panel.append(text);
    for(const [choice,label] of [['no','Отказаться'],['yes','Разрешить']]){
      const button=document.createElement('button');
      button.type='button';button.textContent=label;
      button.addEventListener('click',()=>{
        try{localStorage.setItem(preference,choice);}catch{}
        panel.remove();
        if(choice==='yes')loadCounter();
        else if(loaded){
          loaded=false;
          window.ym(id,'destruct');
          document.head.querySelector('script[src^="https://mc.yandex.ru/metrika/"]')?.remove();
        }
      });
      panel.append(button);
    }
    document.body.append(panel);
  }
  function begin(){
    if(document.visibilityState!=='visible')return;
    document.removeEventListener('visibilitychange',begin);
    if(!csrf)return;
    record('page');
    const settings=document.getElementById('metrics-settings');
    if(!settings||!id||location.hostname!=='shishka.shop'||/[?&#](reset|invite|token|code)=/i.test(location.href))return;
    settings.hidden=false;
    settings.onclick=()=>{if(!document.querySelector('.metric-choice'))showChoice();document.querySelector('.metric-choice button').focus();};
    let consent;
    try{consent=localStorage.getItem(preference);}catch{}
    if(consent==='yes')loadCounter();
    else if(consent!=='no')showChoice();
  }
  document.addEventListener('visibilitychange',begin);
  begin();
})();
