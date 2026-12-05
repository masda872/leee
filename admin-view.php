<?php
switch($tab){
case 'supplies': require __DIR__.'/supply-view.php';break;
case 'users':
 echo '<h2>Пользователи</h2>';
 foreach(query('SELECT m.id,m.name,m.email,m.role,m.active, EXISTS(SELECT 1 FROM member_avatar WHERE member_id=m.id) AS has_avatar FROM member m ORDER BY m.id DESC') as $u){
 echo '<section><span class="user-avatar">'.avatarFace($u['has_avatar']?'/avatar.php?id='.$u['id']:'').'</span><strong>'.esc($u['name']).'</strong> · '.esc($u['email']).' · '.($u['active']?'Активен':'Отключён');
 if($u['role']==='customer'){form('user',['id'=>$u['id']]);hidden('id',$u['id']);hidden('enabled',$u['active']?0:1);endform($u['active']?'Отключить':'Восстановить');}echo '</section>';}break;
case 'moderate':
 echo '<h2>Отзывы на модерации</h2>';
 $pending=query("SELECT r.*,p.name,m.name AS author FROM review r JOIN perfume p ON p.id=r.perfume_id JOIN member m ON m.id=r.member_id WHERE status='pending' ORDER BY r.id")->fetchAll();
 if(!$pending)echo '<p>Новых отзывов нет.</p>';
 foreach($pending as $r){
    echo '<section><strong>'.esc($r['name']).' · '.esc($r['author']).'</strong> · '.$r['rating'].'/5<p>'.esc($r['body']).'</p>';
    form('moderate',['id'=>$r['id']]);hidden('id',$r['id']);
    formSelect('Решение','status',['published'=>'Опубликовать','rejected'=>'Отклонить']);
    endform('Сохранить');echo '</section>';
 }break;
case 'sales':
case 'reports':
 require_once __DIR__.'/order-period.php';
 $periodIssue=null;
 try { [$where,$params,$orderFilterValues]=orderFilter($_GET,$tab==='sales'); }
 catch(FormIssue $e){ $periodIssue=$e; }
 $formData=new FormFeedback($periodIssue,$_GET);
 echo '<form method="get" action="/account.php">';hidden('tab',$tab);
 field('С даты','from','','date',false);field('По дату','until','','date',false);
 if($tab==='sales')field('Номер заказа','id','','number',false);
 endform('Показать');echo '<p><a class="doc-link" href="?tab='.$tab.'">Сбросить фильтры</a></p>';
 if($periodIssue)break;
 if($tab==='sales'){
    $orders=query('SELECT * FROM shop_order'.$where.' ORDER BY created DESC,id DESC',$params)->fetchAll();
    require __DIR__.'/orders-view.php';
 }
 else{
 $report=query("SELECT COUNT(*) n,COALESCE(SUM(IF(paid AND status='completed',(SELECT SUM(qty*price) FROM order_line WHERE order_id=shop_order.id),0)),0) goods,COALESCE(SUM(IF(paid AND status='completed',delivery,0)),0) shipping FROM shop_order".$where,$params)->fetch();
 echo '<h2>Отчёт за период</h2><p>Заказов: '.$report['n'].' · Товары по оплаченным завершённым заказам: '.$report['goods'].' ₽ · Доставка: '.$report['shipping'].' ₽</p><h3>Текущие остатки</h3><table><tr><th>Вариант</th><th>На складе</th><th>Резерв</th></tr>';
 foreach(query('SELECT p.name,o.sku,o.stock_qty,o.reserved_qty FROM catalog_offer o JOIN perfume p ON p.id=o.perfume_id ORDER BY p.name') as $v)echo '<tr><td>'.esc($v['name'].' · '.$v['sku']).'</td><td>'.$v['stock_qty'].'</td><td>'.$v['reserved_qty'].'</td></tr>';echo '</table>';}break;
case 'catalog':
 require __DIR__.'/catalog-editor.php';break;
}
