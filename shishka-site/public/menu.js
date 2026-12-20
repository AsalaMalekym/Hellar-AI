(async () => {
  'use strict';

  const ui=window.Shishka;
  await ui.ready;
  const t=ui.t;
  if (ui.prefs.lang!=='ru') {
    const walker=document.createTreeWalker(document.body,NodeFilter.SHOW_TEXT);
    let node;
    while ((node=walker.nextNode())) {
      if (['SCRIPT','STYLE','NOSCRIPT'].includes(node.parentElement.tagName)) continue;
      const raw=node.textContent, key=raw.trim();
      if (key && t(key)!==key) node.textContent=raw.replace(key,t(key));
    }
    for (const field of ['aria-label','alt','title']) {
      for (const el of document.querySelectorAll('['+field+']')) el.setAttribute(field,t(el.getAttribute(field)));
    }
    const phoneLink=document.querySelector('.navcontacts a.tel');
    if(phoneLink)phoneLink.setAttribute('aria-label',t('Позвонить в Шишку, {phone}').replace('{phone}',phoneLink.textContent.trim()));
    document.title=t(document.title);
    const desc=document.querySelector('meta[name="description"]');
    desc.content=t(desc.content);
  }
  const icons = {
    bars: '<path d="M3 6h18M3 12h18M3 18h18"/>',
    search: '<circle cx="10.5" cy="10.5" r="6.8"/><path d="m16 16 5 5"/>',
    person: '<circle cx="12" cy="8" r="3.5"/><path d="M4.5 21v-2a7.5 7.5 0 0 1 15 0v2"/>',
    vk: '<path fill="currentColor" stroke="none" d="M2 5h3.8c.3 4.7 2.4 7.8 4.1 8.2V5h3.6v4.8c1.8-.2 3.6-2.5 4.3-4.8h3.6c-.6 2.8-2.5 5.3-4.6 6.8 2.1 1.1 4.4 3.3 5.2 6.2h-4c-.9-2.3-2.5-4-4.5-4.3V18h-.5C6.5 18 2.7 13.7 2 5Z"/>',
    tg: '<path fill="currentColor" stroke="none" d="m2.3 10.4 17.9-7c1.2-.4 1.9.2 1.5 1.9L18.6 20c-.2 1.1-.8 1.4-1.7.8l-5.1-3.8-2.4 2.3c-.3.3-.5.5-.9.5l.4-5.2 9.4-8.5c.4-.4 0-.5-.5-.2L6.2 13.3 2 12c-1.2-.3-1.2-1.1.3-1.6Z"/>',
    phone: '<path d="m5.2 3.1 2.7-.1 1.6 4-1.7 1.8a13 13 0 0 0 7.4 7.4l1.8-1.8 4 1.7-.1 2.6a2.4 2.4 0 0 1-2.6 2.3C10.3 20.2 3.8 13.7 3 5.7a2.4 2.4 0 0 1 2.2-2.6Z"/>',
    menu: '<path d="M3 5.1c3.4-.8 6.3-.2 9 1.6 2.7-1.8 5.6-2.4 9-1.6v14c-3.3-.9-6.4-.4-9 1.2-2.6-1.6-5.7-2.1-9-1.2zM12 6.7v13"/>',
    route: '<path d="m21 3-6.7 18-3-8.3L3 9.7z"/>',
    pin: '<path d="M19.5 10.1c0 5.3-7.5 11.1-7.5 11.1S4.5 15.4 4.5 10.1a7.5 7.5 0 1 1 15 0Z"/><circle cx="12" cy="10" r="2.4"/>',
    close: '<path d="m6 6 12 12M18 6 6 18"/>',
    arrow: '<path d="M4 12h16m-7-7 7 7-7 7"/>',
    clock: '<circle cx="12" cy="12" r="9"/><path d="M12 6.5V12l4 2.5"/>',
    calendar: '<rect x="3.5" y="5" width="17" height="16" rx="2"/><path d="M7.5 3v4.5M16.5 3v4.5M4 10.5h16"/>',
    map: '<path d="m2 6 6.5-3 7 3L22 3v15l-6.5 3-7-3L2 21zM8.5 3v15m7-12v15"/>'
  };
  function addIcons(root) {
    for (const slot of root.querySelectorAll('[data-icon]')) {
      slot.innerHTML = '<svg aria-hidden="true" viewBox="0 0 24 24">' + icons[slot.dataset.icon] + '</svg>';
    }
  }
  addIcons(document);
  const toggle=document.querySelector('.nav-toggle');
  const nav=document.getElementById('site-nav');
  function setNav(open){
    nav.classList.toggle('expanded',open);
    toggle.setAttribute('aria-expanded',String(open));
    if(open)nav.querySelector('a').focus({preventScroll:true});
  }
  toggle.addEventListener('click',()=>setNav(!nav.classList.contains('expanded')));
  document.addEventListener('click',e=>{if(!toggle.contains(e.target))setNav(false);});
  document.addEventListener('keydown',e=>{
    if(e.key==='Escape'&&nav.classList.contains('expanded')){setNav(false);toggle.focus();}
  });
  document.addEventListener('focusin',e=>{if(!nav.contains(e.target)&&!toggle.contains(e.target))setNav(false);});


  const productDialog = document.querySelector('#product');
  const routeDialog = document.querySelector('#route');
  const menu = document.querySelector('#items');
  const teaTitle = document.querySelector('#tea-title');
  const filters = document.querySelector('#filters');
  const more = document.querySelector('#more');
  const productContent = document.querySelector('#product-content');
  const pageSize = 8;
  let group = 'Все';
  let shown = pageSize;
  let opener = null;

  function element(tag, text, className) {
    const node = document.createElement(tag);
    if (text) node.textContent = text;
    if (className) node.className = className;
    return node;
  }

  function openDialog(dialog) {
    if (!dialog.open) {
      opener = document.activeElement;
      dialog.showModal();
      document.body.classList.add('lock');
    }
    dialog.scrollTop = 0;
  }
  document.querySelectorAll('[data-route]').forEach(button => {
    button.addEventListener('click', () => openDialog(routeDialog));
  });
  for (const dialog of [productDialog, routeDialog]) {
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('click', event => {
      if (event.target !== dialog) return;
      const rect = dialog.getBoundingClientRect();
      if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
    });
    dialog.addEventListener('close', () => {
      document.body.classList.remove('lock');
      if (opener?.isConnected) opener.focus({preventScroll:true});
      opener = null;
    });
  }

  const products = window.shishkaMenu;
  if (!products?.length) return;
  // The host exposes only approved overrides. Never replace local artwork or copy.
  const retailMeta=document.querySelector('meta[name="retail-menu"]');
  let stamp=Number(retailMeta?.dataset.asOf)||0;
  let lastCheck=Date.now(), busy=false, expiry;
  const bound=new Set();
  function applyPrices(rows,at,now){
    if(!Number.isSafeInteger(at)||at<=0||at<stamp||!Number.isSafeInteger(now)||at>now+60)return;
    if(!rows||typeof rows!=='object'||Array.isArray(rows))return;
    const present=id=>Object.prototype.hasOwnProperty.call(rows,id);
    if([...bound].some(id=>!present(id)))return;
    const updates=products.filter(p=>present(p.id));
    if(!updates.length||updates.length!==Object.keys(rows).length)return;
    for(const item of updates){
      const row=rows[item.id];
      if(typeof item.price!=='number'||!Array.isArray(row)||row.length!==2||
         !Number.isSafeInteger(row[0])||row[0]<=0||row[0]>100000||typeof row[1]!=='boolean')return;
    }
    const remaining=3601-(now-at);
    let changed=false;
    for(const item of updates){
      const [price,stop]=rows[item.id], stopped=stop&&remaining>0;
      if(item.price!==price||Boolean(item.stopped)!==stopped)changed=true;
      bound.add(item.id);
      item.price=price;
      item.stopped=stopped;
    }
    stamp=at;
    clearTimeout(expiry);
    if(updates.some(p=>p.stopped)){
      expiry=setTimeout(()=>{
        for(const p of updates)p.stopped=false;
        repaintPrices();
      },remaining*1000);
    }
    return changed;
  }
  try{
    applyPrices(JSON.parse(retailMeta.content),stamp,Number(document.querySelector('meta[name="menu-clock"]')?.content)||stamp);
  }catch{}

  function productImage(product, lazy=true) {
    const img = element('img');
    img.src = 'media/' + product.image + '.webp';
    img.alt = '';
    if (lazy) img.loading = 'lazy';
    return img;
  }
  function priceText(item) {
    if (item.stopped) return t('Нет в наличии');
    if (item.price == null) return '';
    return typeof item.price === 'number' ? ui.money(item.price) : t('от')+' '+ui.money(Number(item.price.match(/\d+/)[0]));
  }
  function productButton(item, small=false) {
    const kind = small ? 'rec' : item.family==='hookah' ? 'tariff' : 'tile';
    const button = element('button', '', 'menu-card '+kind);
    button.dataset.productId=item.id;
    const price = priceText(item);
    const hours = kind === 'tariff' && item.id.startsWith('weekday') && item.description
      ? t(item.description) : '';
    button.type = 'button';
    button.setAttribute('aria-haspopup','dialog');
    button.setAttribute('aria-label', t('Открыть: ') + [t(item.name),price,hours].filter(Boolean).join(', '));
    const portrait = element('picture','','card-photo');
    portrait.append(productImage(item, !small));
    const name = element('span', t(item.name), 'card-name');
    const label = hours ? element('span', '', 'tariff-copy') : name;
    if (hours) {
      const schedule = element('span', '', 'tariff-hours');
      const clock = element('i');
      clock.dataset.icon = 'clock';
      schedule.append(clock, element('span', hours));
      addIcons(schedule);
      label.append(name, schedule);
    }
    const foot = element('span', '', 'card-foot');
    if (price) foot.append(element('bdi',price));
    if (!small) {
      const arrow = element('i');
      arrow.dataset.icon = 'arrow';
      foot.append(arrow);
      addIcons(foot);
    }
    button.append(portrait,label,foot);
    button.addEventListener('click', () => showProduct(item));
    return button;
  }

  function fillRecommendations(recGrid,item){
    const others = products.filter(other => !other.stopped && other.id !== item.id && (item.family==='hookah')===(other.family==='hookah'));
    const byRelevance = other => (other.group === item.group ? 4 : 0) + (other.family === item.family ? 2 : 0);
    const recommendations = others.sort((a,b) => byRelevance(b) - byRelevance(a)).slice(0,3);
    for (const other of recommendations) recGrid.append(productButton(other, true));
  }

  function showProduct(item) {
    productDialog.dataset.item=item.id;
    const wasOpen = productDialog.open;
    const heading = element('h2', t(item.name));
    heading.id = 'product-name';
    heading.tabIndex = -1;
    const figure = element('figure');
    figure.append(productImage(item, false), element('figcaption', t('Иллюстрация позиции')));
    const info = element('div');
    info.append(element('p', t(item.group), 'eyebrow'), heading);
    if (item.price != null) info.append(element('strong', priceText(item), 'price'));
    if (item.size) info.append(element('span', t(item.size), 'product-size'));
    if (item.description) info.append(element('p', t(item.description), 'detail-desc'));
    const lead = element('div', '', 'product-lead');
    lead.append(figure, info);

    const related = element('section', '', 'related');
    const recGrid = element('div', '', 'rec-grid');
    fillRecommendations(recGrid,item);
    related.append(element('h3', t('Похожие позиции')), recGrid);

    const booking = element('div', '', 'bookrow');
    const book = element('button', '', 'button gold');
    book.type = 'button';
    book.dataset.openFloor = '';
    const icon = element('i');
    icon.dataset.icon = 'calendar';
    book.append(icon, t('Забронировать столик'));
    booking.append(book);
    info.append(booking);
    productContent.replaceChildren(lead, related);
    addIcons(booking);
    openDialog(productDialog);
    if (wasOpen) heading.focus({preventScroll:true});
  }

  function repaintPrices(){
    const active=document.activeElement;
    const selected=active?.dataset.productId, prior=opener?.dataset.productId;
    renderItems();
    const card=id=>Array.from(document.querySelectorAll('#items .tile,#tariffs .tariff')).find(btn=>btn.dataset.productId===id);
    if(prior)opener=card(prior)||search;
    if(productDialog.open){
      const item=products.find(p=>p.id===productDialog.dataset.item);
      const price=productContent.querySelector('.price');
      if(price)price.textContent=priceText(item);
      const grid=productContent.querySelector('.rec-grid');
      grid.replaceChildren();
      fillRecommendations(grid,item);
      if(selected)(Array.from(grid.children).find(btn=>btn.dataset.productId===selected)||document.getElementById('product-name')).focus({preventScroll:true});
    }else if(selected)(card(selected)||search).focus({preventScroll:true});
  }
  async function refreshMenu(){
    if(document.hidden||busy||Date.now()-lastCheck<900000)return;
    busy=true;lastCheck=Date.now();
    const ctl=new AbortController(), timer=setTimeout(()=>ctl.abort(),10000);
    try{
      const response=await fetch('api/index.php?action=retail-menu',{cache:'no-store',credentials:'omit',signal:ctl.signal});
      if(!response.ok)return;
      const data=await response.json();
      if(applyPrices(data.items,data.at,data.now))repaintPrices();
    }catch{ /* Keep the last accepted prices. Stop flags expire independently. */ }
    finally{clearTimeout(timer);busy=false;}
  }

  // Load the list only when a visitor asks for the adult section.
  const tobacco='Табак';
  const brandPanel=document.querySelector('#brand-panel');
  const brandList=document.querySelector('#brand-list');
  const brandNote=document.querySelector('#brand-note');
  const brandConfirm=document.querySelector('#brand-confirm');
  const brandReload=document.querySelector('#brand-reload');
  const amounts=document.querySelector('#tariffs');
  const status=document.querySelector('#menu-status');
  const empty=document.querySelector('#menu-empty');
  const menuTip=document.querySelector('.menu-tip');
  const searchLabel=document.querySelector('.menu-search span');
  let confirmed=false, stock=null, loading=false, failed=false, lastFetch=0;
  let previousSearch='', brandSearch='';
  const groups = ['Все','Кальяны',tobacco,...new Set(products.filter(p=>p.family!=='hookah').map(p=>p.group))];
  const search=document.getElementById('menu-search');
  const normalize=value=>String(value).toLocaleLowerCase(ui.prefs.lang).normalize('NFKD').replace(/[\u0300-\u036f]/g,'').trim();
  const searchable=new Map(products.map(item=>{
    const keys=[item.name,item.description,item.group,item.size];
    if(item.family==='hookah')keys.push('кальян паровой коктейль');
    const words=keys.filter(Boolean).flatMap(key=>[key,t(key)]);
    return [item,normalize(words.join(' '))];
  }));
  const terms=()=>normalize(search.value).split(/\s+/).filter(Boolean);
  function paintBrands(){
    if(group!==tobacco)return;
    const valid=Boolean(stock?.updatedAt);
    brandConfirm.hidden=confirmed;
    search.placeholder=searchLabel.textContent;
    search.parentElement.hidden=!confirmed;
    brandReload.hidden=!confirmed;brandReload.disabled=loading;
    brandList.replaceChildren();
    empty.hidden=true;
    status.textContent='';
    if(!confirmed){brandNote.textContent=t('Раздел для совершеннолетних.');return;}
    if(loading&&!valid){brandNote.textContent=t('Данные загружаются');return;}
    if(!valid||failed){brandNote.textContent=t('Уточните наличие у мастера.');return;}
    const timestamp=new Intl.DateTimeFormat(ui.prefs.lang,{day:'2-digit',month:'2-digit',hour:'2-digit',minute:'2-digit',timeZone:'Europe/Moscow'}).format(stock.updatedAt*1000);
    brandNote.textContent=t('Наличие на')+' '+timestamp+' '+t('МСК');
    if(!stock.brands.length){brandNote.textContent+=' · '+t('Уточните наличие у мастера.');return;}
    const words=terms();
    const compact=value=>normalize(value).replace(/[’'\s]/g,'');
    const matches=stock.brands.filter(row=>words.every(word=>compact(row.name).includes(compact(word))));
    brandNote.textContent+=' · '+t('Показано')+' '+matches.length+' '+t('из')+' '+stock.brands.length;
    empty.hidden=matches.length>0;
    for(const brand of matches){
      const li=element('li','','brand-card');
      const img=element('img');
      img.alt='';
      img.loading='lazy';
      img.decoding='async';
      img.width=360;img.height=360;
      const portrait=element('div','','brand-portrait');
      portrait.append(img);
      img.addEventListener('error',()=>{portrait.remove();});
      img.src='media/brands/'+brand.id+'.webp?v=1';
      const name=element('bdi',brand.name);
      li.append(portrait,name);
      if(brand.id==='nash')li.append(element('small',t('Марку уточните у мастера.')));
      brandList.append(li);
    }
  }
  async function loadBrands(force=false){
    if(group!==tobacco||!confirmed||loading||document.hidden)return;
    if(!force&&Date.now()-lastFetch<60000){paintBrands();return;}
    const ctl=new AbortController();
    const timeout=setTimeout(()=>ctl.abort(),10000);
    loading=true;paintBrands();
    try{
      const response=await fetch('api/index.php?action=assortment',{cache:'no-store',credentials:'same-origin',signal:ctl.signal});
      if(!response.ok)throw Error();
      const data=await response.json();
      if(!Array.isArray(data.brands)||!data.brands.every(b=>/^[a-z]+$/.test(b.id)&&typeof b.name==='string'))throw Error();
      stock=data;failed=false;
    }catch{stock=null;failed=true;}
    finally{clearTimeout(timeout);lastFetch=Date.now();loading=false;paintBrands();}
  }
  brandConfirm.onclick=()=>{confirmed=true;loadBrands(true);document.getElementById('brand-title').focus({preventScroll:true});};
  brandReload.onclick=()=>loadBrands(true);
  setInterval(()=>loadBrands(),90000);
  setInterval(refreshMenu,60000);
  document.addEventListener('visibilitychange',refreshMenu);
  window.addEventListener('pageshow',refreshMenu);
  document.addEventListener('visibilitychange',()=>loadBrands());
  window.addEventListener('pageshow',()=>loadBrands());
  search.addEventListener('input',()=>{shown=pageSize;renderItems();});
  document.getElementById('menu-reset').onclick=()=>{
    search.value='';
    if(group!==tobacco)filters.firstElementChild.click();
    else paintBrands();
    search.focus();
  };
  function renderItems(focusIndex) {
    const lookingAtBrands=group===tobacco;
    brandPanel.hidden=!lookingAtBrands;
    menuTip.hidden=lookingAtBrands;
    amounts.hidden=teaTitle.hidden=menu.hidden=more.hidden=lookingAtBrands;
    searchLabel.textContent=t(lookingAtBrands?'Поиск по марке':'Поиск в меню');
    search.placeholder=searchLabel.textContent;
    search.parentElement.hidden=lookingAtBrands&&!confirmed;
    if(lookingAtBrands){paintBrands();return;}
    const words=terms();
    const filtered=products.filter(item=>{
      if(group!=='Все'&&item.group!==group)return false;
      return words.every(term=>searchable.get(item).includes(term)||priceText(item).replace(/\s/g,'').includes(term));
    });
    const offers=filtered.filter(item=>item.family==='hookah');
    const teas=filtered.filter(item=>item.family!=='hookah');
    empty.hidden=filtered.length>0;
    amounts.hidden=!offers.length;
    amounts.replaceChildren();
    if(offers.length){
      const head=element('div','','tariff-heading');
      head.append(element('h3',t('Кальяны'),'menu-title'));
      const rows=element('div','','tariff-list');
      rows.append(...offers.map(item=>productButton(item)));
      amounts.append(head,rows);
    }
    const visible=teas.slice(0,shown);
    teaTitle.hidden=menu.hidden=!visible.length;
    menu.replaceChildren(...visible.map(item=>productButton(item)));
    more.hidden=visible.length>=teas.length;
    more.textContent=t('Показать ещё')+' ('+Math.min(pageSize,teas.length-visible.length)+')';
    status.textContent=t('Показано')+' '+(visible.length+offers.length)+' '+t('из')+' '+filtered.length;
    if(focusIndex!=null)menu.children[focusIndex]?.focus({preventScroll:true});
  }
  for(const choice of groups){
    const button=element('button',t(choice)+(choice===tobacco?' 18+':''),'filter');
    button.type='button';
    button.setAttribute('aria-pressed',String(choice===group));
    if(choice===tobacco)button.setAttribute('aria-controls','brand-panel');
    button.addEventListener('click',()=>{
      if(choice===tobacco&&group!==tobacco){previousSearch=search.value;search.value=brandSearch;}
      if(choice!==tobacco&&group===tobacco){brandSearch=search.value;search.value=previousSearch;}
      group=choice;
      shown=pageSize;
      for(const option of filters.children)option.setAttribute('aria-pressed', String(option===button));
      if(group===tobacco||location.hash==='#tobacco')history.replaceState(null,'',group===tobacco?'#tobacco':'#menu');
      renderItems();
      if(group===tobacco)loadBrands();
    });
    filters.append(button);
  }
  function followMenuLink(){
    if(location.hash==='#tobacco'){
      filters.children[2].click();
      document.getElementById('menu').scrollIntoView({behavior:'instant'});
    }else if(location.hash==='#menu'&&group===tobacco)filters.firstElementChild.click();
  }
  for(const anchor of document.querySelectorAll('a[href="#tobacco"]')){
    anchor.addEventListener('click',()=>{if(location.hash==='#tobacco')followMenuLink();});
  }
  window.addEventListener('hashchange',followMenuLink);
  followMenuLink();
  more.addEventListener('click', () => {
    const firstNew = shown;
    shown += pageSize;
    renderItems(firstNew);
  });
  renderItems();
  ui.fxReady.then(()=>{renderItems(); if(productDialog.open) showProduct(products.find(x=>x.id===productDialog.dataset.item));});
})();
