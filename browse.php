<?php
$pages = ['delivery'=>'Доставка','contacts'=>'Контакты'];
function param(string $key): string {
    return is_string($_GET[$key] ?? null) ? trim($_GET[$key]) : '';
}
$page = array_key_exists(param('page'),$pages) ? param('page') : '';
$active = array_key_exists(param('category'),$categories) ? param('category') : '';
$sort = param('sort');
$minPrice=str_replace(',','.',param('min'));
$maxPrice=str_replace(',','.',param('max'));
require __DIR__.'/catalog-attributes.php';
$item = null;
if ($page) return;
if (isset($_GET['aroma'])) {
    $item=query('SELECT * FROM perfume WHERE id=? AND active=1',[ctype_digit(param('aroma')) ? param('aroma') : 0])->fetch(PDO::FETCH_ASSOC);
    if (!$item) { http_response_code(404); exit('Аромат не найден. <a href="/">В каталог</a>'); }
    [$productCategories,$pyramids]=catalogAttributes((int)$item['id']);
    $variants=query('SELECT *,stock_qty-reserved_qty AS available FROM catalog_offer WHERE perfume_id=? ORDER BY (stock_qty>reserved_qty) DESC,(price IS NULL),price,id',[$item['id']])->fetchAll(PDO::FETCH_ASSOC);
    return;
}
$filterIssue=null;
foreach(['min'=>$minPrice,'max'=>$maxPrice] as $filterKey=>$filterPrice){
    if (!is_string($_GET[$filterKey]??'') || ($filterPrice!==''&&!preg_match('/^\d{1,10}(\.\d{1,2})?$/D',$filterPrice))) {
        $filterIssue=new FormIssue($filterKey,'Введите цену в рублях с не более чем двумя знаками после запятой.');
        break;
    }
}
if (!$filterIssue && $minPrice!=='' && $maxPrice!=='' && (float)$minPrice>(float)$maxPrice) {
    $filterIssue=new FormIssue('max','Верхняя граница должна быть равна нижней или больше неё.');
}
$catalogFeedback=new FormFeedback($filterIssue);
if($filterIssue)$minPrice=$maxPrice='';
[$productCategories,$pyramids]=catalogAttributes();
$products=query('SELECT p.id,p.name,p.brand,p.family,p.notes,p.created_at FROM perfume p JOIN catalog_entry e ON e.perfume_id=p.id WHERE p.active=1')->fetchAll(PDO::FETCH_ASSOC);
$byProduct=[];
foreach(query('SELECT o.*, stock_qty-reserved_qty AS available FROM catalog_offer o JOIN perfume p ON p.id=o.perfume_id WHERE p.active=1 ORDER BY (stock_qty>reserved_qty) DESC,price,o.id') as $offer){
    $byProduct[$offer['perfume_id']][]=$offer;
}
$groups=['category_filter'=>'Категории','brand'=>'Бренд','family'=>'Семейство','note'=>'Ноты','volume_ml'=>'Объём, мл','format_name'=>'Формат','concentration'=>'Концентрация','status'=>'Наличие'];
$selected=[];$choices=[];
foreach ($groups as $key=>$title) {
    $selected[$key]=array_filter((array)($_GET[$key]??[]),'is_string');
    $choices[$key]=[];
}
function matches(array $values,array $selection): bool {
    return !$selection || (bool)array_intersect($values,$selection);
}
$visibleCategories=[];
foreach($products as $product){
    if(empty($byProduct[$product['id']]))continue;
    foreach(($productCategories[$product['id']]??[]) as $code)$visibleCategories[$code]=true;
}
$categories=array_intersect_key($categories,$visibleCategories);
if(!isset($categories[$active]))$active='';
$results=[];
foreach ($products as $p) {
    $codes=$productCategories[$p['id']]??[];
    if($active && !in_array($active,$codes,true))continue;
    if(empty($byProduct[$p['id']]))continue;
    $notes=array_merge(...array_values($pyramids[$p['id']]??[]));
    $attributes=['category_filter'=>$codes,'brand'=>[$p['brand']],'family'=>[$p['family']],'note'=>$notes];
    $eligible=mb_stripos($p['brand'].' '.$p['name'],param('q'))!==false;
    foreach ($attributes as $key=>$values) {
        foreach ($values as $v) if ($v!=='' && $v!=='Не указана') $choices[$key][$v]=true;
        if (!matches($values,$selected[$key])) $eligible=false;
    }
    $prices=[];$matched=false;$hasStock=false;$quickOffer=null;
    foreach ($byProduct[$p['id']] as $v) {
        $valid=true;
        $attributes=['volume_ml'=>strval((float)$v['volume_ml']),'format_name'=>$v['format_name'],'concentration'=>$v['concentration'],'status'=>$v['available']>0?'В наличии':'Нет в наличии'];
        foreach ($attributes as $key=>$value) {
            if($value!=='' && $value!=='Не указана')$choices[$key][$value]=true;
            if (!matches([$value],$selected[$key])) $valid=false;
        }
        if ($v['price'] === null && (is_numeric($minPrice) || is_numeric($maxPrice))) continue;
        if (!$valid || (is_numeric($minPrice) && $v['price']<(float)$minPrice) || (is_numeric($maxPrice) && $v['price']>(float)$maxPrice)) continue;
        $matched=true;
        if ($v['available']>0) $hasStock=true;
        if ($v['available']>0 && $v['price']!==null){
            $prices[]=$v['price'];
            $quickOffer??=$v;
        }
    }
    if ($eligible && $matched) {
        $p['quick_offer']=$quickOffer;
        $p['has_stock']=$hasStock;
        $p['min_price']=$prices ? min($prices) : null;
        $results[]=$p;
    }
}
usort($results,static function($a,$b) use ($sort) {
    if (str_starts_with($sort,'price') && ($a['min_price']===null)!==($b['min_price']===null)) return ($a['min_price']===null)?1:-1;
    $value=match($sort){
        'price','price_desc'=>$a['min_price']<=>$b['min_price'],
        'name','name_desc'=>strnatcasecmp($a['name'],$b['name']),
        'date','date_desc'=>strcmp($a['created_at'],$b['created_at']),
        default=>0
    };
    return ($value * (str_ends_with($sort,'_desc')?-1:1)) ?: ($a['id']<=>$b['id']);
});
