<?php
$next='/account.php?tab=supplies';
if ($act==='supplier_create'){
    $name=post('name',150);
    query('INSERT INTO supplier(name) VALUES (?) ON DUPLICATE KEY UPDATE name=name',[$name]);
} elseif ($act==='supply_create'){
    $supplier=number('supplier'); $reference=post('reference',80);
    if(!query('SELECT id FROM supplier WHERE id=?',[$supplier])->fetchColumn())throw new FormIssue('supplier','Выберите существующего поставщика.');
    query('INSERT INTO supply(supplier_id,reference_no) VALUES (?,?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',[$supplier,$reference]);
    $next.='&document='.$db->lastInsertId();
} else {
    $id=number('id');
    $db->beginTransaction();
    $document=query('SELECT id,received_at FROM supply WHERE id=? FOR UPDATE',[$id])->fetch();
    if(!$document)throw new DomainException('Поставка не найдена.');
    if($act==='supply_receive'){
        if(!$document['received_at']){
            $lines=query('SELECT offer_id,quantity FROM supply_line WHERE supply_id=? ORDER BY offer_id',[$id])->fetchAll();
            if(!$lines)throw new DomainException('Добавьте хотя бы одну позицию.');
            foreach($lines as $line){
                $quantity=(int)$line['quantity'];
                $updated=query('UPDATE catalog_offer SET stock_qty=stock_qty+? WHERE id=? AND stock_qty<=?',
                    [$quantity,$line['offer_id'],4294967295-$quantity])->rowCount();
                if(!$updated)throw new DomainException('После приёмки количество по одному варианту превысит допустимый остаток. Уменьшите количество в накладной.');
            }
            query("UPDATE supply_line l
                   JOIN catalog_offer o ON o.id=l.offer_id
                   JOIN perfume p ON p.id=o.perfume_id
                   SET l.document_title=CONCAT(p.brand,' · ',p.name,' · ',o.label),
                       l.document_sku=o.sku
                   WHERE l.supply_id=?",[$id]);
            query('UPDATE supply SET received_at=NOW() WHERE id=?',[$id]);
        }
    }else{
        if($document['received_at'])throw new DomainException('Принятая поставка закрыта для изменений.');
        $offer=number('offer');
        if($act==='supply_remove')query('DELETE FROM supply_line WHERE supply_id=? AND offer_id=?',[$id,$offer]);
        else{
            if(!query('SELECT id FROM catalog_offer WHERE id=?',[$offer])->fetchColumn())throw new FormIssue('offer','Выберите существующий вариант.');
            $qty=number('quantity');$cost=str_replace(',','.',post('cost',13));
            if(!preg_match('/^\d{1,10}(\.\d{1,2})?$/D',$cost))throw new FormIssue('cost','Введите цену от 0 до 9 999 999 999,99 ₽ с не более чем двумя знаками после запятой.');
            query('INSERT INTO supply_line(supply_id,offer_id,quantity,unit_cost) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE quantity=?,unit_cost=?',[$id,$offer,$qty,$cost,$qty,$cost]);
        }
    }
    $db->commit();$next.='&document='.$id;
}
