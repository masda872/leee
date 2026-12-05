<?php
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/session.php';
require dirname(__DIR__).'/cabinet-media.php';
$admin=$me && $me['role']==='admin';
$tab=is_string($_GET['tab']??null)?$_GET['tab']:'profile';
$tabs=['profile'=>'Профиль','favorites'=>'Избранное','orders'=>'Заказы','reviews'=>'Отзывы'];
$management=['catalog'=>'Каталог','users'=>'Пользователи','moderate'=>'Модерация','sales'=>'Обработка заказов','reports'=>'Отчётность','supplies'=>'Поставки'];
$states=['new'=>'Новый','confirmed'=>'Подтверждён','shipped'=>'Отгружен','completed'=>'Завершён','cancelled'=>'Отменён'];
if(isset($management[$tab]) && !$admin){http_response_code(403);exit('Доступ ограничен');}
$error='';
$feedback = new FormFeedback();
if($_SERVER['REQUEST_METHOD']==='POST'){
 try {
    $requestLimit=ini_parse_quantity(ini_get('post_max_size'));
    if(!$_POST && $requestLimit>0 && (int)($_SERVER['CONTENT_LENGTH']??0)>$requestLimit) {
        throw new DomainException('Размер отправки превышает лимит сервера. Выберите файл меньшего размера.');
    }
    if(!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['csrf'],$_POST['csrf']))throw new DomainException('Обновите страницу и повторите действие.');
    require dirname(__DIR__).'/actions.php';
 }catch(Throwable $e){
    if($db->inTransaction())$db->rollBack();
    if (($act??'')==='review' && $me && $e instanceof FormIssue && in_array($e->field,['rating','body'],true)) {
        $product=filter_var($_POST['product']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        if ($product && query('SELECT id FROM perfume WHERE id=? AND active=1',[$product])->fetchColumn()) {
            $_SESSION['review_form']=[
                'product'=>$product, 'field'=>$e->field, 'message'=>$e->getMessage(),
                'rating'=>is_string($_POST['rating']??null)?mb_substr($_POST['rating'],0,12):'',
                'body'=>is_string($_POST['body']??null)?mb_substr($_POST['body'],0,2000):''
            ];
            go('/?aroma='.$product.'#review-form');
        }
    }
    if ($e instanceof PDOException && (int)($e->errorInfo[1]??0)===1062) {
        $e=match($act??''){
            'brand'=>new FormIssue('name','Бренд с таким названием уже существует.'),
            'category'=>new FormIssue('code','Категория с таким кодом уже существует.'),
            'offer'=>new FormIssue('sku','Этот артикул уже используется. Введите уникальный артикул.'),
            default=>$e
        };
    }
    $values=isset($act)?array_diff_key($_POST,array_flip(['password','csrf'])):[];
    if ($e instanceof FormIssue && !$e->preserveValue) unset($values[$e->field]);
    $feedback=new FormFeedback($e instanceof FormIssue?$e:null,$values);
    if (!($e instanceof FormIssue)) {
        $error=$e instanceof DomainException?$e->getMessage():'Не удалось сохранить изменения. Повторите попытку.';
    }
    if (!($e instanceof DomainException))logTechnicalError($e,'account/'.($act??'request'));
 }
}
function form(string $action, array $identity = []): void {
    global $feedback,$formData;
    $formData=$feedback->matches($action,$identity)?$feedback:new FormFeedback();
    echo '<form method="post" enctype="multipart/form-data">'.token().'<input type="hidden" name="action" value="'.esc($action).'">';
}
function field($label,$name,$value='',$type='text',$required=true,string $extra=''): void {
    global $formData;
    $numeric=$type==='number';
    if($numeric)$type='text';
    if($type==='password'||$type==='file')$value='';
    else $value=$formData->value($name,$value);
    echo '<label>'.esc($label).'<input type="'.esc($type).'"'.($numeric?' inputmode="numeric" pattern="[0-9]+"':'')
        .' name="'.esc($name).'" value="'.esc($value).'"'.($required?' required':'').$extra
        .$formData->attributes($name).'>'.$formData->message($name).'</label>';
}
function formSelect(string $label,string $name,array $options,mixed $selected=null): void {
    global $formData;
    $selected=$formData->value($name,$selected);
    echo '<label>'.esc($label).'<select name="'.esc($name).'"'.$formData->attributes($name).'>';
    foreach($options as $key=>$title) {
        echo '<option value="'.esc($key).'"'.((string)$key===(string)$selected?' selected':'').'>'.esc($title).'</option>';
    }
    echo '</select>'.$formData->message($name).'</label>';
}
function hidden($key,$value){echo '<input type="hidden" name="'.esc($key).'" value="'.esc($value).'">';}
function endform($title){
    global $feedback,$formData,$error;
    if($formData===$feedback && $error!==''){
        echo '<p role="alert">'.esc($error).'</p>';
        $error='';
    }
    echo '<button>'.esc($title).'</button></form>';
}
?>
<!DOCTYPE html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Личный кабинет · MyScent</title><link rel="stylesheet" href="/style.css"><body><header><a class="mark" href="/">MyScent</a><nav><a href="/#collection">Коллекция</a><?php require dirname(__DIR__).'/header-cart.php'; ?><?php require dirname(__DIR__).'/header-avatar.php'; ?></nav></header><main class="cabinet">
<h1><?=$admin?'Кабинет администратора':'Личный кабинет'?></h1>
<?php if(isset($_SESSION['notice'])){echo '<p role="status">'.esc($_SESSION['notice']).'</p>';unset($_SESSION['notice']);}
if(!$me): ?>
<div class="panels"><section><h2>Вход</h2><?php form('login');field('Электронная почта','email','','email');field('Пароль','password','','password');endform('Войти');?></section><section><h2>Регистрация</h2><?php form('register');field('Имя','name');field('Электронная почта','email','','email');field('Пароль, от 10 символов','password','','password');endform('Создать аккаунт');?></section></div>
<?php else: ?><nav class="choices"><?php foreach($tabs+($admin?$management:[]) as $key=>$label):?><a href="?tab=<?=$key?>" <?=$tab===$key?'aria-current="page"':''?>><?=$label?></a><?php endforeach;?></nav>
<?php if(isset($management[$tab])) require dirname(__DIR__).'/admin-view.php'; else require dirname(__DIR__).'/member-view.php';form('logout');endform('Выйти');endif;echo $feedback->remaining();if($error!=='')echo '<p role="alert">'.esc($error).'</p>';?></main></body></html>
