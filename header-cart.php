<?php
require_once __DIR__.'/cart-functions.php';
$cartCount = array_sum(cartItems($me['id'] ?? null));
?>
<a class="cart-icon-link" id="cart-link" href="/cart.php" aria-label="Корзина, товаров: <?=$cartCount?>">
    <span class="cart-icon" aria-hidden="true"></span>
    <span class="cart-count" aria-hidden="true"><?=$cartCount?></span>
</a>
