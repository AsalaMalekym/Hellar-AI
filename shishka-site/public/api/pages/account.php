<?php if (!defined('SHISHKA_PAGE')) { http_response_code(404); exit; } require __DIR__.'/_contact.php'; ?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#100f0d"><meta name="referrer" content="no-referrer">
<title>Личный кабинет · Шишка</title>
<link rel="icon" type="image/png" sizes="120x120" href="/favicon.png">
<link rel="apple-touch-icon" sizes="180x180" href="/apple-touch-icon.png">
<link rel="stylesheet" href="style.css?v=lounge1"><link rel="stylesheet" href="account.css?v=dec26b"><link rel="stylesheet" href="floor.css?v=lounge1">
<?php if(!empty($holidayLights)): ?><link rel="stylesheet" href="lights.css?v=1"><?php endif; ?>
<script src="visit-languages.js?v=menu5"></script><script src="preferences.js?v=contact1"></script><meta name="shishka-traffic" content="<?= htmlspecialchars($trafficCsrf??'',ENT_QUOTES) ?>" data-counter="<?= htmlspecialchars($counterId??'',ENT_QUOTES) ?>">
<script src="traffic.js?v=stats1" defer></script>
<script src="floor.js?v=stats1" defer></script><script src="stock-languages.js" defer></script><script src="stock.js?v=retail3" defer></script><link rel="stylesheet" href="captcha.css?v=lounge1"><script src="captcha.js?v=3" defer></script><link rel="stylesheet" href="analysis-panel.css?v=stats1"><script src="analysis-panel.js?v=stats1" defer></script><script src="account.js?v=stats1" defer></script>
</head>
<body class="account-page">
<header class="masthead"><div class="frame navrow">
<a class="brand" href="./"><img src="media/shishka-mark.webp" alt="" width="44" height="44"><span data-t>Шишка</span></a>
<div class="navcontacts"><a class="social" href="https://vk.ru/shishkaryazan" target="_blank" rel="noopener" aria-label="VK"><i data-ai="vk"></i></a><a class="social" href="https://telegram.me/shishkaryazan" target="_blank" rel="noopener" aria-label="Telegram"><i data-ai="tg"></i></a><a class="tel" href="<?= $venueDial ?>" dir="ltr" aria-label="<?= $venuePhone ?>"><i data-ai="phone"></i><span><?= $venuePhone ?></span></a><a class="backhome" href="./#menu"><i data-ai="menu"></i><span data-t>Меню</span></a></div>
</div></header>
<main class="frame account-frame">
<div class="page-heading"><div><p class="eyebrow" data-t>Кальян-бар · Рязань</p><h1 data-t>Личный кабинет</h1></div>
<button type="button" id="user-button" class="profile-pill"><i data-ai="user"></i><span id="user-title" data-t>Гость</span><i data-ai="down"></i></button></div>
<nav class="account-tabs" aria-label="Личный кабинет">
<a href="#visits" data-page="visits"><i data-ai="calendar"></i><span data-t>Мои бронирования</span></a>
<a href="#settings" data-page="settings"><i data-ai="settings"></i><span data-t>Настройки</span></a>
<a href="#admin" data-page="admin" data-admin hidden><i data-ai="calendar"></i><span data-t>Бронирования</span></a>
<a href="#stock" data-page="stock" data-admin hidden><i data-ai="stock"></i><span data-stock-text="stock">Склад</span></a>
<a href="#analytics" data-page="analytics" data-admin hidden><i data-ai="chart"></i><span data-t>Аналитика</span></a>
</nav>
<p id="feedback" class="feedback" role="status" hidden></p>
<section id="inventory-notices" class="box" hidden><h2 data-t>К закупке</h2><div id="inventory-notice-list"></div></section>
<section id="panel-visits">
<div class="visit-banner">
  <p data-t>Рязань, Краснорядская улица, 5</p>
  <h2 data-t>План зала</h2>
  <button class="acc-btn primary" type="button" data-open-floor><i data-ai="calendar"></i><span data-t>Забронировать столик</span></button>
</div>
<button class="acc-btn" id="visit-login" type="button"><i data-ai="user"></i><span data-t>Войти по почте</span></button>
<section id="account-visits" aria-live="polite"></section>
</section>
<section id="panel-settings" hidden><div class="settings-grid"><article class="box"><div class="box-heading"><h2 data-t>Оформление</h2><i data-ai="sun"></i></div><p class="field-caption" data-t>Тема сайта</p><div class="theme-options">
<button data-theme-pick="dark"><i data-ai="moon"></i><span data-t>Тёмная</span></button>
<button data-theme-pick="light"><i data-ai="sun"></i><span data-t>Светлая</span></button>
<button data-theme-pick="system"><i data-ai="screen"></i><span data-t>Системная</span></button>
</div></article>
<article class="box"><div class="box-heading"><h2 data-t>Язык и валюта</h2><i data-ai="globe"></i></div>
<button class="setting-row" id="pick-lang"><span data-t>Язык сайта</span><strong id="lang-value"></strong><i data-ai="down"></i></button>
<button class="setting-row" id="pick-currency"><span data-t>Валюта цен</span><strong id="currency-value"></strong><i data-ai="down"></i></button>
<p class="subtle" id="rate-note"></p></article></div></section>
<section id="panel-admin" hidden><article class="box"><div class="box-heading"><h2 data-t>Бронирования столиков</h2><button class="acc-btn primary" id="add-book"><i data-ai="plus"></i><span data-t>Добавить бронь</span></button></div>
<div class="date-band"><button type="button" class="acc-btn" id="shift-today" data-t>Сегодня</button><button type="button" class="acc-btn primary" id="walk-in" data-t>Гости с улицы</button><button type="button" class="acc-btn" id="edit-hours" data-t>Часы работы</button><a class="acc-btn" href="#stock"><i data-ai="stock"></i><span data-stock-text="stock">Склад</span></a><button type="button" class="acc-btn" id="admin-floor"><i data-ai="calendar"></i><span data-t>План зала</span></button><label><span data-t>Дата</span><input type="date" id="book-date" required></label><span class="subtle" data-t>Дата и время по Москве</span></div><div id="booking-list" aria-live="polite"></div></article></section>
<section id="panel-analytics" aria-label="Аналитика сайта" hidden></section>
<section id="panel-stock" hidden>
<article class="box" id="stock-retail" hidden>
  <div class="box-heading">
    <h2>Меню и цены · Saby Retail</h2>
    <button class="acc-btn" type="button" id="stock-apply">Применить выгрузку</button>
  </div>
  <p class="subtle" id="stock-sync" role="status"></p>
  <details id="stock-manual" hidden>
    <summary>Запросить свежие данные из Saby</summary>
    <p class="subtle">Для запуска нужен доступ к GitHub. Если выгрузка уже идёт или стоит в очереди, дождитесь её. Иначе выберите Run workflow для ветки main. Обновятся меню и остатки.</p>
    <p><a id="stock-workflow" class="acc-btn" target="_blank" rel="noopener noreferrer">Открыть задание в GitHub ↗</a></p>
  </details>
  <details><summary>Журнал изменений · МСК</summary><ol id="stock-history"></ol></details>
</article>
<article class="box stock-box">
  <div class="box-heading">
    <div><h2 data-stock-text="balances">Остатки материалов</h2><p id="stock-warehouse" class="stock-warehouse" dir="auto"></p></div>
    <button type="button" class="acc-btn" id="stock-refresh"><i data-ai="refresh"></i><span data-t>Обновить</span></button>
  </div>
  <div id="stock-meta" class="stock-meta"></div>
  <p class="feedback" id="stock-status" role="status" hidden></p>
  <div id="stock-catalog" hidden>
    <div class="stock-views" id="stock-views" role="group" aria-label="Склад">
      <button type="button" class="acc-btn" data-view="all" aria-pressed="true" data-t>Все</button>
      <button type="button" class="acc-btn" data-view="tobacco" aria-pressed="false" data-t>Табак</button>
      <button type="button" class="acc-btn" data-view="menu" aria-pressed="false" data-t>В меню у гостей</button>
    </div>
    <div class="stock-filters"><label><span data-stock-text="search">Поиск по материалам и категориям</span><input type="search" id="stock-search" autocomplete="off"></label><label><span data-t>Склад</span><select id="stock-location"></select></label><label><span data-t>Категория</span><select id="stock-category"></select></label><label class="buy-filter"><input type="checkbox" id="stock-buy"><span data-t>К закупке</span></label><span class="subtle" id="stock-count" aria-live="polite"></span></div>
    <div id="stock-results"></div>
  </div>
</article>
</section>
</main>
<footer><div class="frame foot"><a class="brand" href="./"><img src="media/shishka-mark.webp" alt="" width="30" height="30"><span data-t>Шишка</span></a><span data-t>Кальян-бар · Рязань</span><div><a href="https://vk.ru/shishkaryazan" target="_blank" rel="noopener">VK</a><a href="https://telegram.me/shishkaryazan" target="_blank" rel="noopener">Telegram</a></div></div></footer>
<dialog id="stock-editor" aria-labelledby="stock-editor-title"><div class="sheet-body"><h2 id="stock-editor-title" data-t>Минимальный остаток</h2><p id="stock-editor-item"></p><form id="stock-editor-form"><label><span data-t>Минимальный остаток</span><input type="number" min="0" max="1000000000000" step="any" inputmode="decimal" id="stock-input"></label><p class="subtle" data-t>Очистите поле, чтобы убрать минимум.</p><p id="stock-editor-error" role="alert" hidden></p><div class="form-actions"><button type="submit" class="acc-btn primary" data-t>Сохранить</button><button type="button" class="acc-btn" id="stock-editor-close" data-t>Отмена</button></div></form></div></dialog>
<dialog id="sheet" aria-labelledby="sheet-title"><div class="sheet-body"><button class="close" id="close-sheet" type="button" aria-label="Отмена"><i data-ai="close"></i></button><h2 id="sheet-title"></h2><div id="sheet-content"></div><p id="sheet-error" class="feedback" role="alert" hidden></p></div></dialog>
</body></html>
