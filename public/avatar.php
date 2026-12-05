<?php
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/session.php';
header('Cache-Control: private, no-store');
$id=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT);
if(!$me || (isset($_GET['id']) && (!$id || ($me['role']!=='admin' && $id!==(int)$me['id'])))){
    http_response_code(404);
    exit;
}
$image=query('SELECT image_data FROM member_avatar WHERE member_id=?',[$id??$me['id']])->fetchColumn();
if(!$image){http_response_code(404);exit;}
header('Content-Type: image/jpeg');
echo $image;
