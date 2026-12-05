<?php
$file=$_FILES['avatar']??[];
if (($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || $file['size']>2*1024*1024) {
    throw new FormIssue('avatar','Выберите изображение размером до 2 МБ.');
}
$info=@getimagesize($file['tmp_name']);
if (!$info || !in_array($info[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP],true) || $info[0]*$info[1]>12000000) {
    throw new FormIssue('avatar','Нужна фотография JPEG, PNG или WebP размером до 12 мегапикселей.');
}
$image=@imagecreatefromstring(file_get_contents($file['tmp_name']));
if (!$image) throw new FormIssue('avatar','Не удалось прочитать изображение.');
$side=min(imagesx($image),imagesy($image));
$thumb=imagecreatetruecolor(256,256);
imagefill($thumb,0,0,imagecolorallocate($thumb,247,244,238));
imagecopyresampled($thumb,$image,0,0,intdiv(imagesx($image)-$side,2),intdiv(imagesy($image)-$side,2),256,256,$side,$side);
ob_start(); imagejpeg($thumb,null,88); $jpeg=ob_get_clean();
query('INSERT INTO member_avatar(member_id,image_data) VALUES (?,?) ON DUPLICATE KEY UPDATE image_data=?',[$uid,$jpeg,$jpeg]);
