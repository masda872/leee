<?php
const PICKUP = 'Самовывоз';
const MOSCOW_COURIER = 'Москва, в пределах МКАД';
const COURIER_MIN = 100000;
const COURIER_FREE_FROM = 350000;
const COURIER_FEE = 30000;

function deliveryQuote(string $method, int $subtotalCents): int {
    if ($method === PICKUP) return 0;
    if ($method !== MOSCOW_COURIER) throw new DomainException('Выберите способ получения.');
    if ($subtotalCents < COURIER_MIN) {
        throw new DomainException('Минимальная сумма товаров для доставки — '.cartMoney(COURIER_MIN / 100).'.');
    }
    return $subtotalCents >= COURIER_FREE_FROM ? 0 : COURIER_FEE;
}
