(async () => {
  'use strict';
  const room = document.querySelector('.room[data-gallery]');
  if (!room || room.dataset.ready) return;
  room.dataset.ready = 'true';
  const ui = window.Shishka;
  await ui?.ready;

  // Photo number and the vertical focus for the cropped inline preview only.
  const photos = [[67,58],[78,64],[55,60],[65,75],[73,76],[62,74],
                  [59,62],[77,54],[58,57],[70,55],[54,55],[72,58]];
  // Two control labels, enlarge, and one description per photo in display order.
  const copy = {
    ru:'Предыдущее фото|Следующее фото|Увеличить фото|Столик у камина и диван под кирпичным сводом|Кресла и столики в глубине зала|Кожаный диван под круглым зеркалом|Две чашки кофе на фоне кирпичной арки|Диван с яркими подушками рядом с баром|Кресло и фонарь на столике под торшером|Чашка кофе у камина|Кресла у полки с фонарями|Ёлка и экран с чёрно-белым фильмом|Торшер у хвойной гирлянды на арке|Фонарь с фигуркой Деда Мороза|Ёлка и кресло в тёплом свете торшера',
    en:'Previous photo|Next photo|Enlarge photo|Table by the fireplace and sofa under the brick vault|Armchairs and tables in the back of the lounge|Leather sofa under a round mirror|Two cups of coffee by a brick arch|Sofa with colourful cushions by the bar|Armchair and table lantern under a floor lamp|Coffee by the fireplace|Armchairs by a shelf with lanterns|Christmas tree and a black-and-white film on the screen|Floor lamp and evergreen garland on the arch|Lantern with a Father Frost figurine|Christmas tree and armchair in warm lamplight',
    de:'Vorheriges Foto|Nächstes Foto|Foto vergrößern|Tisch am Kamin|Sessel und Tische im Gastraum|Ledersofa unter einem runden Spiegel|Zwei Tassen Kaffee am Ziegelbogen|Sofa an der Bar|Sessel und Tischlaterne|Kaffee am Kamin|Sessel am Laternenregal|Weihnachtsbaum und Schwarz-Weiß-Film|Stehlampe am geschmückten Bogen|Laterne mit Weihnachtsmann|Weihnachtsbaum und Sessel im Lampenlicht',
    fr:'Photo précédente|Photo suivante|Agrandir la photo|Table près de la cheminée|Fauteuils et tables au fond de la salle|Canapé en cuir sous un miroir rond|Deux cafés sous la voûte de briques|Canapé près du bar|Fauteuil et lanterne de table|Café près de la cheminée|Fauteuils près des lanternes|Sapin et film en noir et blanc|Lampadaire et guirlande sur la voûte|Lanterne du père Noël|Sapin et fauteuil à la lumière du lampadaire',
    es:'Foto anterior|Foto siguiente|Ampliar foto|Mesa junto a la chimenea|Sillones y mesas del salón|Sofá de piel bajo un espejo redondo|Dos cafés bajo el arco de ladrillo|Sofá junto al bar|Sillón y farol de mesa|Café junto a la chimenea|Sillones junto a los faroles|Árbol de Navidad y película en blanco y negro|Lámpara de pie y guirnalda en el arco|Farol con Papá Noel|Árbol de Navidad y sillón a la luz de la lámpara',
    it:'Foto precedente|Foto successiva|Ingrandisci foto|Tavolo vicino al camino|Poltrone e tavoli nella sala|Divano in pelle sotto uno specchio rotondo|Due caffè sotto l’arco di mattoni|Divano vicino al bar|Poltrona e lanterna da tavolo|Caffè vicino al camino|Poltrone accanto alle lanterne|Albero di Natale e film in bianco e nero|Lampada da terra e ghirlanda sull’arco|Lanterna con Babbo Natale|Albero di Natale e poltrona illuminati',
    pt:'Foto anterior|Próxima foto|Ampliar foto|Mesa junto à lareira|Poltronas e mesas do salão|Sofá de couro sob um espelho redondo|Dois cafés sob o arco de tijolos|Sofá ao lado do bar|Poltrona e lanterna de mesa|Café junto à lareira|Poltronas perto das lanternas|Árvore de Natal e filme em preto e branco|Luminária de piso e guirlanda no arco|Lanterna com Papai Noel|Árvore de Natal e poltrona iluminadas',
    tr:'Önceki fotoğraf|Sonraki fotoğraf|Fotoğrafı büyüt|Şömine yanındaki masa|Salondaki koltuklar ve masalar|Yuvarlak aynanın altındaki deri kanepe|Tuğla kemerin altında iki fincan kahve|Bar yanındaki kanepe|Koltuk ve masa feneri|Şömine başında kahve|Fenerlerin yanındaki koltuklar|Yılbaşı ağacı ve siyah beyaz film|Lambader ve kemerdeki çam dalları|Noel Baba figürlü fener|Lamba ışığında yılbaşı ağacı ve koltuk',
    ar:'الصورة السابقة|الصورة التالية|تكبير الصورة|طاولة بجوار المدفأة|مقاعد وطاولات الصالة|أريكة جلدية أسفل مرآة مستديرة|فنجانا قهوة تحت قوس من الطوب|أريكة بجوار البار|مقعد وفانوس على الطاولة|قهوة بجوار المدفأة|مقاعد بجانب الفوانيس|شجرة عيد الميلاد وفيلم بالأبيض والأسود|مصباح أرضي وأغصان على القوس|فانوس بداخله مجسم بابا نويل|شجرة عيد الميلاد ومقعد في ضوء المصباح',
    zh:'上一张照片|下一张照片|放大照片|壁炉旁的桌子|大厅里的桌椅|圆镜下的皮沙发|砖拱下的两杯咖啡|吧台旁的沙发|扶手椅和桌上的提灯|壁炉旁的咖啡|提灯旁的扶手椅|圣诞树和黑白电影|落地灯和拱门上的松枝|带圣诞老人摆件的提灯|暖灯下的圣诞树和扶手椅',
    ja:'前の写真|次の写真|写真を拡大|暖炉のそばのテーブル|店内の椅子とテーブル|丸い鏡の下の革張りソファ|レンガのアーチの下のコーヒー二杯|バーの横のソファ|肘掛け椅子と卓上ランタン|暖炉のそばのコーヒー|ランタンのそばの椅子|クリスマスツリーと白黒映画|フロアランプとアーチのガーランド|サンタの人形が入ったランタン|暖かな明かりに照らされたツリーと椅子',
    ko:'이전 사진|다음 사진|사진 확대|벽난로 옆 테이블|홀의 의자와 테이블|둥근 거울 아래 가죽 소파|벽돌 아치 아래 커피 두 잔|바 옆 소파|안락의자와 탁상용 랜턴|벽난로 옆 커피|랜턴 옆 안락의자|크리스마스트리와 흑백 영화|플로어 램프와 아치의 화환|산타 인형이 든 랜턴|조명 아래 트리와 안락의자',
    hi:'पिछली तस्वीर|अगली तस्वीर|तस्वीर बड़ी करें|अंगीठी के पास मेज़|हॉल की कुर्सियाँ और मेज़ें|गोल आईने के नीचे चमड़े का सोफ़ा|ईंटों की मेहराब के नीचे दो कप कॉफ़ी|बार के पास सोफ़ा|आरामकुर्सी और मेज़ पर लालटेन|अंगीठी के पास कॉफ़ी|लालटेन के पास कुर्सियाँ|क्रिसमस ट्री और श्वेत-श्याम फ़िल्म|फ़्लोर लैंप और मेहराब पर झालर|सांता की मूर्ति वाली लालटेन|लैंप की रोशनी में ट्री और कुर्सी',
    bn:'আগের ছবি|পরের ছবি|ছবি বড় করুন|অগ্নিকুণ্ডের পাশে টেবিল|হলের চেয়ার আর টেবিল|গোল আয়নার নিচে চামড়ার সোফা|ইটের খিলানের নিচে দুই কাপ কফি|বারের পাশে সোফা|আরামকেদারা ও টেবিলের লণ্ঠন|অগ্নিকুণ্ডের পাশে কফি|লণ্ঠনের পাশে চেয়ার|ক্রিসমাস গাছ আর সাদা-কালো সিনেমা|ল্যাম্প ও খিলানের মালা|সান্তার মূর্তিসহ লণ্ঠন|ল্যাম্পের আলোয় গাছ আর চেয়ার',
    ur:'پچھلی تصویر|اگلی تصویر|تصویر بڑی کریں|آتش دان کے پاس میز|ہال کی کرسیاں اور میزیں|گول آئینے کے نیچے چمڑے کا صوفہ|اینٹوں کی محراب تلے کافی کے دو کپ|بار کے پاس صوفہ|آرام کرسی اور میز پر لالٹین|آتش دان کے پاس کافی|لالٹینوں کے پاس کرسیاں|کرسمس ٹری اور بلیک اینڈ وائٹ فلم|لیمپ اور محراب پر جھالر|سانتا کے مجسمے والی لالٹین|لیمپ کی روشنی میں درخت اور کرسی',
    id:'Foto sebelumnya|Foto berikutnya|Perbesar foto|Meja dekat perapian|Kursi dan meja di ruang utama|Sofa kulit di bawah cermin bundar|Dua cangkir kopi di bawah lengkungan bata|Sofa dekat bar|Kursi dan lentera meja|Kopi dekat perapian|Kursi dekat lentera|Pohon Natal dan film hitam putih|Lampu lantai dan untaian daun di lengkungan|Lentera dengan patung Sinterklas|Pohon Natal dan kursi dalam cahaya lampu',
    vi:'Ảnh trước|Ảnh tiếp theo|Phóng to ảnh|Bàn bên lò sưởi|Bàn ghế trong phòng|Sô pha da dưới gương tròn|Hai tách cà phê dưới vòm gạch|Sô pha cạnh quầy bar|Ghế bành và đèn lồng trên bàn|Cà phê bên lò sưởi|Ghế bành cạnh đèn lồng|Cây thông và phim đen trắng|Đèn đứng và dây lá trên vòm|Đèn lồng có tượng ông già Noel|Cây thông và ghế dưới ánh đèn',
    fa:'عکس قبلی|عکس بعدی|بزرگ کردن عکس|میز کنار شومینه|صندلی‌ها و میزهای سالن|مبل چرمی زیر آینه گرد|دو فنجان قهوه زیر طاق آجری|مبل کنار بار|صندلی راحتی و فانوس رومیزی|قهوه کنار شومینه|صندلی‌های کنار فانوس‌ها|درخت کریسمس و فیلم سیاه‌وسفید|آباژور ایستاده و ریسه روی طاق|فانوس با مجسمه بابانوئل|درخت و صندلی در نور چراغ',
    uk:'Попереднє фото|Наступне фото|Збільшити фото|Столик біля каміна та диван під цегляним склепінням|Крісла й столики в глибині залу|Шкіряний диван під круглим дзеркалом|Дві чашки кави під цегляною аркою|Диван із яскравими подушками біля бару|Крісло й ліхтар на столику під торшером|Чашка кави біля каміна|Крісла біля полиці з ліхтарями|Ялинка та екран із чорно-білим фільмом|Торшер біля хвойної гірлянди на арці|Ліхтар із фігуркою Діда Мороза|Ялинка та крісло в теплому світлі торшера'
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
    const path = 'media/rooms/' + number + '.webp';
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
    let start, swiped = false;
    surface.addEventListener('pointerdown', e => {
      swiped = false;
      start = e.isPrimary && e.button === 0 ? e : null;
      if (start) surface.setPointerCapture(e.pointerId);
    });
    surface.addEventListener('pointercancel', () => { start = null; });
    surface.addEventListener('pointerup', e => {
      if (!start || e.pointerId !== start.pointerId) return;
      const dx = start.clientX - e.clientX;
      const dy = start.clientY - e.clientY;
      start = null;
      if (Math.abs(dx) < Math.max(38,Math.abs(dy)*1.5)) return;
      swiped = true;
      step(Math.sign(dx) * direction());
    });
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
