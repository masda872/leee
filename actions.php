<?php
$act=post('action');
$next='/account.php?tab='.urlencode($tab);
if(in_array($act,['login','register'],true)){
    $email=mb_strtolower(post('email',254));
    $password=is_string($_POST['password']??null)?$_POST['password']:'';
    if(!filter_var($email,FILTER_VALIDATE_EMAIL))throw new FormIssue('email','Введите корректный адрес электронной почты.');
    if($password==='')throw new FormIssue('password','Введите пароль.');
    if($act==='register'){
        if(mb_strlen($password)<10 || strlen($password)>72)throw new FormIssue('password','Введите пароль от 10 символов и не длиннее 72 байт.');
        try{query('INSERT INTO member(email,name,password_hash) VALUES (?,?,?)',[$email,post('name',100),password_hash($password,PASSWORD_DEFAULT)]);}
        catch(PDOException $e){if($e->getCode()==='23000')throw new FormIssue('email','Этот адрес уже зарегистрирован.');throw $e;}
        $uid=$db->lastInsertId();
    }else{
        $key=hash('sha256',$email.'|'.$_SERVER['REMOTE_ADDR']);
        $db->beginTransaction();
        query('INSERT IGNORE INTO login_attempt VALUES (?,0,NOW())',[$key]);
        $attempt=query('SELECT failures,since > NOW()-INTERVAL 15 MINUTE AS recent FROM login_attempt WHERE k=? FOR UPDATE',[$key])->fetch();
        if($attempt['recent'] && $attempt['failures']>=5)throw new DomainException('Повторите вход через 15 минут.');
        $user=query('SELECT * FROM member WHERE email=? AND active=1',[$email])->fetch();
        if(!$user || !password_verify($password,$user['password_hash'])){
            query('UPDATE login_attempt SET failures=?,since=NOW() WHERE k=?',[($attempt['recent']?$attempt['failures']:0)+1,$key]);
            $db->commit();throw new DomainException('Проверьте адрес почты и пароль.');
        }
        query('DELETE FROM login_attempt WHERE k=?',[$key]);$db->commit();$uid=$user['id'];
    }
    require_once __DIR__.'/cart-functions.php';
    $adjusted=mergeCart($uid);
    session_regenerate_id(true);$_SESSION=['uid'=>$uid,'csrf'=>bin2hex(random_bytes(32))];
    if($adjusted)$_SESSION['notice']='Количество в корзине скорректировано по наличию.';
    go(($_GET['return']??'')==='cart'?'/cart.php':'/account.php');
}
if(!$me)throw new DomainException('Войдите в аккаунт.');
$uid=$me['id'];
switch($act){
case 'logout':
    $_SESSION=[];session_destroy();go('/');
case 'avatar': require __DIR__.'/avatar.php'; break;
case 'avatar_remove': query('DELETE FROM member_avatar WHERE member_id=?',[$uid]);break;
case 'profile':
    query('UPDATE member SET name=?,phone=? WHERE id=?',[post('name',100),post('phone',32,false)===''?'':phone(),$uid]);break;
case 'favorite':
    $id=number('product');
    if(post('mode')==='remove')query('DELETE FROM favorite WHERE member_id=? AND perfume_id=?',[$uid,$id]);
    else query('INSERT IGNORE INTO favorite SELECT ?,id FROM perfume WHERE id=? AND active=1',[$uid,$id]);
    $next=match($_POST['return_to']??''){
        'collection'=>'/#aroma-'.$id,
        'detail'=>'/?aroma='.$id,
        default=>'/account.php?tab=favorites'
    };break;
case 'review':
    $postedRating=$_POST['rating']??null;
    $rating=filter_var($postedRating,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>5]]);
    if($rating===false)throw new FormIssue('rating','Выберите оценку от 1 до 5.');
    $body=post('body',2000);
    if(mb_strlen($body)<10)throw new FormIssue('body','Напишите отзыв длиной от 10 до 2000 символов.');
    if(!query('SELECT id FROM perfume WHERE id=? AND active=1',[number('product')])->fetchColumn())throw new DomainException('Аромат недоступен.');
    query("INSERT INTO review(member_id,perfume_id,rating,body) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE rating=?,body=?,status='pending'",[$uid,number('product'),$rating,$body,$rating,$body]);
    $next='/account.php?tab=reviews';break;

default:
    if(!$admin)throw new DomainException('Доступ ограничен.');
    require __DIR__.'/admin-actions.php';
}
$_SESSION['notice']='Изменения сохранены.';go($next);
