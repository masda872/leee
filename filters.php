<form class="catalog-filter" method="get" action="/#collection">
<?php if ($active): ?><input type="hidden" name="category" value="<?=h($active)?>"><?php endif ?>
<div class="find"><label>Название или бренд<input name="q" type="search" value="<?=h(param('q'))?>"></label>
<label>Сортировка<select name="sort"><?php foreach ([''=>'По умолчанию','price'=>'Сначала дешевле','price_desc'=>'Сначала дороже','name'=>'Название: А–Я','name_desc'=>'Название: Я–А','date_desc'=>'Сначала новые','date'=>'Сначала старые'] as $value=>$title): ?><option value="<?=$value?>" <?=$sort===$value?'selected':''?>><?=$title?></option><?php endforeach ?></select></label></div>
<details class="catalog-options"<?=$catalogFeedback->issue?' open':''?>><summary>Фильтры каталога</summary><div class="filter-panel"><button type="button" class="filter-close">Закрыть фильтры</button><div class="filter-fields">
<?php foreach ($groups as $key=>$title): $values=array_keys($choices[$key]); if(!$values)continue; if($key==='volume_ml')sort($values,SORT_NUMERIC);else natcasesort($values); ?>
<details><summary><?=h($title)?><?=count($selected[$key])?' ('.count($selected[$key]).')':''?></summary><div class="filter-options">
<?php foreach($values as $value): ?><label><input type="checkbox" name="<?=$key?>[]" value="<?=h((string)$value)?>" <?=in_array((string)$value,$selected[$key],true)?'checked':''?>> <?=h((string)$value)?></label><?php endforeach ?>
</div></details><?php endforeach ?></div>
<div class="find"><label>Цена от, ₽<input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" name="min" value="<?=h(param('min'))?>"<?=$catalogFeedback->attributes('min','catalog')?>><?=$catalogFeedback->message('min','catalog')?></label><label>Цена до, ₽<input type="text" inputmode="decimal" pattern="[0-9]+([.,][0-9]{1,2})?" name="max" value="<?=h(param('max'))?>"<?=$catalogFeedback->attributes('max','catalog')?>><?=$catalogFeedback->message('max','catalog')?></label></div><div class="choices"><button>Применить фильтры</button><a href="/#collection">Сбросить всё</a></div></div></details>
<button class="catalog-search">Найти</button></form>
