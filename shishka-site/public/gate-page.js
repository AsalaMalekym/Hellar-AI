'use strict';
(() => {
  let lang='ru';
  try{lang=JSON.parse(localStorage.getItem('shishka.settings'))?.lang||lang;}catch{}
  const words=window.ShishkaCaptcha.strings(lang);
  document.documentElement.lang=lang;document.documentElement.dir=['ar','fa','ur'].includes(lang)?'rtl':'ltr';
  document.querySelector('[data-entry-title]').textContent=words[0];document.title=words[0]+' · Шишка';
  document.querySelector('[data-entry-copy]').textContent=words[1];
  function enter(){
    if(document.documentElement.hasAttribute('data-entry-routed')){location.reload();return;}
    const path=location.pathname.endsWith('account.html')?'/account.php':'/index.php';
    location.replace(path+location.search+location.hash);
  }
  let csrf='';
  async function state(){
    const response=await fetch('/api/index.php?action=entry-state',{credentials:'same-origin',cache:'no-store'});
    if(!response.ok)throw Error('offline');
    const data=await response.json();csrf=data.csrf;return data;
  }
  async function request(action,payload,retry=true){
    if(!csrf)await state();
    const response=await fetch('/api/index.php?action='+action,{method:'POST',credentials:'same-origin',cache:'no-store',
      headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},body:JSON.stringify(payload)});
    const data=await response.json();
    if(data.error==='csrf'&&retry){await state();return request(action,payload,false);}
    if(!response.ok||data.error)throw Error(data.error||'offline');
    return data;
  }
  // The bootstrap also sets the session cookie before the first click may start a challenge.
  const first=state().then(s=>{if(s.entered)enter();}).catch(()=>{});
  window.ShishkaCaptcha.mount(document.getElementById('entry-check'),{purpose:'entry',lang,
    request:async(a,p)=>{await first;return request(a,p);},onVerified:enter});
})();
