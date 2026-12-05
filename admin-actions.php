<?php
switch($act){
case 'supplier_create': case 'supply_create': case 'supply_receive': case 'supply_line': case 'supply_remove':
    require __DIR__.'/supply-actions.php';break;
case 'user':
    $memberId=number('id');
    $enabled=number('enabled',0,1);
    if (!query("SELECT id FROM member WHERE id=? AND role='customer'",[$memberId])->fetchColumn()) {
        throw new DomainException('Управлять можно только существующей учётной записью покупателя.');
    }
    query("UPDATE member SET active=? WHERE id=? AND role='customer'",[$enabled,$memberId]);break;
case 'moderate':
    $status=post('status');if(!in_array($status,['published','rejected'],true))throw new FormIssue('status','Выберите, опубликовать отзыв или отклонить.');
    $reviewId=number('id');
    if (!query("UPDATE review SET status=? WHERE id=? AND status='pending'",[$status,$reviewId])->rowCount()) {
        throw new DomainException('Этот отзыв уже обработан или отсутствует.');
    }
    break;
case 'state':
    $db->beginTransaction();
    $id=number('id');$order=query('SELECT * FROM shop_order WHERE id=? FOR UPDATE',[$id])->fetch();
    $to=post('status');
    if(!$order)throw new DomainException('Заказ не найден.');
    if($to==='paid'){
        if($order['status']==='cancelled')throw new DomainException('Заказ отменён.');
        query('UPDATE shop_order SET paid=1 WHERE id=?',[$id]);
    }elseif($order['status']!==$to){
        $allowed=['new'=>['confirmed','cancelled'],'confirmed'=>['shipped','cancelled'],'shipped'=>['completed']];
        if(!in_array($to,$allowed[$order['status']]??[],true))throw new FormIssue('status','Для текущего статуса заказа это действие недоступно.');
        if(in_array($to,['shipped','cancelled']))foreach(query('SELECT * FROM order_line WHERE order_id=? ORDER BY offer_id',[$id]) as $line){
            query('UPDATE catalog_offer SET reserved_qty=reserved_qty-?,stock_qty=stock_qty-? WHERE id=?',[$line['qty'],$to==='shipped'?$line['qty']:0,$line['offer_id']]);
        }
        query('UPDATE shop_order SET status=? WHERE id=?',[$to,$id]);
    }
    $db->commit();
    require_once __DIR__.'/order-period.php';
    try { [,,$filters]=orderFilter($_GET,true);$next='/account.php?'.http_build_query(['tab'=>'sales']+$filters); } catch(DomainException $e) { $next='/account.php?tab=sales'; }
    break;
case 'brand':
    $name=post('name',100);$old=post('old',100,false);$db->beginTransaction();
    if($old==='')query('INSERT INTO shop_brand VALUES (?)',[$name]);
    else{
        if(query('SELECT name FROM shop_brand WHERE name=?',[$old])->fetchColumn()===false)throw new FormIssue('old','Выберите существующий бренд.');
        query('UPDATE shop_brand SET name=? WHERE name=?',[$name,$old]);
    }
    $db->commit();break;
case 'category':
    $code=post('code',60);
    if(!preg_match('/^[a-z0-9_-]+$/',$code))throw new FormIssue('code','Используйте строчные латинские буквы, цифры, дефис или подчёркивание.');
    $title=post('title',100);
    if(isset($_POST['rename'])){
        if(query('SELECT code FROM shop_category WHERE code=?',[$code])->fetchColumn()===false)throw new FormIssue('code','Такая категория отсутствует.');
        query('UPDATE shop_category SET title=? WHERE code=?',[$title,$code]);
    }else{
        if(query('SELECT code FROM shop_category WHERE code=?',[$code])->fetchColumn()!==false)throw new FormIssue('code','Категория с таким кодом уже есть.');
        query('INSERT INTO shop_category VALUES (?,?)',[$code,$title]);
    }
    break;
case 'offer':
    $id=number('id',0);$product=number('product');
    $price=str_replace(',','.',post('price',13,false));
    $volume=str_replace(',','.',post('volume',9));
    if($price!==''&&!preg_match('/^\d{1,10}(\.\d{1,2})?$/D',$price))
        throw new FormIssue('price','Введите цену от 0 до 9 999 999 999,99 ₽ с не более чем двумя знаками после запятой.');
    if(!preg_match('/^\d{1,6}(\.\d{1,2})?$/D',$volume)||(float)$volume<=0)
        throw new FormIssue('volume','Введите объём от 0,01 до 999 999,99 мл с не более чем двумя знаками после запятой.');
    if(!query('SELECT id FROM perfume WHERE id=?',[$product])->fetchColumn())
        throw new DomainException('Аромат для этого варианта отсутствует.');
    $values=[post('label',220),post('sku',40),$volume,post('format',80),post('concentration',80),
        $price===''?null:$price,number('stock',0,4294967295)];
    if($id){
        $db->beginTransaction();
        $row=query('SELECT stock_qty,reserved_qty FROM catalog_offer WHERE id=? AND perfume_id=? FOR UPDATE',[$id,$product])->fetch();
        if($row && (int)$row['stock_qty']!==number('original_stock',0,4294967295))throw new FormIssue('stock','Остаток изменился. Показано текущее количество. Проверьте его перед сохранением.',false);
        if(!$row)throw new DomainException('Этот вариант отсутствует у выбранного аромата.');
        if($values[6]<$row['reserved_qty'])throw new FormIssue('stock','Остаток не может быть ниже резерва.');
        query('UPDATE catalog_offer SET label=?,sku=?,volume_ml=?,format_name=?,concentration=?,price=?,stock_qty=? WHERE id=?',[...$values,$id]);$db->commit();
    }else query('INSERT INTO catalog_offer(label,sku,volume_ml,format_name,concentration,price,stock_qty,perfume_id) VALUES (?,?,?,?,?,?,?,?)',[...$values,$product]);
    $next='/account.php?tab=catalog&edit='.$product;break;
case 'product':
    $id=number('id',0);$name=post('name',120);$brand=post('brand',100);
    if(!query('SELECT name FROM shop_brand WHERE name=?',[$brand])->fetch())throw new FormIssue('brand','Выберите существующий бренд.');
    $tiers=[];foreach(['Верхние ноты','Ноты сердца','Базовые ноты'] as $i=>$layer)$tiers[$layer]=array_values(array_filter(array_map('trim',explode(',',post('tier'.$i,500,false)))));
    $cats=array_values(array_intersect(query('SELECT code FROM shop_category')->fetchAll(PDO::FETCH_COLUMN),(array)($_POST['categories']??[])));
    $db->beginTransaction();
    $values=[$name,$brand,post('family',80,false),post('description',8000),json_encode($tiers,JSON_UNESCAPED_UNICODE),mb_substr(implode(' · ',array_merge(...array_values($tiers))),0,255)];
    $active=isset($_POST['active'])?1:0;
    if($active && (!$id||!query('SELECT id FROM catalog_offer WHERE perfume_id=?',[$id])->fetch()))throw new FormIssue('active','Сначала сохраните черновик и добавьте вариант.');
    if(!$id){
        query("INSERT INTO perfume(name,brand,family,description,pyramid,notes,image,active) VALUES (?,?,?,?,?,?,'',0)",$values);
        $id=(int)$db->lastInsertId();
    }else{
        query('UPDATE perfume SET name=?,brand=?,family=?,description=?,pyramid=?,notes=?,active=? WHERE id=?',[...$values,$active,$id]);
    }
    $categoryJson=json_encode($cats);
    query('INSERT INTO catalog_entry(perfume_id,source_url,categories) VALUES (?,?,?) ON DUPLICATE KEY UPDATE categories=?',
        [$id,'local:'.$id,$categoryJson,$categoryJson]);
    require_once __DIR__.'/catalog-attributes.php';
    saveCatalogAttributes($id,$cats,$tiers);
    if(($_FILES['photo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
        $file=$_FILES['photo'];
        if($file['error']!==UPLOAD_ERR_OK||$file['size']>5242880)throw new FormIssue('photo','Изображение должно быть до 5 МБ.');
        $info=@getimagesize($file['tmp_name']);
        if(!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP])||$info[0]*$info[1]>16000000)throw new FormIssue('photo','Выберите JPEG, PNG или WebP до 16 Мп.');
        $im=@imagecreatefromstring(file_get_contents($file['tmp_name']));if(!$im)throw new FormIssue('photo','Изображение повреждено.');
        ob_start();imagepng($im);$bytes=ob_get_clean();if(strlen($bytes)>10000000)throw new FormIssue('photo','Уменьшите изображение.');
        query("INSERT INTO perfume_photo VALUES (?,'image/png',?) ON DUPLICATE KEY UPDATE mime='image/png',content=?",[$id,$bytes,$bytes]);
    }
    if($active&&!query('SELECT perfume_id FROM perfume_photo WHERE perfume_id=?',[$id])->fetch())throw new FormIssue('photo','Перед публикацией добавьте фотографию.');
    $db->commit();$next='/account.php?tab=catalog&edit='.$id;break;
default:throw new DomainException('Действие не найдено.');
}
