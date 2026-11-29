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
    document.title=t(document.title);
    const desc=document.querySelector('meta[name="description"]');
    desc.content=t(desc.content);
  }
  const icons = {
    person: '<circle cx="12" cy="8" r="3.5"/><path d="M4.5 21v-2a7.5 7.5 0 0 1 15 0v2"/>',
    vk: '<path fill="currentColor" stroke="none" d="M2 5h3.8c.3 4.7 2.4 7.8 4.1 8.2V5h3.6v4.8c1.8-.2 3.6-2.5 4.3-4.8h3.6c-.6 2.8-2.5 5.3-4.6 6.8 2.1 1.1 4.4 3.3 5.2 6.2h-4c-.9-2.3-2.5-4-4.5-4.3V18h-.5C6.5 18 2.7 13.7 2 5Z"/>',
    tg: '<path fill="currentColor" stroke="none" d="m2.3 10.4 17.9-7c1.2-.4 1.9.2 1.5 1.9L18.6 20c-.2 1.1-.8 1.4-1.7.8l-5.1-3.8-2.4 2.3c-.3.3-.5.5-.9.5l.4-5.2 9.4-8.5c.4-.4 0-.5-.5-.2L6.2 13.3 2 12c-1.2-.3-1.2-1.1.3-1.6Z"/>',
    phone: '<path d="m5.2 3.1 2.7-.1 1.6 4-1.7 1.8a13 13 0 0 0 7.4 7.4l1.8-1.8 4 1.7-.1 2.6a2.4 2.4 0 0 1-2.6 2.3C10.3 20.2 3.8 13.7 3 5.7a2.4 2.4 0 0 1 2.2-2.6Z"/>',
    menu: '<path d="M3 5.1c3.4-.8 6.3-.2 9 1.6 2.7-1.8 5.6-2.4 9-1.6v14c-3.3-.9-6.4-.4-9 1.2-2.6-1.6-5.7-2.1-9-1.2zM12 6.7v13"/>',
    route: '<path d="m21 3-6.7 18-3-8.3L3 9.7z"/>',
    pin: '<path d="M19.5 10.1c0 5.3-7.5 11.1-7.5 11.1S4.5 15.4 4.5 10.1a7.5 7.5 0 1 1 15 0Z"/><circle cx="12" cy="10" r="2.4"/>',
    close: '<path d="m6 6 12 12M18 6 6 18"/>',
    calendar: '<rect x="3.5" y="5" width="17" height="16" rx="2"/><path d="M7.5 3v4.5M16.5 3v4.5M4 10.5h16"/>',
    map: '<path d="m2 6 6.5-3 7 3L22 3v15l-6.5 3-7-3L2 21zM8.5 3v15m7-12v15"/>'
  };
  function addIcons(root) {
    for (const slot of root.querySelectorAll('[data-icon]')) {
      slot.innerHTML = '<svg aria-hidden="true" viewBox="0 0 24 24">' + icons[slot.dataset.icon] + '</svg>';
    }
  }
  addIcons(document);

  const productDialog = document.querySelector('#product');
  const routeDialog = document.querySelector('#route');
  const menu = document.querySelector('#items');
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

  function productImage(product, lazy=true) {
    const img = element('img');
    img.src = 'media/' + product.image + '.webp';
    img.alt = '';
    if (lazy) img.loading = 'lazy';
    return img;
  }
  function priceText(item) {
    if (item.price == null) return '';
    return typeof item.price === 'number' ? ui.money(item.price) : t('от')+' '+ui.money(Number(item.price.match(/\d+/)[0]));
  }
  function productButton(item, small) {
    const button = element('button', '', small ? 'rec' : 'tile');
    button.type = 'button';
    button.setAttribute('aria-label', t('Открыть: ') + t(item.name));
    button.title = t(item.name);
    button.append(productImage(item, !small));
    if (small) {
      button.append(element('span', t(item.name)));
    } else {
      const plus = element('span', '+', 'tile-open');
      plus.setAttribute('aria-hidden', 'true');
      button.append(element('span', priceText(item), 'tile-meta'), plus);
    }
    button.addEventListener('click', () => showProduct(item));
    return button;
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
    const others = products.filter(other => other.id !== item.id);
    const byRelevance = other => (other.group === item.group ? 4 : 0) + (other.family === item.family ? 2 : 0);
    const recommendations = others.sort((a,b) => byRelevance(b) - byRelevance(a)).slice(0,3);
    for (const other of recommendations) recGrid.append(productButton(other, true));
    related.append(element('h3', t('Похожие позиции')), recGrid);

    const booking = element('div', '', 'bookrow');
    const book = element('button', '', 'button gold');
    book.type = 'button';
    book.dataset.openFloor = '';
    const icon = element('i');
    icon.dataset.icon = 'calendar';
    book.append(icon, t('Забронировать столик'));
    booking.append(book);
    productContent.replaceChildren(lead, related, booking);
    addIcons(booking);
    openDialog(productDialog);
    if (wasOpen) heading.focus({preventScroll:true});
  }

  const groups = ['Все', ...new Set(products.map(item => item.group))];
  const search=document.getElementById('menu-search');
  const normalize=value=>String(value).toLocaleLowerCase(ui.prefs.lang).normalize('NFKD').replace(/[\u0300-\u036f]/g,'').trim();
  const searchable=new Map(products.map(item=>[item,normalize([item.name,item.description,item.group,item.size].filter(Boolean).flatMap(key=>[key,t(key)]).join(' '))]));
  search.addEventListener('input',()=>{shown=pageSize;renderItems();});
  document.getElementById('menu-reset').onclick=()=>{search.value='';filters.firstElementChild.click();search.focus();};
  function renderItems(focusIndex) {
    const terms=normalize(search.value).split(/\s+/).filter(Boolean);
    const filtered=products.filter(item=>(group==='Все'||item.group===group)&&terms.every(term=>searchable.get(item).includes(term)));
    document.getElementById('menu-empty').hidden=filtered.length>0;
    const visible = filtered.slice(0, shown);
    menu.replaceChildren(...visible.map(item => productButton(item, false)));
    more.hidden = visible.length >= filtered.length;
    more.textContent = t('Показать ещё') + ' (' + Math.min(pageSize, filtered.length - visible.length) + ')';
    document.querySelector('#menu-status').textContent = t('Показано') + ' ' + visible.length + ' ' + t('из') + ' ' + filtered.length;
    if (focusIndex != null) menu.children[focusIndex]?.focus({preventScroll:true});
  }
  for (const choice of groups) {
    const button = element('button', t(choice), 'filter');
    button.type = 'button';
    button.setAttribute('aria-pressed', String(choice === group));
    button.addEventListener('click', () => {
      group = choice;
      shown = pageSize;
      for (const option of filters.children) option.setAttribute('aria-pressed', String(option === button));
      renderItems();
    });
    filters.append(button);
  }
  more.addEventListener('click', () => {
    const firstNew = shown;
    shown += pageSize;
    renderItems(firstNew);
  });
  renderItems();
  ui.fxReady.then(()=>{renderItems(); if(productDialog.open) showProduct(products.find(x=>x.id===productDialog.dataset.item));});
})();
