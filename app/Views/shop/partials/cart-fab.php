<?php

declare(strict_types=1);

/**
 * Dar ekranda sağ altta sepet düğmesi: sepet panelini açar. Geniş ekranda sepet şeridi zaten
 * görünür olduğu için gizlidir. Adet shop.js tarafından her sepet işleminden sonra güncellenir.
 *
 * @var array $cart
 */
$cartQuantity = (int)($cart['quantity'] ?? 0);
?>
<button class="shop-cart-fab btn btn-primary shadow d-lg-none"
        type="button"
        data-ui-toggle="offcanvas"
        data-ui-target="#cart"
        aria-controls="cart"
        aria-label="Sepeti aç, <?= $cartQuantity ?> ürün">
    <i class="icon icon-bag" aria-hidden="true"></i>
    <span id="cart-fab-count" class="shop-cart-count" aria-hidden="true" <?= $cartQuantity > 0 ? '' : 'hidden' ?>><?= $cartQuantity ?></span>
</button>
