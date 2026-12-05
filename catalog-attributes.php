<?php
const NOTE_TIERS = ['Верхние ноты','Ноты сердца','Базовые ноты'];

function catalogAttributes(?int $product=null): array {
    $where=$product===null?'':' WHERE perfume_id=?';
    $args=$product===null?[]:[$product];
    $categories=[];
    foreach(query('SELECT perfume_id,category_code FROM perfume_category'.$where,$args) as $row){
        $categories[$row['perfume_id']][]=$row['category_code'];
    }
    $pyramids=[];
    foreach(query('SELECT perfume_id,tier,name FROM perfume_note JOIN shop_note ON id=note_id'.$where.' ORDER BY perfume_id,tier,position',$args) as $row){
        $pyramids[$row['perfume_id']][NOTE_TIERS[$row['tier']]][]=$row['name'];
    }
    return [$categories,$pyramids];
}

function saveCatalogAttributes(int $id,array $categories,array $tiers): void {
    query('DELETE FROM perfume_category WHERE perfume_id=?',[$id]);
    foreach($categories as $code)query('INSERT INTO perfume_category VALUES (?,?)',[$id,$code]);
    query('DELETE FROM perfume_note WHERE perfume_id=?',[$id]);
    foreach(NOTE_TIERS as $tier=>$label){
        foreach($tiers[$label] as $position=>$name){
            query('INSERT INTO shop_note(name) VALUES (?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)',[$name]);
            global $db;
            query('INSERT INTO perfume_note VALUES (?,?,?,?)',[$id,$tier,$position+1,$db->lastInsertId()]);
        }
    }
}
