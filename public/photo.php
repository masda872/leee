<?php
require dirname(__DIR__).'/bootstrap.php';
$s=$db->prepare('SELECT mime,content FROM perfume_photo WHERE perfume_id=?');
$s->execute([filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: 0]);
if (!$row=$s->fetch(PDO::FETCH_ASSOC)) { http_response_code(404); exit; }
header('Content-Type: '.$row['mime']);
header('cache-control: public, max-age=300');
echo $row['content'];
