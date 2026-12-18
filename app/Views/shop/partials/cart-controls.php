<?php

declare(strict_types=1);

/**
 * Bir ürünün bir kırtasiyedeki sepete ekleme kontrolü: önce adet seçilir (− adet +), sonra
 * "Sepete ekle" o adedi ekler. Ürün kartı ve ürün detayındaki satıcı satırları kullanır.
 * Seçilebilecek en çok adet, stok eksi sepetteki adettir; ürün sepetteyse altında "Sepette: N adet"
 * yazar. Kontroller kart bağlantısının üstündedir (shop.css .shop-card-cart), basınca detaya gitmez.
 * − ve + düğmeleri yalnızca seçimi değiştirir (shop.js); JS yoksa adet kutusuna yazılır ve form
 * /shop/cart/add adresine gider.
 *
 * @var int $productId
 * @var int $storeId
 * @var int $stock kırtasiyedeki stok
 * @var int $inCart sepette bu ürün × kırtasiye adedi
 * @var string $productName
 * @var int|null $returnProductId ürün detayındaysa JS yokken dönülecek ürün
 */
$cartKey = (int)$productId . ':' . (int)$storeId;
$maxAdd = max(0, (int)$stock - (int)$inCart);
$pickerId = 'qty-' . (int)$productId . '-' . (int)$storeId;
?>
<div class="shop-card-cart" data-card-cart="<?= e($cartKey) ?>" data-stock="<?= (int)$stock ?>">
    <form action="<?= e(base_url('shop/cart/add')) ?>" method="POST" class="shop-add-form" data-cart-action="add" data-no-loading="true">
        <?= \App\Helpers\Csrf::field() ?>
        <?php if (!empty($returnProductId)): ?><input type="hidden" name="return_product_id" value="<?= (int)$returnProductId ?>"><?php endif; ?>
        <input type="hidden" name="store_id" value="<?= (int)$storeId ?>" data-field="store-id">
        <input type="hidden" name="product_id" value="<?= (int)$productId ?>">
        <div class="shop-qty shop-qty-picker" role="group" aria-label="<?= e($productName) ?> için adet seçimi">
            <button class="shop-qty-btn" type="button" data-picker="decrease" aria-label="<?= e($productName) ?>: seçilen adedi azalt" disabled><i class="icon icon-dash" aria-hidden="true"></i></button>
            <label class="visually-hidden" for="<?= e($pickerId) ?>"><?= e($productName) ?> için eklenecek adet</label>
            <input class="shop-qty-input" id="<?= e($pickerId) ?>" type="number" name="quantity" value="1" min="1" max="<?= max(1, $maxAdd) ?>" step="1" inputmode="numeric" data-field="pick-quantity" <?= $maxAdd <= 0 ? 'disabled' : '' ?>>
            <button class="shop-qty-btn" type="button" data-picker="increase" aria-label="<?= e($productName) ?>: seçilen adedi artır" <?= $maxAdd <= 1 ? 'disabled' : '' ?>><i class="icon icon-plus" aria-hidden="true"></i></button>
        </div>
        <button class="btn btn-primary js-stock-add" type="submit" <?= $maxAdd <= 0 ? 'disabled' : '' ?>>
            <i class="icon icon-cart-plus me-1" aria-hidden="true"></i> Sepete ekle
        </button>
    </form>
    <small class="shop-in-cart" data-field="in-cart" <?= $inCart > 0 ? '' : 'hidden' ?>>
        Sepette: <span data-field="in-cart-count"><?= (int)$inCart ?></span> adet
    </small>
</div>
