<?php

declare(strict_types=1);

/**
 * Sepete git düğmesi (sağ alt).
 *
 * @var int $cartQuantity
 */
?>
<a class="shop-cart-fab btn btn-primary shadow"
   href="#cart"
   aria-label="Sepete git, <?= $cartQuantity ?> ürün">
    <i class="bi bi-bag" aria-hidden="true"></i>
    <?php if ($cartQuantity > 0): ?>
        <span class="shop-cart-count" aria-hidden="true"><?= $cartQuantity ?></span>
    <?php endif; ?>
</a>
