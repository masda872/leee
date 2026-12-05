<?php
function guestCart(): array {
    $raw=$_COOKIE['myscent_cart']??'';
    $data=is_string($raw)?json_decode($raw,true):null;
    $items=[];
    foreach(array_slice(is_array($data)?$data:[],0,80,true) as $id=>$qty){
        if(is_int($id) && $id>0 && is_int($qty) && $qty>0 && $qty<=9999)$items[$id]=$qty;
    }
    return $items;
}
function saveGuestCart(array $items): void {
    $data=json_encode((object)$items);
    setcookie('myscent_cart',$data,['expires'=>time()+2592000,'path'=>'/','httponly'=>true,'samesite'=>'Lax','secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off']);
    $_COOKIE['myscent_cart']=$data;
}
function cartItems($uid): array {
    return $uid?query('SELECT offer_id,qty FROM cart_line WHERE member_id=? ORDER BY offer_id',[$uid])->fetchAll(PDO::FETCH_KEY_PAIR):guestCart();
}
function cartRows(array $items,bool $lock=false): array {
    if(!$items)return [];
    $marks=implode(',',array_fill(0,count($items),'?'));
    $rows=query("SELECT o.id,o.label,o.sku,o.price,o.stock_qty-o.reserved_qty AS available,p.id AS product,p.name,p.brand,p.active FROM catalog_offer o JOIN perfume p ON p.id=o.perfume_id WHERE o.id IN ($marks) ORDER BY o.id".($lock?' FOR UPDATE':''),array_keys($items))->fetchAll(PDO::FETCH_ASSOC);
    foreach($rows as &$row)$row['qty']=(int)$items[$row['id']];
    return $rows;
}
function storeQty($uid,int $id,int $qty): void {
    if($uid){
        if($qty){
            query('INSERT IGNORE INTO shopping_cart VALUES (?)',[$uid]);
            query('INSERT INTO cart_line VALUES (?,?,?) ON DUPLICATE KEY UPDATE qty=?',[$uid,$id,$qty,$qty]);
        }
        else query('DELETE FROM cart_line WHERE member_id=? AND offer_id=?',[$uid,$id]);
    }else{
        $items=guestCart();
        if($qty)$items[$id]=$qty;else unset($items[$id]);
        if(count($items)>80)throw new DomainException('В гостевой корзине помещается до 80 вариантов.');
        saveGuestCart($items);
    }
}
function lockCart($uid): void {
    global $db;
    $db->beginTransaction();
    query('SELECT id FROM member WHERE id=? FOR UPDATE',[$uid]);
}
function mergeCart($uid): bool {
    global $db;
    $guest=guestCart();
    if(!$guest)return false;
    lockCart($uid);
    $existing=cartItems($uid);$adjusted=false;
    foreach(cartRows($guest,true) as $r){
        $wanted=$r['qty']+($existing[$r['id']]??0);
        $qty=$r['active'] && $r['price']!==null?min($wanted,(int)$r['available'],9999):0;
        $adjusted=$adjusted||$wanted!=$qty;
        storeQty($uid,$r['id'],$qty);
    }
    $db->commit();saveGuestCart([]);return $adjusted;
}
function cartSignature(array $rows): string {
    return hash('sha256',json_encode(array_map(fn($r)=>[$r['id'],$r['qty'],$r['price']],$rows)));
}
function cartMoney($n): string {return rtrim(rtrim(number_format($n,2,',',' '),'0'),',').' ₽';}
