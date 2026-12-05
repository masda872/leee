<?php
require dirname(__DIR__).'/cart-functions.php';
require dirname(__DIR__).'/delivery.php';
foreach([[PICKUP,1,0],[MOSCOW_COURIER,100000,30000],[MOSCOW_COURIER,349999,30000],[MOSCOW_COURIER,350000,0]] as [$method,$total,$fee]){
    if(deliveryQuote($method,$total)!==$fee)throw new RuntimeException('Неверный тариф.');
}
try{
    deliveryQuote(MOSCOW_COURIER,99999);
    throw new RuntimeException('Не применена минимальная сумма.');
}catch(DomainException){}
echo "T16 | PASS | Самовывоз и границы расчёта тарифа доставки\n";
