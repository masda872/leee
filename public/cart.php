<?php
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/session.php';
require dirname(__DIR__).'/cart-functions.php';
require dirname(__DIR__).'/delivery.php';
$uid=$me['id']??null;$error='';
$checkoutFeedback=new FormFeedback();
$qtyFeedback=new FormFeedback();
$json=($_SERVER['HTTP_X_CART_VIEW']??'')==='count';
$partial=($_SERVER['HTTP_X_CART_VIEW']??'')==='dialog';
if($_SERVER['REQUEST_METHOD']==='POST'){
 try{
    if(!hash_equals($_SESSION['csrf'],post('csrf',64)))throw new DomainException('Обновите страницу.');
    $act=post('action');
    if($uid)lockCart($uid);
    if($act==='checkout'){
        if(!$uid)throw new DomainException('Для оформления войдите в аккаунт.');
        $key=post('request_key',32);
        if(!preg_match('/^[0-9a-f]{32}$/',$key))throw new DomainException('Обновите страницу.');
        if(!query('SELECT id FROM shop_order WHERE member_id=? AND request_key=?',[$uid,$key])->fetchColumn()){
            $rows=cartRows(cartItems($uid),true);
            if(!$rows||!hash_equals(cartSignature($rows),post('snapshot',64)))throw new DomainException('Корзина или цены изменились. Проверьте итог перед подтверждением.');
            $sum=0;
            foreach($rows as $r){
                if(!$r['active']||$r['price']===null||$r['qty']>$r['available'])throw new DomainException('Изменилось наличие: '.$r['name'].'. Проверьте количество.');
                $sum+=(int)round($r['price']*100)*$r['qty'];
            }
            $method=post('method');
            try { $delivery=deliveryQuote($method,$sum)/100; }
            catch(DomainException $e) { throw new FormIssue('method',$e->getMessage()); }
            $phone=post('phone',15,false);
            if(!preg_match('/^[0-9]{7,15}$/D',$phone))throw new FormIssue('phone','Введите телефон из 7–15 цифр.');
            $address=post('address',400,false);
            if($address==='')throw new FormIssue('address','Укажите адрес получения.');
            query('INSERT INTO shop_order(member_id,request_key,name,phone,address,method,delivery) VALUES (?,?,?,?,?,?,?)',[$uid,$key,post('name',100),$phone,$address,$method,$delivery]);
            $order=$db->lastInsertId();
            foreach($rows as $r){
                query('INSERT INTO order_line VALUES (?,?,?,?,?,?)',[$order,$r['id'],$r['brand'].' '.$r['name'].' · '.$r['label'],$r['sku'],$r['price'],$r['qty']]);
                query('UPDATE catalog_offer SET reserved_qty=reserved_qty+? WHERE id=?',[$r['qty'],$r['id']]);
            }
            query('DELETE FROM cart_line WHERE member_id=?',[$uid]);
        }
        $db->commit();$_SESSION['notice']='Заказ оформлен.';go('/account.php?tab=orders');
    }
    $id=number('offer');$items=cartItems($uid);
    $qty=match($act){'add'=>($items[$id]??0)+1,'set'=>number('qty',1,9999),'remove'=>0,default=>throw new DomainException('Действие недоступно.')};
    if($qty){
        $r=cartRows([$id=>$qty])[0]??null;
        if(!$r||!$r['active']||$r['price']===null||$qty>$r['available']||$qty>9999){
            $message='Столько флаконов сейчас недоступно.';
            if($act==='set')throw new FormIssue('qty',$message);
            throw new DomainException($message);
        }
    }
    storeQty($uid,$id,$qty);if($uid)$db->commit();
    if(!$partial && !$json)go('/cart.php');
 }catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    $error=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить корзину. Повторите попытку.';
    if (($act??'')==='checkout') {
        $checkoutFeedback=new FormFeedback($e instanceof FormIssue?$e:null,$_POST);
        if (!$partial && !$json && $e instanceof FormIssue) $error='';
    } elseif (($act??'')==='set' && $e instanceof FormIssue && $e->field==='qty' && isset($id)) {
        $qtyFeedback=new FormFeedback($e,$_POST);
        if (!$partial && !$json && isset($items[$id])) $error='';
    }
    if(!$e instanceof DomainException)logTechnicalError($e,'cart/'.($act??'request'));
    if($partial || $json)http_response_code(422);
 }
}
$rows=cartRows(cartItems($uid));$total=0;$count=0;
foreach($rows as $r){$total+=$r['qty']*(float)$r['price'];$count+=$r['qty'];}
$subtotalCents=(int)round($total*100);
$deliveryTotal=$subtotalCents>=COURIER_MIN?cartMoney($total+deliveryQuote(MOSCOW_COURIER,$subtotalCents)/100):null;
if($json){
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['count'=>$count,'error'=>$error,'snapshot'=>cartSignature($rows),'total'=>cartMoney($total),'delivery_total'=>$deliveryTotal,'lines'=>array_column(array_map(fn($r)=>['id'=>$r['id'],'qty'=>$r['qty'],'sum'=>$r['price']===null?'Цена уточняется':cartMoney($r['qty']*$r['price'])],$rows),null,'id')],JSON_UNESCAPED_UNICODE);
    exit;
}
if(!$partial):?>
<!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Корзина · MyScent</title><link rel="stylesheet" href="/style.css"><header><a class="mark" href="/">MyScent</a><nav><a href="/#collection">Коллекция</a><?php require dirname(__DIR__).'/header-cart.php'; ?><?php require dirname(__DIR__).'/header-avatar.php'; ?></nav></header><main class="cabinet">
<?php endif;?>
<h1 data-count="<?=$count?>"><?=$partial&&!$error?'Добавлено в корзину':'Корзина'?></h1>
<?php if($error):?><p role="alert"><?=esc($error)?></p><?php endif;
if(!$rows):?><p>Корзина пока пуста.</p><?php endif;
foreach($rows as $r):$lineFeedback=$qtyFeedback->matches('set',['offer'=>$r['id']])?$qtyFeedback:new FormFeedback();?>
<section class="cart-line" data-offer="<?=$r['id']?>"><img width="60" height="72" alt="" src="/photo.php?v=2&amp;id=<?=$r['product']?>"><div><a href="/?aroma=<?=$r['product']?>"><?=esc($r['brand'].' · '.$r['name'])?></a><p><?=esc($r['label'])?> · <span data-line-qty><?=$r['qty']?></span> шт. · <span data-line-sum><?=$r['price']===null?'Цена уточняется':cartMoney($r['qty']*$r['price'])?></span></p><?php if(!$r['active']||$r['qty']>$r['available']):?><p>Доступно: <?=$r['active']?$r['available']:0?> шт.</p><?php endif;?>
<?php if(!$partial):?><form method="post" action="/cart.php"><?=token()?><input type="hidden" name="offer" value="<?=$r['id']?>"><label>Количество<input class="cart-quantity" type="text" inputmode="numeric" pattern="[1-9][0-9]{0,3}" maxlength="4" name="qty" required value="<?=esc($lineFeedback->value('qty',$r['qty']))?>"<?=$lineFeedback->attributes('qty','cart')?>><?=$lineFeedback->message('qty','cart')?></label><span class="cart-status" role="status"></span><button name="action" value="remove" formnovalidate>Убрать</button></form><?php endif;?></div></section>
<?php endforeach;if($rows):?><p><strong>Товары на <span id="cart-total"><?=cartMoney($total)?></span></strong></p><?php endif;
if($partial):?><a class="cta" href="/cart.php">Перейти в корзину →</a>
<?php else: if($rows && !$me):?><a class="cta" href="/account.php?return=cart">Войти и оформить заказ</a>
<?php elseif($rows):?><h2>Оформление заказа</h2><form method="post" id="checkout"><?=token()?><input type="hidden" name="action" value="checkout"><input type="hidden" name="request_key" value="<?=bin2hex(random_bytes(16))?>"><input type="hidden" name="snapshot" value="<?=cartSignature($rows)?>">
<label>Получатель<input name="name" required maxlength="100" value="<?=esc($checkoutFeedback->value('name',$me['name']))?>"<?=$checkoutFeedback->attributes('name','checkout')?>><?=$checkoutFeedback->message('name','checkout')?></label>
<label>Телефон<input name="phone" type="tel" inputmode="numeric" pattern="[0-9]{7,15}" maxlength="15" autocomplete="tel" required value="<?=esc($checkoutFeedback->value('phone',preg_replace('/[^0-9]/','',$me['phone'])))?>"<?=$checkoutFeedback->attributes('phone','checkout')?>><?=$checkoutFeedback->message('phone','checkout')?></label>
<label>Способ получения<select name="method"<?=$checkoutFeedback->attributes('method','checkout')?>><option><?=esc(PICKUP)?></option><option <?=$checkoutFeedback->value('method')===MOSCOW_COURIER?'selected':''?>><?=esc(MOSCOW_COURIER)?></option></select><?=$checkoutFeedback->message('method','checkout')?></label>
<label>Адрес получения<input name="address" maxlength="400" required value="<?=esc($checkoutFeedback->value('address'))?>"<?=$checkoutFeedback->attributes('address','checkout')?>><?=$checkoutFeedback->message('address','checkout')?></label>
<?=$checkoutFeedback->remaining()?>
<p>Самовывоз — <span id="pickup-total"><?=cartMoney($total)?></span>. <span id="delivery-total"><?php if($deliveryTotal!==null):?>С доставкой по Москве — <?=esc($deliveryTotal)?>.<?php else:?>Доставка по Москве от <?=cartMoney(COURIER_MIN/100)?>.<?php endif;?></span> Оплата при получении.</p><button>Подтвердить заказ</button></form><?php endif;?><p><a href="/#collection">Продолжить покупки</a></p></main><script src="/cart-quantities.js?v=1" defer></script></html><?php endif;?>
