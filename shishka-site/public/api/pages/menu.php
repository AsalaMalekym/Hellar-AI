<?php
if (!defined('SHISHKA_PAGE')) { http_response_code(404); exit; }
require __DIR__.'/_contact.php';
require_once __DIR__.'/../visit-tools.php';
$week=weeklyHours();
$daily=count(array_filter($week,static function($day)use($week){return $day!==$week[0];}))===0;
$now=venueNow();
$shift=$week[(int)$now->format('N')-1];
$stamp=$now->format('Y-m-d H:i');
$winter=$stamp>='2026-12-01' && $stamp<'2027-03-01';
// Serve the ordinary schedule if the host is still installing the matching visit rules.
$newYear=$winter && defined('NEW_YEAR_END') && $stamp<NEW_YEAR_END && isset($week[3]);
$night=$newYear && $stamp>=substr(NEW_YEAR_START,0,10);
$hoursLabel=$daily && !$newYear?'Ежедневно':'Сегодня';
if($night){
    $hoursLabel='31 декабря';
    $shift=[substr(NEW_YEAR_START,11),substr(NEW_YEAR_END,11)];
}
$preview=null;
try{
    require_once __DIR__.'/../bookings.php';
    $preview=tablePreview($now);
}catch(Throwable $e){ /* An unavailable plan must not block the menu. */ }
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#100f0d">
  <title>Шишка — кальян-бар в Рязани</title>
  <meta name="description" content="Меню кальян-бара «Шишка», чайная карта, отзывы и маршрут. Рязань, Краснорядская улица, 5.">
  <link rel="icon" href="media/shishka-mark.webp" type="image/webp">
  <link rel="preload" href="fonts/cormorant.woff" as="font" type="font/woff" crossorigin>
  <link rel="stylesheet" href="style.css?v=tables1">
  <link rel="stylesheet" href="floor.css?v=lounge1">
  <?php if($winter): ?><link rel="stylesheet" href="winter.css?v=2027"><?php endif; ?>
  <?php if(!empty($holidayLights)): ?><link rel="stylesheet" href="lights.css?v=1"><?php endif; ?>
  <script src="visit-languages.js?v=cards1"></script><script src="preferences.js?v=contact1"></script>
  <?php
  $retail=[];$retailAsOf=null;
  try{require_once __DIR__.'/../retail.php';$retail=retailPublic($retailAsOf);}catch(Throwable $e){}
  ?>
  <meta name="menu-clock" content="<?= time() ?>">
  <meta name="retail-menu" content="<?= htmlspecialchars(json_encode($retail),ENT_QUOTES) ?>" data-as-of="<?= (int)$retailAsOf ?>">
  <script src="catalog.js?v=menu6-lounge" defer></script>
  <meta name="shishka-traffic" content="<?= htmlspecialchars($trafficCsrf??'',ENT_QUOTES) ?>" data-counter="<?= htmlspecialchars($counterId??'',ENT_QUOTES) ?>">
<script src="traffic.js?v=stats1" defer></script>
<script src="floor.js?v=tables1" defer></script>
  <?php if($newYear): ?><script src="winter.js?v=2027" defer></script><?php endif; ?>
  <script src="menu.js?v=retail2" defer></script>
  <link rel="stylesheet" href="metrics-choice.css?v=stats1">
  <link rel="stylesheet" href="gallery.css?v=dec26">
  <script defer src="gallery.js?v=dec26"></script>
</head>
<body id="top">
  <a class="skip" href="#menu">Перейти к меню</a>
  <header class="masthead">
    <div class="frame navrow">
      <a class="brand" href="#top" aria-label="Шишка, начало страницы"><img src="media/shishka-mark.webp" alt="" width="44" height="44"><span>Шишка</span></a>
      <nav class="mainnav" id="site-nav" aria-label="Навигация"><a href="#menu">Меню</a><a href="#tobacco"><span>Табак</span> <small>18+</small></a><a href="#lounge">Атмосфера</a><a href="#contacts">Контакты</a><a href="#booking" data-open-floor>Забронировать столик</a></nav>
      <div class="navcontacts"><a class="cabinet-link" href="account.html" aria-label="Личный кабинет"><i data-icon="person"></i><span>Кабинет</span></a><a class="social" href="https://vk.ru/shishkaryazan" target="_blank" rel="noopener" aria-label="Шишка во ВКонтакте"><i data-icon="vk"></i></a><a class="social" href="https://telegram.me/shishkaryazan" target="_blank" rel="noopener" aria-label="Шишка в Telegram"><i data-icon="tg"></i></a><a class="tel" href="<?= $venueDial ?>" dir="ltr" aria-label="Позвонить в Шишку, <?= $venuePhone ?>"><i data-icon="phone"></i><span><?= $venuePhone ?></span></a><button type="button" class="nav-toggle" aria-label="Навигация" aria-expanded="false" aria-controls="site-nav"><i data-icon="bars"></i></button></div>
    </div>
  </header>
  <main>
    <section class="hero" aria-labelledby="title">
      <picture class="hero-photo venue-photo">
        <img src="media/rooms/55.webp" alt="" fetchpriority="high" width="1536" height="1152">
      </picture>
      <?php if($winter): ?>
      <div class="winter-scene" aria-hidden="true">
        <?php if(!empty($holidayLights)): ?><img src="media/winter-fir.webp?v=2027" alt="" width="960" height="640"><?php endif; ?>
      </div>
      <?php endif; ?>
      <div class="frame hero-inner">
        <div class="hero-copy">
          <p class="overline"><span></span>Кальянная в Рязани</p>
          <h1 id="title">Шишка</h1>
          <?php if($newYear): ?>
          <a class="new-year" href="#booking" aria-haspopup="dialog">
            <span class="night-heading">Работаем в новогоднюю ночь</span>
            <span class="night-range" dir="ltr">
              <time datetime="<?= str_replace(' ','T',NEW_YEAR_START) ?>+03:00"><span>31 декабря</span> <b>18:00</b></time>
              <i data-icon="arrow" aria-hidden="true"></i>
              <time datetime="<?= str_replace(' ','T',NEW_YEAR_END) ?>+03:00"><span>1 января</span> <b>06:00</b></time>
            </span>
            <span class="sr">План зала</span>
          </a>
          <?php else: ?>
          <p class="intro">Кальяны и чай под кирпичными сводами<br class="wide-only"> в центре Рязани.</p>
          <?php endif; ?>
          <div class="hero-actions"><a class="button gold" href="#booking" data-open-floor><i data-icon="calendar"></i>Забронировать столик</a><a class="button outline" href="#menu"><i data-icon="menu"></i>Смотреть меню</a></div>
          <a class="table-preview" href="#booking" data-open-floor data-preview="<?= htmlspecialchars(json_encode($preview),ENT_QUOTES) ?>" aria-haspopup="dialog">
            <i data-icon="clock" aria-hidden="true"></i><time hidden></time><strong>План зала</strong><i data-icon="arrow" aria-hidden="true"></i>
          </a>
        </div>
        <div class="hero-meta"><a class="address-link" href="#contacts"><i data-icon="pin"></i>Краснорядская ул., 5</a><span class="meta-rule"></span><p class="hero-hours"><span><?= $hoursLabel ?></span> · <?php if($shift): ?><bdi dir="ltr"><time><?= htmlspecialchars($shift[0]) ?></time>–<time><?= htmlspecialchars($shift[1]) ?></time></bdi><?php else: ?><span>Выходной</span><?php endif; ?></p><span class="meta-rule"></span><a href="https://yandex.ru/maps/org/shishka/66031292933/reviews/" target="_blank" rel="noopener" class="rating" aria-label="Рейтинг 5,0, читать отзывы в Яндекс Картах"><img src="media/yandex-maps.png" alt="" width="22" height="22"><strong>5,0</strong><span class="star" aria-hidden="true">★</span><span>Яндекс Карты</span></a></div>
      </div>
    </section>
    <section class="catalog frame" id="menu" aria-labelledby="menu-heading">
      <div class="section-head"><div><h2 id="menu-heading">Меню</h2></div><p class="menu-tip"><a class="textlink" href="#booking" data-open-floor><i data-icon="calendar"></i>Забронировать столик</a></p></div>
      <div class="menu-tools"><div id="filters" class="filters" role="group" aria-label="Разделы меню"></div>
      <label class="menu-search"><i data-icon="search"></i><span class="sr">Поиск в меню</span><input id="menu-search" type="search" autocomplete="off" aria-controls="tariffs items brand-list"></label></div>
      <p class="sr" id="menu-status" role="status"></p>
      <section id="brand-panel" aria-labelledby="brand-title" hidden>
        <div class="brand-heading">
          <div><h3 id="brand-title" tabindex="-1">Табак</h3><p id="brand-note" role="status"></p></div>
          <button type="button" class="button gold" id="brand-confirm">Мне есть 18 лет</button>
          <button type="button" class="textlink" id="brand-reload" hidden>Обновить</button>
        </div>
        <p class="brand-help">На фото примеры упаковок. Вкусы и наличие уточняйте у мастера.</p>
        <ul id="brand-list"></ul>
      </section>
      <div id="menu-empty" hidden><p>Ничего не найдено</p><button type="button" class="textlink" id="menu-reset">Сбросить фильтры</button></div>
      <div id="tariffs" hidden></div>
      <h3 class="menu-title" id="tea-title" hidden>Чайная карта</h3>
      <div id="items" class="items"></div>
      <button class="button more" id="more" type="button" hidden>Показать ещё</button>
      <noscript><p>Чтобы открыть фото и описания меню, включите JavaScript. Уточнить меню можно по телефону <a href="<?= $venueDial ?>" dir="ltr"><?= $venuePhone ?></a>.</p></noscript>
    </section>
    <section id="lounge" class="lounge" aria-labelledby="lounge-heading"><div class="frame lounge-pair">
      <div class="room" data-gallery role="group" aria-labelledby="lounge-heading">
        <a class="room-open" href="media/rooms/67.webp">
          <img src="media/rooms/67.webp" loading="lazy" decoding="async" width="1536" height="1152" alt="Столик у камина и диван под кирпичным сводом" draggable="false">
          <span aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M4 10V4h6m4 0h6v6m0 4v6h-6m-4 0H4v-6"/></svg></span>
        </a>
        <div class="room-controls" hidden>
          <button type="button" data-step="-1" aria-label="Предыдущее фото"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m15 5-7 7 7 7"/></svg></button>
          <span dir="ltr" aria-live="polite" aria-atomic="true"></span>
          <button type="button" data-step="1" aria-label="Следующее фото"><svg aria-hidden="true" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7"/></svg></button>
        </div>
      </div>
      <div class="lounge-copy"><p class="eyebrow">О кальян-баре</p><h2 id="lounge-heading">Атмосфера<br><em>«Шишки»</em></h2><p>Кирпичные стены, мягкие кресла и столики у камина. Мы находимся на цокольном этаже дома на Краснорядской.</p><div class="lounge-actions"><button type="button" class="button gold" data-open-floor><i data-icon="calendar"></i>Забронировать столик</button><a class="textlink" href="https://yandex.ru/maps/org/shishka/66031292933/gallery/" target="_blank" rel="noopener">Посмотреть фото в Яндекс Картах</a></div></div>
    </div></section>
    <section class="contacts frame" id="contacts" aria-labelledby="contact-heading">
      <div><p class="eyebrow">Рязань</p><h2 id="contact-heading">Как нас найти</h2><address>Краснорядская улица, 5<span>Цокольный этаж</span></address>
        <a class="contact-phone" href="<?= $venueDial ?>" dir="ltr"><?= $venuePhone ?></a>
        <?php if($newYear): ?>
        <p class="night-contact"><strong>Работаем в новогоднюю ночь</strong>
          <bdi dir="ltr"><span>31 декабря</span> 18:00 — <span>1 января</span> 06:00</bdi>
        </p>
        <?php endif; ?>
        <div class="contact-actions"><button class="button gold" type="button" data-route><i data-icon="route"></i>Как доехать</button><a class="textlink" href="https://yandex.ru/maps/org/shishka/66031292933/reviews/" target="_blank" rel="noopener">Отзывы в Яндекс Картах</a></div>
      </div>
      <div class="map"><iframe title="Кальян-бар «Шишка» на Яндекс Картах" src="https://yandex.ru/map-widget/v1/?ll=39.736767%2C54.628363&amp;z=17&amp;mode=search&amp;oid=66031292933&amp;ol=biz&amp;lang=ru_RU" loading="lazy" allowfullscreen></iframe><a href="https://yandex.ru/maps/org/shishka/66031292933/" target="_blank" rel="noopener">Открыть карту отдельно</a></div>
    </section>
  </main>
  <footer><div class="frame foot"><a class="brand" href="#top"><img src="media/shishka-mark.webp" alt="" width="34" height="34"><span>Шишка</span></a><span>Кальянная в Рязани</span><div><a href="https://vk.ru/shishkaryazan" target="_blank" rel="noopener">ВКонтакте</a><a href="https://telegram.me/shishkaryazan" target="_blank" rel="noopener">Telegram</a></div></div></footer>
  <button type="button" class="privacy-settings" id="metrics-settings" hidden>Настройки аналитики</button>
  <dialog id="product" aria-labelledby="product-name"><div class="modalbody"><button class="close" type="button" data-close aria-label="Закрыть карточку"><i data-icon="close"></i></button><div id="product-content"></div></div></dialog>
  <dialog id="route" aria-labelledby="route-title"><div class="modalbody routebody"><button type="button" class="close" data-close aria-label="Закрыть выбор карт"><i data-icon="close"></i></button><p class="eyebrow">Маршрут до «Шишки»</p><h2 id="route-title">Как доехать</h2><p>Рязань, Краснорядская улица, 5</p><p class="choose">Выберите приложение карт</p>
    <a class="route-option" href="https://yandex.ru/maps/?mode=routes&amp;rtext=~54.628363%2C39.736767&amp;ruri=~ymapsbm1%3A%2F%2Forg%3Foid%3D66031292933" target="_blank" rel="noopener"><img src="media/yandex-maps.png" alt="">Яндекс Карты</a>
    <a class="route-option" href="https://www.google.com/maps/dir/?api=1&amp;destination=54.628363%2C39.736767" target="_blank" rel="noopener"><i data-icon="pin"></i>Google Карты</a>
    <a class="route-option" href="https://maps.apple.com/?daddr=54.628363%2C39.736767" target="_blank" rel="noopener"><i data-icon="map"></i>Apple Карты</a>
  </div></dialog>
</body>
</html>
