<?php

declare(strict_types=1);

/**
 * Sepetteki bir kalem: görsel, ad, birim fiyat, − adet + düğmeleri, satır toplamı ve çıkarma.
 * $cartItem null ise boş şablon çizilir; shop.js bunu kopyalayıp data-field alanlarını doldurur.
 * JS yoksa − ve + düğmeleri formun quantity değerini gönderir (sunucu aynı kuralla günceller).
 *
 * @var array|null $cartItem
 * @var int $cartItemStoreId kalemin kırtasiyesi (grubun kırtasiyesi)
 * @var int|null $returnProductId ürün detayındaysa JS yokken formların döneceği ürün
 */
$item = $cartItem ?? ['id' => 0, 'name' => '', 'image_url' => '', 'sale_price' => 0, 'current_stock' => 0, 'quantity' => 0, 'line_total' => 0, 'available' => true];
$itemId = (int)$item['id'];
$itemName = (string)($item['name'] ?? '—');
$itemQuantity = (int)$item['quantity'];
$itemStock = (int)$item['current_stock'];
$warning = '';
if ($cartItem !== null && empty($item['available'])) {
    $warning = 'Ürün artık satışta değil.';
} elseif ($cartItem !== null && $itemQuantity > $itemStock) {
    $warning = 'Stok güncellendi (mevcut: ' . $itemStock . ').';
}
$imageUrl = trim((string)($item['image_url'] ?? ''));
?>
<li class="shop-cart-item" data-cart-item="<?= $itemId . ':' . (int)$cartItemStoreId ?>">
    <span class="shop-cart-thumb" aria-hidden="true">
        <img data-field="image" src="<?= e($imageUrl) ?>" alt="" width="48" height="48" loading="lazy" decoding="async" <?= $imageUrl === '' ? 'hidden' : '' ?>>
        <i class="icon icon-image" data-field="image-fallback" <?= $imageUrl === '' ? '' : 'hidden' ?>></i>
    </span>
    <div class="shop-cart-item-body">
        <div class="shop-cart-item-name" data-field="name"><?= e($itemName) ?></div>
        <small class="text-muted" data-field="unit-price"><?= number_format((float)$item['sale_price'], 2, ',', '.') ?> ₺</small>
        <small class="shop-cart-item-warning" data-field="warning" <?= $warning === '' ? 'hidden' : '' ?>><?= e($warning) ?></small>
        <div class="shop-cart-item-actions">
            <form action="<?= e(base_url('shop/cart/update')) ?>" method="POST" class="shop-qty" data-cart-action="update" data-no-loading="true">
                <?= \App\Helpers\Csrf::field() ?>
                <?php if (!empty($returnProductId)): ?><input type="hidden" name="return_product_id" value="<?= (int)$returnProductId ?>"><?php endif; ?>
                <input type="hidden" name="store_id" value="<?= (int)$cartItemStoreId ?>" data-field="store-id">
                <input type="hidden" name="product_id" value="<?= $itemId ?>" data-field="product-id">
                <button class="shop-qty-btn" type="submit" name="quantity" value="<?= max(0, $itemQuantity - 1) ?>" data-field="decrease" aria-label="<?= e($itemName) ?> adedini azalt"><i class="icon icon-dash" aria-hidden="true"></i></button>
                <output class="shop-qty-value" data-field="quantity" aria-label="<?= e($itemName) ?> adedi"><?= $itemQuantity ?></output>
                <button class="shop-qty-btn" type="submit" name="quantity" value="<?= $itemQuantity + 1 ?>" data-field="increase" aria-label="<?= e($itemName) ?> adedini artır" <?= $itemQuantity >= $itemStock ? 'disabled' : '' ?>><i class="icon icon-plus" aria-hidden="true"></i></button>
            </form>
            <form action="<?= e(base_url('shop/cart/remove')) ?>" method="POST" data-cart-action="remove" data-no-loading="true">
                <?= \App\Helpers\Csrf::field() ?>
                <?php if (!empty($returnProductId)): ?><input type="hidden" name="return_product_id" value="<?= (int)$returnProductId ?>"><?php endif; ?>
                <input type="hidden" name="store_id" value="<?= (int)$cartItemStoreId ?>" data-field="store-id">
                <input type="hidden" name="product_id" value="<?= $itemId ?>" data-field="product-id">
                <button class="btn btn-link btn-sm text-danger p-0" type="submit" data-field="remove" aria-label="<?= e($itemName) ?> ürününü sepetten çıkar"><i class="icon icon-trash" aria-hidden="true"></i></button>
            </form>
        </div>
    </div>
    <strong class="shop-cart-item-total" data-field="line-total"><?= number_format((float)$item['line_total'], 2, ',', '.') ?> ₺</strong>
</li>
