<?php
if (PHP_SAPI!=='cli') exit(1);
$email = mb_strtolower(trim($argv[1]??''));
$password = rtrim((string)fgets(STDIN),"\r\n");
if (!filter_var($email,FILTER_VALIDATE_EMAIL) || mb_strlen($password)<10 || strlen($password)>72) {
    fwrite(STDERR,"Укажите корректный email и передайте пароль по stdin. Минимум 10 символов, максимум 72 байта.\n");
    exit(1);
}
$db=new PDO(...require dirname(__DIR__).'/config.php');
$query=$db->prepare("INSERT INTO member(email,name,password_hash,role) VALUES (?,'Администратор',?,'admin')");
try {
    $query->execute([$email,password_hash($password,PASSWORD_DEFAULT)]);
    echo "Администратор создан.\n";
} catch (PDOException $error) {
    fwrite(STDERR,"Не удалось создать администратора. Проверьте подключение и уникальность email.\n");
    exit(1);
}
