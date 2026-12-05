<?php
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/session.php';

$type=is_string($_GET['type']??null) ? $_GET['type'] : '';
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$me || !$id || $id<1){
    http_response_code(404);
    exit;
}
$isAdmin=$me['role']==='admin';
$upd=$type!=='supply-invoice';
$shipping='0.00';
if($type==='order-upd'){
    $args=$isAdmin?[$id]:[$id,$me['id']];
    $row=query('SELECT * FROM shop_order WHERE id=?'.($isAdmin?'':' AND member_id=?'),$args)->fetch();
    if(!$row){http_response_code(404);exit;}
    $shipping=$row['delivery'];
    $lines=query('SELECT title,sku,qty,price,qty*price AS line_total,
                        SUM(qty*price) OVER ()+CAST(? AS DECIMAL(12,2)) AS total
                 FROM order_line WHERE order_id=? ORDER BY offer_id',[$shipping,$id])->fetchAll();
    $reference='Заказ № '.$row['id'];
    $date=$row['created'];
    $number='УПД-З-'.$id;
    $from='MyScent';
    $to=$row['name'];
    $states=['new'=>'Новый','confirmed'=>'Подтверждён','shipped'=>'Отгружен','completed'=>'Завершён','cancelled'=>'Отменён'];
    $extra=['Адрес получения'=>$row['address'],'Способ получения'=>$row['method'],'Статус заказа'=>$states[$row['status']]];
}else{
    if(!$isAdmin || !in_array($type,['supply-invoice','supply-upd'],true)){
        http_response_code(404);
        exit;
    }
    $row=query('SELECT d.*,s.name AS supplier_name FROM supply d JOIN supplier s ON s.id=d.supplier_id WHERE d.id=?',[$id])->fetch();
    if(!$row){http_response_code(404);exit;}
    $lines=query("SELECT COALESCE(l.document_title,CONCAT(p.brand,' · ',p.name,' · ',o.label)) AS title,
                         COALESCE(l.document_sku,o.sku) AS sku,l.quantity AS qty,l.unit_cost AS price,
                         l.quantity*l.unit_cost AS line_total,SUM(l.quantity*l.unit_cost) OVER () AS total
                  FROM supply_line l JOIN catalog_offer o ON o.id=l.offer_id JOIN perfume p ON p.id=o.perfume_id
                  WHERE l.supply_id=? ORDER BY l.offer_id",[$id])->fetchAll();
    $reference='Накладная № '.$row['reference_no'];
    $date=$row['created_at'];
    $number=($upd?'УПД-П-':'НАК-П-').$id;
    $from=$row['supplier_name'];
    $to='MyScent';
    $extra=['Приёмка'=>$row['received_at']??'Ожидает приёмки'];
}
$title=$upd?'Универсальный передаточный документ (УПД)':'Накладная поставки';
function printedMoney(string $decimal): string {
    [$whole,$fraction]=array_pad(explode('.',$decimal,2),2,'');
    return preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/',' ',$whole).','.str_pad($fraction,2,'0');
}
$total=$lines[0]['total']??$shipping;
header('Content-Type: text/html; charset=utf-8');
header('Content-Disposition: attachment; filename="myscent-'.$type.'-'.$id.'.html"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
?>
<!doctype html>
<html lang="ru"><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src 'none'; style-src 'unsafe-inline'"><title><?=esc($title.' · '.$reference)?></title>
<style>
@page{size:A4;margin:16mm}body{font:15px/1.5 system-ui,sans-serif;color:#211d19;margin:32px auto;padding:0 12px;max-width:880px}
h1{font-size:23px;margin:0}dl{display:grid;grid-template-columns:160px 1fr;gap:4px 12px}dt{font-weight:bold}dd{margin:0}
table{width:100%;border-collapse:collapse;font-size:13px}th,td{border:1px solid #b1a99c;padding:7px;text-align:left}th{background:#f3efe9}td.amount{text-align:right;white-space:nowrap}
tr{break-inside:avoid}thead{display:table-header-group}.sign{display:flex;justify-content:space-between;gap:24px;margin-top:3em}.note{font-size:13px;color:#62584b}
</style></head><body>
<h1><?=esc($title)?></h1>
<p class="note"><?=$upd?'Проект УПД · реквизиты сторон и подписи подлежат заполнению':'Накладная по данным складского учёта MyScent'?></p>
<dl>
<dt>Номер документа</dt><dd><?=esc($number)?></dd>
<dt>Основание</dt><dd><?=esc($reference)?></dd>
<dt>Дата записи</dt><dd><?=esc($date)?></dd>
<dt>Передающая сторона</dt><dd><?=esc($from)?></dd>
<dt>Принимающая сторона</dt><dd><?=esc($to)?></dd>
<?php foreach($extra as $label=>$value): ?><dt><?=esc($label)?></dt><dd><?=esc($value)?></dd><?php endforeach; ?>
</dl>
<table><thead><tr><th>№</th><th>Наименование</th><th>Артикул</th><th>Кол-во, шт.</th><th>Цена, ₽</th><th>Сумма, ₽</th></tr></thead><tbody>
<?php foreach($lines as $index=>$line): ?>
<tr><td><?=$index+1?></td><td><?=esc($line['title'])?></td><td><?=esc($line['sku'])?></td><td class="amount"><?=$line['qty']?></td><td class="amount"><?=printedMoney($line['price'])?></td><td class="amount"><?=printedMoney($line['line_total'])?></td></tr>
<?php endforeach; ?>
<?php if(!$lines): ?><tr><td colspan="6">Позиции ещё не добавлены.</td></tr><?php endif; ?>
<?php if($shipping!=='0.00'): ?><tr><th colspan="5">Доставка</th><td class="amount"><?=printedMoney($shipping)?></td></tr><?php endif; ?>
</tbody><tfoot><tr><th colspan="5">Итого, ₽</th><td class="amount"><?=printedMoney($total)?></td></tr></tfoot></table>
<p class="sign"><span>Передал __________________</span><span>Принял __________________</span></p>
</body></html>
