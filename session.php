<?php
require_once __DIR__.'/form-feedback.php';
ini_set('session.use_strict_mode','1');
session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off','samesite'=>'Lax']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));
function query(string $sql,array $args=[]): PDOStatement {
    global $db;
    $s=$db->prepare($sql); $s->execute($args); return $s;
}
function token(): string { return '<input type="hidden" name="csrf" value="'.$_SESSION['csrf'].'">'; }
$me=isset($_SESSION['uid']) ? query('SELECT id,email,name,phone,role FROM member WHERE id=? AND active=1',[$_SESSION['uid']])->fetch(PDO::FETCH_ASSOC) : null;
function esc($s): string {return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function post(string $key,int $max=255,bool $required=true): string {
    $raw=$_POST[$key]??'';
    $value=is_string($raw)?trim($raw):'';
    if (!is_string($raw) || ($required && $value==='')) throw new FormIssue($key,'Заполните это поле.');
    if (mb_strlen($value)>$max) throw new FormIssue($key,'Максимальная длина — '.$max.' симв.');
    return $value;
}
function number(string $key,int $min=1,int $max=2147483647): int {
    $value=filter_var($_POST[$key]??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>$min,'max_range'=>$max]]);
    if($value===false) throw new FormIssue($key,'Введите целое число от '.$min.' до '.$max.'.');
    return $value;
}
function go(string $url): never {header('Location: '.$url,true,303);exit;}
function phone(): string {
    $value=post('phone',32);
    if(!preg_match('/^[+\d ()-]+$/',$value)||!preg_match('/^\d{7,15}$/',preg_replace('/\D/','',$value)))throw new FormIssue('phone','Введите номер телефона из 7–15 цифр. Можно использовать +, пробелы, скобки и дефисы.');
    return $value;
}
