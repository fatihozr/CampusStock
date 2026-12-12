<?php

declare(strict_types=1);

/**
 * Bir ürünün bir kırtasiyedeki sepet düğmesi: sepette değilse "Sepete ekle", sepetteyse − adet +.
 * Ürün kartı ve ürün detayındaki satıcı satırları kullanır. shop.js her sepet işleminden sonra
 * ikisini değiştirir; JS yoksa formlar /shop/cart/* adreslerine gider.
 *
 * @var int $productId
 * @var int $storeId
 * @var int $stock kırtasiyedeki stok
 * @var int $inCart sepette bu ürün × kırtasiye adedi
 * @var string $productName
 * @var int|null $returnProductId ürün detayındaysa JS yokken dönülecek ürün
 */
?>
<div class="shop-card-cart" data-card-cart="<?= (int)$productId . ':' . (int)$storeId ?>" data-stock="<?= (int)$stock ?>">
    <form action="<?= base_url('shop/cart/add') ?>" method="POST" data-cart-action="add" data-no-loading="true" <?= $inCart > 0 ? 'hidden' : '' ?>>
        <?= \App\Helpers\Csrf::field() ?>
        <?php if (!empty($returnProductId)): ?><input type="hidden" name="return_product_id" value="<?= (int)$returnProductId ?>"><?php endif; ?>
        <input type="hidden" name="store_id" value="<?= (int)$storeId ?>" data-field="store-id">
        <input type="hidden" name="product_id" value="<?= (int)$productId ?>">
        <input type="hidden" name="quantity" value="1">
        <button class="btn btn-primary w-100 js-stock-add" type="submit" <?= $stock <= 0 ? 'disabled' : '' ?>>
            <i class="bi bi-cart-plus me-1" aria-hidden="true"></i> Sepete ekle
        </button>
    </form>
    <form action="<?= base_url('shop/cart/update') ?>" method="POST" class="shop-qty shop-qty-card" data-cart-action="update" data-no-loading="true" <?= $inCart > 0 ? '' : 'hidden' ?>>
        <?= \App\Helpers\Csrf::field() ?>
        <?php if (!empty($returnProductId)): ?><input type="hidden" name="return_product_id" value="<?= (int)$returnProductId ?>"><?php endif; ?>
        <input type="hidden" name="store_id" value="<?= (int)$storeId ?>" data-field="store-id">
        <input type="hidden" name="product_id" value="<?= (int)$productId ?>">
        <button class="shop-qty-btn" type="submit" name="quantity" value="<?= max(0, $inCart - 1) ?>" data-field="decrease" aria-label="<?= e($productName) ?> adedini azalt"><i class="bi bi-dash" aria-hidden="true"></i></button>
        <output class="shop-qty-value" data-field="quantity" aria-label="Sepetteki <?= e($productName) ?> adedi"><?= (int)$inCart ?></output>
        <button class="shop-qty-btn" type="submit" name="quantity" value="<?= $inCart + 1 ?>" data-field="increase" aria-label="<?= e($productName) ?> adedini artır" <?= $inCart >= $stock ? 'disabled' : '' ?>><i class="bi bi-plus" aria-hidden="true"></i></button>
    </form>
</div>
