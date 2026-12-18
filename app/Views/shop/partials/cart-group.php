<?php

declare(strict_types=1);

/**
 * Sepette bir kırtasiyenin grubu: kırtasiye adı, kalemler ve ara toplam. Her grup ayrı sipariş olur.
 * $cartGroup null ise boş şablon çizilir; shop.js bunu kopyalayıp data-field alanlarını doldurur.
 *
 * @var array|null $cartGroup store_id, store_name, items, total, quantity
 * @var int|null $returnProductId
 */
$group = $cartGroup ?? ['store_id' => 0, 'store_name' => '', 'items' => [], 'total' => 0];
$groupStoreId = (int)$group['store_id'];
$groupHeadingId = 'cart-group-' . $groupStoreId;
?>
<section class="shop-cart-group" data-cart-group="<?= $groupStoreId ?>" aria-labelledby="<?= e($groupHeadingId) ?>">
    <div class="shop-cart-group-header">
        <h3 class="shop-cart-group-name" id="<?= e($groupHeadingId) ?>" data-field="store-name">
            <i class="icon icon-shop-window" aria-hidden="true"></i> <span data-field="store-name-text"><?= e((string)$group['store_name']) ?></span>
        </h3>
        <span class="shop-cart-group-total" data-field="group-total"><?= number_format((float)$group['total'], 2, ',', '.') ?> ₺</span>
    </div>
    <ul class="shop-cart-items" data-field="items" aria-label="<?= e((string)$group['store_name']) ?> kırtasiyesinden ürünler">
        <?php foreach ($group['items'] as $cartItem): ?>
            <?php $cartItemStoreId = $groupStoreId; include __DIR__ . '/cart-item.php'; ?>
        <?php endforeach; ?>
    </ul>
</section>
