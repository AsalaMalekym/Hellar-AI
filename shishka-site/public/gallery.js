(async () => {
  'use strict';
  const room = document.querySelector('.room[data-gallery]');
  if (!room || room.dataset.ready) return;
  room.dataset.ready = 'true';
  const ui = window.Shishka;
  await ui?.ready;

  // Photo number and the vertical focus for the cropped inline preview only.
  const photos = [[67,58],[78,64],[54,55],[65,82]];
  // Two control labels, enlarge, and one description per photo in display order.
  const copy = {
    ru:'Предыдущее фото|Следующее фото|Увеличить фото|Столик у камина и диван под кирпичным сводом|Кресла и столики в глубине зала|Фонарь с фигуркой Деда Мороза|Две чашки кофе на фоне кирпичной арки',
    en:'Previous photo|Next photo|Enlarge photo|Table by the fireplace and sofa under the brick vault|Armchairs and tables in the back of the lounge|Lantern with a Father Frost figurine|Two cups of coffee by a brick arch',
    de:'Vorheriges Foto|Nächstes Foto|Foto vergrößern|Tisch am Kamin|Sessel und Tische im Gastraum|Laterne mit Weihnachtsmann|Zwei Tassen Kaffee am Ziegelbogen',
    fr:'Photo précédente|Photo suivante|Agrandir la photo|Table près de la cheminée|Fauteuils et tables au fond de la salle|Lanterne du père Noël|Deux cafés sous la voûte de briques',
    es:'Foto anterior|Foto siguiente|Ampliar foto|Mesa junto a la chimenea|Sillones y mesas del salón|Farol con Papá Noel|Dos cafés bajo el arco de ladrillo',
    it:'Foto precedente|Foto successiva|Ingrandisci foto|Tavolo vicino al camino|Poltrone e tavoli nella sala|Lanterna con Babbo Natale|Due caffè sotto l’arco di mattoni',
    pt:'Foto anterior|Próxima foto|Ampliar foto|Mesa junto à lareira|Poltronas e mesas do salão|Lanterna com Papai Noel|Dois cafés sob o arco de tijolos',
    tr:'Önceki fotoğraf|Sonraki fotoğraf|Fotoğrafı büyüt|Şömine yanındaki masa|Salondaki koltuklar ve masalar|Noel Baba figürlü fener|Tuğla kemerin altında iki fincan kahve',
    ar:'الصورة السابقة|الصورة التالية|تكبير الصورة|طاولة بجوار المدفأة|مقاعد وطاولات الصالة|فانوس بداخله مجسم بابا نويل|فنجانا قهوة تحت قوس من الطوب',
    zh:'上一张照片|下一张照片|放大照片|壁炉旁的桌子|大厅里的桌椅|带圣诞老人摆件的提灯|砖拱下的两杯咖啡',
    ja:'前の写真|次の写真|写真を拡大|暖炉のそばのテーブル|店内の椅子とテーブル|サンタの人形が入ったランタン|レンガのアーチの下のコーヒー二杯',
    ko:'이전 사진|다음 사진|사진 확대|벽난로 옆 테이블|홀의 의자와 테이블|산타 인형이 든 랜턴|벽돌 아치 아래 커피 두 잔',
    hi:'पिछली तस्वीर|अगली तस्वीर|तस्वीर बड़ी करें|अंगीठी के पास मेज़|हॉल की कुर्सियाँ और मेज़ें|सांता की मूर्ति वाली लालटेन|ईंटों की मेहराब के नीचे दो कप कॉफ़ी',
    bn:'আগের ছবি|পরের ছবি|ছবি বড় করুন|অগ্নিকুণ্ডের পাশে টেবিল|হলের চেয়ার আর টেবিল|সান্তার মূর্তিসহ লণ্ঠন|ইটের খিলানের নিচে দুই কাপ কফি',
    ur:'پچھلی تصویر|اگلی تصویر|تصویر بڑی کریں|آتش دان کے پاس میز|ہال کی کرسیاں اور میزیں|سانتا کے مجسمے والی لالٹین|اینٹوں کی محراب تلے کافی کے دو کپ',
    id:'Foto sebelumnya|Foto berikutnya|Perbesar foto|Meja dekat perapian|Kursi dan meja di ruang utama|Lentera dengan patung Sinterklas|Dua cangkir kopi di bawah lengkungan bata',
    vi:'Ảnh trước|Ảnh tiếp theo|Phóng to ảnh|Bàn bên lò sưởi|Bàn ghế trong phòng|Đèn lồng có tượng ông già Noel|Hai tách cà phê dưới vòm gạch',
    fa:'عکس قبلی|عکس بعدی|بزرگ کردن عکس|میز کنار شومینه|صندلی‌ها و میزهای سالن|فانوس با مجسمه بابانوئل|دو فنجان قهوه زیر طاق آجری',
    uk:'Попереднє фото|Наступне фото|Збільшити фото|Столик біля каміна та диван під цегляним склепінням|Крісла й столики в глибині залу|Ліхтар із фігуркою Діда Мороза|Дві чашки кави під цегляною аркою'
  };
  const link = room.querySelector('.room-open');
  const preview = link.querySelector('img');
  const controls = room.querySelector('.room-controls');
  const viewer = document.createElement('dialog');
  viewer.className = 'room-view';
  viewer.setAttribute('aria-labelledby','lounge-heading');
  viewer.innerHTML = '<button type="button" class="room-close" autofocus><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5l14 14M5 19 19 5"/></svg></button><img draggable="false" alt="">';
  const full = viewer.querySelector('img');
  const close = viewer.querySelector('.room-close');
  controls.hidden = false;
  viewer.append(controls.cloneNode(true));
  document.body.append(viewer);

  let index = 0;
  let labels, numbers;
  function paint() {
    const [number, focus] = photos[index];
    const path = 'media/rooms/' + number + '.webp?v=2';
    const alt = labels[3+index];
    link.href = path;
    link.setAttribute('aria-label', labels[2] + ' — ' + alt);
    preview.style.objectPosition = 'center ' + focus + '%';
    preview.alt = full.alt = alt;
    if (preview.getAttribute('src') !== path) preview.src = path;
    if (viewer.open) full.src = path;
    const count = numbers.format(index+1) + ' / ' + numbers.format(photos.length);
    for (const root of [room,viewer]) root.querySelector('.room-controls span').textContent = count;
  }
  function translate() {
    const lang = document.documentElement.lang;
    labels = (copy[lang] || copy.ru).split('|');
    numbers = new Intl.NumberFormat(lang);
    close.setAttribute('aria-label',ui?.t('Закрыть') || 'Закрыть');
    for (const root of [room,viewer]) {
      root.querySelector('[data-step="-1"]').setAttribute('aria-label',labels[0]);
      root.querySelector('[data-step="1"]').setAttribute('aria-label',labels[1]);
    }
    paint();
  }
  translate();
  window.addEventListener('shishka-settings', translate);
  function step(delta) {
    index = (index + delta + photos.length) % photos.length;
    paint();
  }
  const direction = () => document.documentElement.dir === 'rtl' ? -1 : 1;
  for (const root of [room,viewer]) {
    root.querySelectorAll('[data-step]').forEach(button => {
      button.addEventListener('click', () => step(Number(button.dataset.step)));
    });
    root.addEventListener('keydown', e => {
      if (e.altKey || e.ctrlKey || e.metaKey || !['ArrowRight','ArrowLeft'].includes(e.key)) return;
      e.preventDefault();
      step((e.key === 'ArrowRight' ? 1 : -1) * direction());
    });
    const surface = root === room ? link : full;
    let start, swiped = false, tapped = false, lastSwipe = -Infinity;
    surface.addEventListener('pointerdown', e => {
      swiped = tapped = false;
      start = e.isPrimary && e.button === 0 ? e : null;
      if (start) surface.setPointerCapture(e.pointerId);
    });
    surface.addEventListener('pointercancel', () => { start = null; });
    surface.addEventListener('pointerup', e => {
      if (!start || e.pointerId !== start.pointerId) return;
      const dx = start.clientX - e.clientX;
      const dy = start.clientY - e.clientY;
      tapped = surface === link && e.pointerType === 'touch' && e.timeStamp - lastSwipe < 1500
        && e.timeStamp - start.timeStamp < 350 && Math.hypot(dx,dy) < 10;
      start = null;
      if (Math.abs(dx) < Math.max(38,Math.abs(dy)*1.5)) return;
      swiped = true; lastSwipe = e.timeStamp;
      step(Math.sign(dx) * direction());
    });
    surface.addEventListener('touchend', e => {
      if (!tapped || !e.cancelable || e.touches.length || !viewer.showModal) return;
      tapped = false;
      e.preventDefault();
      link.click();
    }, {passive:false});
    surface.addEventListener('click', e => {
      if (swiped && e.detail) {
        e.preventDefault();
        e.stopImmediatePropagation();
      }
    });
  }

  if (!viewer.showModal) return; // A regular image link on older browsers.
  link.setAttribute('aria-haspopup','dialog');
  link.addEventListener('click', e => {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    full.src = link.href;
    viewer.showModal();
    document.documentElement.classList.add('room-lock');
  });
  close.addEventListener('click', () => viewer.close());
  viewer.addEventListener('click', e => { if (e.target === viewer) viewer.close(); });
  viewer.addEventListener('close', () => {
    if (viewer.open) return;
    document.documentElement.classList.remove('room-lock');
    link.focus({preventScroll:true});
  });
})();
