<section class="product-account" id="review-form"><h2>Отзывы об аромате</h2>
<?php $reviews=query("SELECT r.body,r.rating,m.name FROM review r JOIN member m ON m.id=r.member_id WHERE perfume_id=? AND r.status='published' ORDER BY r.id DESC",[$item['id']])->fetchAll();
if(!$reviews)echo '<p>Отзывов пока нет.</p>';else{echo '<p>Средняя оценка: '.round(array_sum(array_column($reviews,'rating'))/count($reviews),1).' / 5</p>';foreach($reviews as $r)echo '<article><strong>'.esc($r['name']).' · '.$r['rating'].'/5</strong><p>'.esc($r['body']).'</p></article>';}
if(!$me):?><a href="/account.php">Войти, чтобы сохранить аромат, оформить заказ или оставить отзыв</a>
<?php else:
$review=query('SELECT rating,body FROM review WHERE member_id=? AND perfume_id=?',[$me['id'],$item['id']])->fetch();
$draft=$_SESSION['review_form']??null;
$reviewFeedback=new FormFeedback();
if ($draft && (int)$item['id']===$draft['product']) {
    unset($_SESSION['review_form']);
    $reviewFeedback=new FormFeedback(new FormIssue($draft['field'],$draft['message']),$draft);
}
$selectedRating=$reviewFeedback->value('rating',$review['rating']??5);
?>
<details<?=$reviewFeedback->issue?' open':''?>><summary>Мой отзыв</summary>
<form method="post" action="/account.php"><?=token()?>
<input type="hidden" name="action" value="review"><input type="hidden" name="product" value="<?=$item['id']?>">
<label>Оценка<select name="rating"<?=$reviewFeedback->attributes('rating','review')?>>
<?php foreach(range(5,1) as $n):?><option <?=(string)$selectedRating===(string)$n?'selected':''?>><?=$n?></option><?php endforeach?>
</select><?=$reviewFeedback->message('rating','review')?></label>
<label>Текст отзыва<textarea name="body" minlength="10" maxlength="2000" required<?=$reviewFeedback->attributes('body','review')?>><?=esc($reviewFeedback->value('body',$review['body']??''))?></textarea><?=$reviewFeedback->message('body','review')?></label>
<button>Отправить на модерацию</button>
</form></details>
<?php endif;?></section>
