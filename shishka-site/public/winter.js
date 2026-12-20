(() => {
  'use strict';
  const card = document.querySelector('.new-year');
  if (!card) return;
  const [opens, closes] = Array.from(card.querySelectorAll('time'), el => new Date(el.dateTime));
  const zone = 'Europe/Moscow';

  // Show the plan only on request. The arrival remains editable in the normal dialog.
  card.addEventListener('click', event => {
    if (!window.ShishkaFloor || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    const now = Date.now();
    if (now >= closes.getTime()) return window.ShishkaFloor.open();
    const halfHour = 30 * 60000;
    const upcoming = Math.ceil((now + 60000) / halfHour) * halfHour;
    const arrival = Math.max(opens.getTime(), upcoming < closes.getTime() ? upcoming : now + 60000);
    if (arrival >= closes.getTime()) return window.ShishkaFloor.open();
    const format = new Intl.DateTimeFormat('en-GB', {
      timeZone:zone, year:'numeric', month:'2-digit', day:'2-digit',
      hour:'2-digit', minute:'2-digit', hourCycle:'h23'
    });
    const parts = Object.fromEntries(format.formatToParts(arrival).map(p => [p.type,p.value]));
    window.ShishkaFloor.open({date:[parts.year,parts.month,parts.day].join('-'), from:parts.hour+':'+parts.minute});
  });

  // Use the site's existing text walker, including for the short dates in contacts.
  const headings = {
    en:"Open on New Year’s Eve",de:"Silvester geöffnet",fr:"Ouvert pour le réveillon du Nouvel An",
    es:"Abrimos en Nochevieja",it:"Aperti a Capodanno",pt:"Abrimos na noite de Ano Novo",
    tr:"Yılbaşı gecesi açığız",ar:"نستقبلكم ليلة رأس السنة",zh:"跨年夜营业时间",ja:"大晦日の営業時間",
    ko:"새해맞이 영업시간",hi:"नए साल की पूर्व संध्या पर खुले हैं",bn:"বর্ষবরণের রাতে খোলা থাকছে",
    ur:"نئے سال کی رات ہم کھلے ہیں",id:"Buka pada malam tahun baru",vi:"Mở cửa đêm giao thừa",
    fa:"شب سال نو باز هستیم",uk:"Працюємо в новорічну ніч"
  };
  window.Shishka.ready.then(() => {
    const lang = window.Shishka.prefs.lang;
    const dictionary = window.ShishkaVisitLanguages?.[lang];
    if (!dictionary || !headings[lang]) return;
    const dates = new Intl.DateTimeFormat(lang,{timeZone:zone,month:'long',day:'numeric'});
    Object.assign(dictionary,{
      'Работаем в новогоднюю ночь':headings[lang],
      '31 декабря':dates.format(opens), '1 января':dates.format(closes)
    });
  });
})();
