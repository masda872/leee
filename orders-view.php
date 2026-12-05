<h2>Заказы</h2>
<?php if(!$orders):?><p><?=empty($orderFilterValues)?'Заказов пока нет.':'Заказы по заданным условиям не найдены.'?></p><?php endif;
foreach($orders as $o): $total=(float)$o['delivery']; ?>
<section><h3>Заказ №<?=$o['id']?></h3><p><?=esc($o['created'])?> · <?=$states[$o['status']]?> · <?=$o['paid']?'Оплачен':'Ожидает оплаты'?></p>
<p><?=esc($o['name'].' · '.$o['phone'])?><br><?=esc($o['method'].' · '.$o['address'])?></p>
<ul class="record-list"><?php foreach(query('SELECT l.*,o.perfume_id,EXISTS(SELECT 1 FROM perfume_photo WHERE perfume_id=o.perfume_id) AS has_photo FROM order_line l JOIN catalog_offer o ON o.id=l.offer_id WHERE l.order_id=? ORDER BY l.offer_id',[$o['id']]) as $line):$total+=$line['price']*$line['qty'];?><li class="thumb-label"><?=productThumb($line['perfume_id'],(bool)$line['has_photo'])?><span><?=esc($line['title'].' · '.$line['sku'])?> — <?=$line['qty']?> × <?=esc($line['price'])?> ₽</span></li><?php endforeach;?></ul><p>Доставка <?=esc($o['delivery'])?> ₽ · Итого <?=number_format($total,2,',',' ')?> ₽</p>
<p><a class="doc-link" href="/document.php?type=order-upd&amp;id=<?=$o['id']?>">Скачать проект УПД</a></p>
<?php if($admin && $tab==='sales'){
$options=['new'=>['confirmed','cancelled'],'confirmed'=>['shipped','cancelled'],'shipped'=>['completed']][$o['status']]??[];
if(!$o['paid'] && $o['status']!=='cancelled')$options[]='paid';
if($options){
    form('state',['id'=>$o['id']]);hidden('id',$o['id']);
    $labels=[];
    foreach($options as $key)$labels[$key]=$states[$key]??'Отметить оплату';
    formSelect('Действие','status',$labels);
    endform('Применить');
}
}?></section><?php endforeach;?>
