<section class="service">
<a href="/">← Главная</a>
<h1><?=h($pages[$page])?></h1>
<?php if ($page === 'contacts'): ?>
<h2>Телефоны</h2>
<p>Понедельник — суббота, 10:00–19:00</p>
<p><a href="tel:+74951576161">+7 (495) 157-61-61</a><br><a href="tel:+79267907038">+7 (926) 790-70-38</a></p>
<h2>Электронная почта</h2><p><a href="mailto:info@myscent.ru">info@myscent.ru</a></p>
<h2>Адрес</h2><p>Москва, ул. Складочная, д. 1, стр. 5, БЦ «Гульден»</p>
<?php else: ?>
<?php require_once __DIR__.'/delivery.php'; ?>
<h2><?=h(PICKUP)?></h2>
<p>Самовывоз бесплатный. При оформлении укажите адрес получения.</p>
<h2><?=h(MOSCOW_COURIER)?></h2>
<p>Минимальная сумма товаров — <?=rub(COURIER_MIN/100)?>. Доставка стоит <?=rub(COURIER_FEE/100)?>. При заказе от <?=rub(COURIER_FREE_FROM/100)?> доставка бесплатна.</p>
<p>Оплата при получении.</p>
<a class="source" href="/?page=contacts">Уточнить условия доставки</a>
<?php endif ?></section>
