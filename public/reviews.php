<section id="reviews"><div class="intro"><small>ВПЕЧАТЛЕНИЯ ОБ АРОМАТАХ</small><h2>Отзывы об ароматах</h2></div>
<div class="review-grid">
<?php foreach ($db->query('SELECT title,author,published,body FROM editorial_review ORDER BY id') as $review): ?>
<article><small><?=h(date('d.m.Y',strtotime($review['published'])))?></small><h3><?=h($review['title'])?></h3><p><?=h($review['body'])?></p><p><?=h($review['author'])?></p></article><?php endforeach ?>
</div></section>
