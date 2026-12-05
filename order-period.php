<?php
function orderFilter(array $input, bool $includeOrderNumber): array {
    $values = [];
    foreach (['from','until'] as $name) {
        $raw = $input[$name] ?? '';
        if (!is_string($raw)) throw new FormIssue($name,'Укажите дату в формате ГГГГ-ММ-ДД.');
        if ($raw !== '') {
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D',$raw)?DateTimeImmutable::createFromFormat('!Y-m-d',$raw):false;
            if (!$date || $date->format('Y-m-d') !== $raw || $raw < '1000-01-01') {
                throw new FormIssue($name,'Укажите корректную календарную дату.');
            }
            $values[$name] = $raw;
        }
    }
    if (isset($values['from'],$values['until']) && $values['from']>$values['until']) {
        throw new FormIssue('until','Начальная дата должна быть раньше конечной даты или совпадать с ней.');
    }
    if ($includeOrderNumber && ($input['id']??'')!=='') {
        $id=filter_var($input['id'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]);
        if(!$id) throw new FormIssue('id','Введите положительный номер заказа.');
        $values['id']=$id;
    }
    $conditions=[];
    $parameters=[];
    foreach ($values as $key=>$value) {
        $conditions[] = match($key){
            'from'=>'created >= ?',
            'until'=>'created <= ?',
            'id'=>'id = ?'
        };
        $parameters[] = $key==='until' ? $value.' 23:59:59' : $value;
    }
    return [$conditions?' WHERE '.implode(' AND ',$conditions):'', $parameters,$values];
}
