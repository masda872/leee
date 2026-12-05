<h2>Поставки</h2>
<?php
$suppliers=query('SELECT id,name FROM supplier ORDER BY name')->fetchAll();
form('supplier_create');field('Новый поставщик','name');endform('Добавить поставщика');
if($suppliers){
    form('supply_create');formSelect('Поставщик','supplier',array_column($suppliers,'name','id'));
    field('Номер накладной','reference');endform('Открыть накладную');
}
$documents=query('SELECT d.*,s.name FROM supply d JOIN supplier s ON s.id=d.supplier_id ORDER BY d.id DESC')->fetchAll();
foreach($documents as $d){
    echo '<p><a href="?tab=supplies&amp;document='.$d['id'].'">'.esc($d['name'].' · № '.$d['reference_no']).'</a> · '.($d['received_at']?'Принята':'Черновик')
        .' · <a class="doc-link" href="/document.php?type=supply-invoice&amp;id='.$d['id'].'">Скачать накладную</a>'
        .' · <a class="doc-link" href="/document.php?type=supply-upd&amp;id='.$d['id'].'">Скачать проект УПД</a></p>';
}
$id=filter_input(INPUT_GET,'document',FILTER_VALIDATE_INT);
if(!$id)return;
$doc=query('SELECT d.*,s.name FROM supply d JOIN supplier s ON s.id=d.supplier_id WHERE d.id=?',[$id])->fetch();
if(!$doc)return;
echo '<h3>'.esc($doc['name'].' · Накладная № '.$doc['reference_no']).'</h3>';
echo '<p><a class="doc-link" href="/document.php?type=supply-invoice&amp;id='.$id.'">Скачать накладную</a> · <a class="doc-link" href="/document.php?type=supply-upd&amp;id='.$id.'">Скачать проект УПД</a></p>';
if(!$doc['received_at']){
    form('supply_line',['id'=>$id]);hidden('id',$id);
    $options=[];
    foreach(query('SELECT o.id,o.sku,o.label,p.brand,p.name FROM catalog_offer o JOIN perfume p ON p.id=o.perfume_id ORDER BY p.brand,p.name,o.id') as $v) {
        $options[$v['id']]=$v['brand'].' · '.$v['name'].' · '.$v['label'].' · '.$v['sku'];
    }
    formSelect('Вариант','offer',$options);
    field('Количество по накладной','quantity',1,'number');
    field('Закупочная цена за единицу, ₽','cost');endform('Добавить или обновить позицию');
}
$lines=query('SELECT l.*,p.name,o.label,o.sku,o.stock_qty,o.reserved_qty FROM supply_line l JOIN catalog_offer o ON o.id=l.offer_id JOIN perfume p ON p.id=o.perfume_id WHERE l.supply_id=? ORDER BY l.offer_id',[$id])->fetchAll();
$total=0;
foreach($lines as $line){
    $total+=$line['quantity']*$line['unit_cost'];
    echo '<section><strong>'.esc($line['name'].' · '.$line['label'].' · '.$line['sku']).'</strong><p>'.$line['quantity'].' шт. × '.$line['unit_cost'].' ₽</p><p>Сейчас на складе: '.$line['stock_qty'].' · В резерве: '.$line['reserved_qty'].' · Доступно: '.($line['stock_qty']-$line['reserved_qty']).'</p>';
    if(!$doc['received_at']){form('supply_remove',['id'=>$id,'offer'=>$line['offer_id']]);hidden('id',$id);hidden('offer',$line['offer_id']);endform('Убрать позицию');}echo '</section>';
}
if($lines)echo '<p>Сумма поставки: '.number_format($total,2,',',' ').' ₽</p>';
if($doc['received_at'])echo '<p>Принята '.esc($doc['received_at']).'</p>';
elseif($lines){form('supply_receive',['id'=>$id]);hidden('id',$id);endform('Принять и обновить остатки');}
