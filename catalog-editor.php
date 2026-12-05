<?php require_once __DIR__.'/catalog-attributes.php'; ?><?php
$brands=query('SELECT name FROM shop_brand ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
$cats=query('SELECT code,title FROM shop_category')->fetchAll(PDO::FETCH_KEY_PAIR);
if(!isset($_GET['edit'])){
 $catalogSettings=$feedback->matches('brand')||$feedback->matches('category');
 echo '<h2>Каталог</h2><a href="?tab=catalog&edit=0">Создать аромат</a><details'.($catalogSettings?' open':'').'><summary>Бренды и категории</summary>';
 form('brand');formSelect('Бренд','old',[''=>'Новый бренд']+array_combine($brands,$brands));
 field('Новое название','name');endform('Сохранить бренд');
 form('category',['rename'=>'']);field('Код новой категории','code');field('Название','title');endform('Добавить категорию');
 foreach($cats as $key=>$title){
     form('category',['code'=>$key,'rename'=>1]);hidden('code',$key);hidden('rename','1');
     field('Название категории «'.$title.'»','title',$title);endform('Переименовать');
 }
 echo '</details><ul>';
 foreach(query('SELECT id,name,brand,active, EXISTS(SELECT 1 FROM perfume_photo WHERE perfume_id=p.id) AS has_photo FROM perfume p ORDER BY brand,name') as $p)echo '<li><a class="thumb-label" href="?tab=catalog&edit='.$p['id'].'">'.productThumb($p['id'],(bool)$p['has_photo']).esc($p['brand'].' · '.$p['name']).'</a>'.($p['active']?'':' · Скрыт').'</li>';echo '</ul>';return;
}
$id=(int)$_GET['edit'];
$p=$id?query('SELECT p.*,e.categories FROM perfume p LEFT JOIN catalog_entry e ON e.perfume_id=p.id WHERE p.id=?',[$id])->fetch():[];
if($id&&!$p){echo '<p>Аромат не найден.</p>';return;}
echo '<h2>'.esc($p['name']??'Новый аромат').'</h2>';form('product',['id'=>$id]);hidden('id',$id);field('Название','name',$p['name']??'');
formSelect('Бренд','brand',array_combine($brands,$brands),$p['brand']??null);
field('Семейство','family',$p['family']??'','text',false);
echo '<label>Описание<textarea required name="description"'.$formData->attributes('description').'>'
    .esc($formData->value('description',$p['description']??'')).'</textarea>'.$formData->message('description').'</label>';
[$productCategories,$pyramids]=$id?catalogAttributes($id):[[],[]];
$tiers=$pyramids[$id]??[];
foreach(['Верхние ноты','Ноты сердца','Базовые ноты'] as $i=>$name)field($name.' через запятую','tier'.$i,implode(', ',$tiers[$name]??[]),'text',false);
foreach($cats as $code=>$title)echo '<label><input type="checkbox" name="categories[]" value="'.esc($code).'" '.(in_array($code,$formData->choices('categories',$productCategories[$id]??[]),true)?'checked':'').'> '.esc($title).'</label>';
field('Фотография','photo','','file',false,' accept="image/jpeg,image/png,image/webp"');
$isActive=$formData->matches('product',['id'=>$id])?$formData->value('active',null)!==null:!empty($p['active']);
echo '<label><input type="checkbox" name="active" '.($isActive?'checked':'').$formData->attributes('active').'> Опубликован'
    .$formData->message('active').'</label>';endform('Сохранить аромат');
if(!$id)return;
$offers=query('SELECT * FROM catalog_offer WHERE perfume_id=? ORDER BY id',[$id])->fetchAll();
foreach([...$offers,[]] as $v){
 $offerIdentity=['id'=>$v['id']??0,'product'=>$id];
 echo '<details'.($feedback->matches('offer',$offerIdentity)?' open':'').'><summary>'.esc($v['label']??'Добавить вариант').'</summary>';
 form('offer',$offerIdentity);hidden('product',$id);hidden('id',$v['id']??0);if($v)hidden('original_stock',$v['stock_qty']);
 foreach(['label'=>'Название варианта','sku'=>'Артикул','volume'=>'Объём, мл','format'=>'Формат','concentration'=>'Концентрация','price'=>'Цена, ₽','stock'=>'На складе'] as $key=>$title){
 $column=['volume'=>'volume_ml','format'=>'format_name','stock'=>'stock_qty'][$key]??$key;field($title,$key,$v[$column]??'','text',$key!=='price');}
 echo '<p>Зарезервировано: '.(int)($v['reserved_qty']??0).'</p>';endform('Сохранить вариант');echo '</details>';
}
