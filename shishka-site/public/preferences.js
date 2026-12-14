(() => {
  'use strict';
  if(location.protocol==='http:' && ['shishka.shop','www.shishka.shop'].includes(location.hostname)) location.replace('https://shishka.shop'+location.pathname+location.search+location.hash);
  const supported = ['ru','en','de','fr','es','it','pt','tr','ar','zh','ja','ko','hi','bn','ur','id','vi','fa','uk'];
  const defaults = {theme:'dark',lang:'ru',currency:'RUB'};
  function read(key) { try { return JSON.parse(localStorage.getItem(key)); } catch { return null; } }
  function write(key,value) { try { localStorage.setItem(key,JSON.stringify(value)); } catch {} }
  const prefs = {...defaults,...read('shishka.settings')};
  if (!supported.includes(prefs.lang)) prefs.lang='ru';
  const scheme = matchMedia('(prefers-color-scheme: light)');
  function applyTheme() {
    document.documentElement.dataset.theme = prefs.theme==='system' ? (scheme.matches?'light':'dark') : prefs.theme;
  }
  applyTheme(); scheme.addEventListener?.('change',applyTheme);
  const localized={};
  let bookingLanguages;
  let dictionaries={}, rates={date:'',rates:{RUB:1}};
  async function fetchJson(url) {
    const response=await fetch(url,{credentials:'same-origin'});
    if (!response.ok) throw new Error('offline');
    return response.json();
  }
  const isAccount=/\/account\.(?:html|php)$/.test(location.pathname);
  async function setLanguage(lang) {
    if (!supported.includes(lang)) lang='ru';
    let dictionary={};
    if (lang!=='ru') {
      if (!localized[lang]) {
        if(!bookingLanguages) bookingLanguages=fetchJson('booking-languages.json?v=lounge1').catch(error=>{bookingLanguages=null;throw error;});
        const [page,booking]=await Promise.all([fetchJson('locales/'+(isAccount?'account':'home')+'-'+lang+'.json?v=contact1'),bookingLanguages]);
        localized[lang]={...page,...booking[lang]};
      }
      dictionary=localized[lang];
    }
    prefs.lang=lang; dictionaries=dictionary;
    document.documentElement.lang=lang; document.documentElement.dir=['ar','ur','fa'].includes(lang)?'rtl':'ltr';
  }
  function t(key) { return dictionaries[key]??window.ShishkaVisitLanguages?.[prefs.lang]?.[key]??key; }
  function money(value,currency=prefs.currency) {
    if (!rates.rates[currency]) currency='RUB';
    const options={style:'currency',currency};
    if(currency==='RUB'&&Number.isInteger(value)) options.maximumFractionDigits=0;
    const formatted=new Intl.NumberFormat(prefs.lang,options).format(value/rates.rates[currency]);
    return currency==='RUB'?formatted:'≈ '+formatted;
  }
  async function loadRates() {
    const base=await fetchJson('rates-fallback.json').catch(()=>null);
    const cached=read('shishka.rates');
    for (const value of [base,cached]) if (value?.rates?.RUB===1 && value.date>=rates.date) rates=value;
    if (location.protocol==='https:') {
      try {
        const current=await fetchJson('api/index.php?action=rates');
        if (current?.rates?.RUB===1 && current.date>=rates.date) { rates=current;write('shishka.rates',current); }
      } catch {}
    }
    window.dispatchEvent(new Event('shishka-rates'));
  }
  async function set(next) {
    if (next.lang && (next.lang!==prefs.lang || !document.documentElement.lang)) await setLanguage(next.lang);
    if (next.theme && ['dark','light','system'].includes(next.theme)) prefs.theme=next.theme;
    if (next.currency && /^[A-Z]{3}$/.test(next.currency)) prefs.currency=next.currency;
    applyTheme(); write('shishka.settings',prefs);
    window.dispatchEvent(new Event('shishka-settings'));
  }
  const ready=setLanguage(prefs.lang).catch(()=>setLanguage('ru'));
  const fxReady=loadRates();
  window.Shishka={prefs,supported,t,money,set,ready,fxReady,get fx(){return rates;}};
})();
