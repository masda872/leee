<?php
$uid=$me['id'];
switch($tab){
case 'favorites':
 echo '<h2>Избранное</h2>';
 $rows=query('SELECT p.*, EXISTS(SELECT 1 FROM perfume_photo WHERE perfume_id=p.id) AS has_photo FROM favorite f JOIN perfume p ON p.id=f.perfume_id WHERE f.member_id=? AND p.active=1',[$uid])->fetchAll();
 if(!$rows)echo '<p>Сохраняйте понравившиеся ароматы из карточек каталога.</p>';
 foreach($rows as $p){echo '<section><a class="thumb-label" href="/?aroma='.$p['id'].'">'.productThumb($p['id'],(bool)$p['has_photo']).esc($p['brand'].' · '.$p['name']).'</a>';form('favorite');hidden('product',$p['id']);hidden('mode','remove');endform('Убрать');echo '</section>';}break;
case 'reviews':
 echo '<h2>Мои отзывы</h2>';
 $rows=query('SELECT r.*,p.name, EXISTS(SELECT 1 FROM perfume_photo WHERE perfume_id=p.id) AS has_photo FROM review r JOIN perfume p ON p.id=r.perfume_id WHERE member_id=? ORDER BY r.id DESC',[$uid])->fetchAll();
 if(!$rows)echo '<p>Оценить аромат можно в его карточке.</p>';
 foreach($rows as $r){echo '<section><a class="thumb-label" href="/?aroma='.$r['perfume_id'].'">'.productThumb($r['perfume_id'],(bool)$r['has_photo']).esc($r['name']).'</a><p>'.esc(['pending'=>'На модерации','published'=>'Опубликован','rejected'=>'Отклонён'][$r['status']]).' · '.$r['rating'].'/5</p><p>'.esc($r['body']).'</p></section>';}break;
case 'orders':
 $orders=query('SELECT * FROM shop_order WHERE member_id=? ORDER BY id DESC',[$uid])->fetchAll();
 require __DIR__.'/orders-view.php';break;
default:
 echo '<h2>Мой профиль</h2><p>'.esc($me['email']).'</p>';form('profile');field('Имя','name',$me['name']);field('Телефон','phone',$me['phone'],'tel',false);endform('Сохранить');
 echo '<h3>Фото профиля</h3>';
 $hasPhoto=query('SELECT 1 FROM member_avatar WHERE member_id=?',[$uid])->fetchColumn();
 echo '<details class="avatar-settings"'.($feedback->matches('avatar')?' open':'').'><summary aria-label="Настроить аватар" title="Настроить аватар">'.avatarFace($hasPhoto?'/avatar.php':'',96).'</summary>';
 form('avatar');field('Изображение до 2 МБ','avatar','','file',true,' accept="image/jpeg,image/png,image/webp"');endform($hasPhoto?'Заменить фото':'Добавить фото');
 if($hasPhoto){form('avatar_remove');endform('Удалить фото');}
 echo '</details>';
}
