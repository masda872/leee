<?php
$favorited = isset($favoriteIds[$favoriteProduct]);
$favoriteLabel = $favorited ? 'Убрать из избранного' : 'Добавить в избранное';
?>
<?php if($me): ?>
<form class="favorite-form" method="post" action="/account.php">
    <?=token()?>
    <input type="hidden" name="action" value="favorite">
    <input type="hidden" name="product" value="<?=$favoriteProduct?>">
    <input type="hidden" name="mode" value="<?=$favorited?'remove':'add'?>">
    <input type="hidden" name="return_to" value="<?=$favoriteReturn?>">
    <button class="favorite-icon" type="submit" aria-label="<?=$favoriteLabel?>" aria-pressed="<?=$favorited?'true':'false'?>" title="<?=$favoriteLabel?>">
        <span aria-hidden="true"><?=$favorited?'♥':'♡'?></span>
    </button>
</form>
<?php else: ?>
<a class="favorite-icon" href="/account.php" aria-label="Войти, чтобы добавить в избранное" title="Войти, чтобы добавить в избранное"><span aria-hidden="true">♡</span></a>
<?php endif; ?>
