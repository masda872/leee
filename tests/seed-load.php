<?php
if (PHP_SAPI !== 'cli') exit(2);
$db=new PDO(...require dirname(__DIR__).'/config.php');
if (!preg_match('/^myscent_qa_load_[a-z0-9_]+$/D',$db->query('SELECT DATABASE()')->fetchColumn())) {
    throw new RuntimeException('Use a disposable load-test database.');
}
$password=getenv('MYSCENT_LOAD_PASSWORD');
if (!$password || strlen($password)<10) throw new RuntimeException('Set the synthetic load-test password.');
$db->beginTransaction();
$published=(int)$db->query('SELECT COUNT(*) FROM catalog_entry JOIN perfume ON perfume.id=perfume_id WHERE active=1')->fetchColumn();
$addProduct=$db->prepare("INSERT INTO perfume(name,brand,family,notes,image,description,pyramid) SELECT ?,'QA Нагрузка','Древесные','Кедр','','Синтетическая запись испытаний',JSON_OBJECT() FROM DUAL");
$db->exec("INSERT INTO shop_brand VALUES ('QA Нагрузка')");
$addEntry=$db->prepare("INSERT INTO catalog_entry VALUES (?,?,'[\"new\"]')");
$addCategory=$db->prepare("INSERT INTO perfume_category VALUES (?,'new')");
$addOffer=$db->prepare("INSERT INTO catalog_offer(perfume_id,label,price,sku,volume_ml,format_name,concentration,stock_qty) VALUES (?,?,2000,?,?,'Флакон','Парфюмерная вода',1000000)");
for($i=$published;$i<1000;$i++){
    $addProduct->execute(['QA аромат '.$i]);
    $product=$db->lastInsertId();
    $addEntry->execute([$product,'qa:load:'.$product]);
    $addCategory->execute([$product]);
    for($variant=1;$variant<=3;$variant++){
        $ml=$variant*30;
        $addOffer->execute([$product,$ml.' мл','QA-'.$product.'-'.$variant,$ml]);
    }
}
$variants=(int)$db->query('SELECT COUNT(*) FROM catalog_offer')->fetchColumn();
for($i=$variants;$i<3000;$i++)$addOffer->execute([4,'115 мл','QA-extra-'.$i,115]);
$fixture=$db->query("SELECT o.id,o.sku FROM catalog_offer o JOIN perfume p ON p.id=o.perfume_id WHERE p.brand='QA Нагрузка' ORDER BY o.id LIMIT 1")->fetch();
$user=$db->prepare("INSERT INTO member(email,name,password_hash) VALUES (?, 'Нагрузочный тест', ?)");
$hash=password_hash($password,PASSWORD_DEFAULT);
for($i=0;$i<20;$i++)$user->execute(["load-$i@example.test",$hash]);
$uid=$db->query("SELECT MIN(id) FROM member WHERE email LIKE 'load-%@example.test'")->fetchColumn();
$addOrder=$db->prepare("INSERT INTO shop_order(member_id,request_key,name,phone,address,method,delivery,status,paid) VALUES (?,?,'Тестовое имя','79990000000','Тестовый адрес','Самовывоз',0,'completed',1)");
$addLine=$db->prepare("INSERT INTO order_line VALUES (?,?,?, ?,2000,1)");
for($i=0;$i<5000;$i++){
    $addOrder->execute([$uid,bin2hex(random_bytes(16))]);
    $addLine->execute([$db->lastInsertId(),$fixture['id'],'Синтетический аромат',$fixture['sku']]);
}
$db->commit();
echo $fixture['id'],PHP_EOL;
