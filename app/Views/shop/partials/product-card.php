<?php

declare(strict_types=1);

/**
 * Ürün kartı: görsel, ad, fiyat, stok ve sepete ekleme formu.
 *
 * @var array $product
 * @var array $selectedStore
 */
?>
<?php
$stock = (int)floor((float)$product['current_stock']);
$imageUrl = trim((string)($product['image_url'] ?? ''));
$categoryName = trim((string)($product['category_name'] ?? ''));
?>
<div class="col-12 col-sm-6 col-lg-4 shop-product-col"
     data-product-name="<?= e($product['name']) ?>"
     data-product-category="<?= e($categoryName) ?>">
    <article class="card shop-product-card h-100" data-stock-product="<?= (int)$product['id'] ?>">
        <div class="shop-product-image-frame bg-light rounded-top overflow-hidden">
            <?php if ($imageUrl !== ''): ?>
                <img src="<?= e($imageUrl) ?>"
                     alt=""
                     class="w-100 h-100 object-fit-contain p-3 js-product-image"
                     loading="lazy"
                     decoding="async">
                <div class="d-none w-100 h-100 align-items-center justify-content-center text-secondary js-product-image-fallback"
                     aria-hidden="true">
                    <i class="bi bi-image fs-1"></i>
                </div>
            <?php else: ?>
                <div class="d-flex w-100 h-100 align-items-center justify-content-center text-secondary"
                     aria-hidden="true">
                    <i class="bi bi-image fs-1"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-body d-flex flex-column">
            <?php if ($categoryName !== ''): ?>
                <small class="text-uppercase fw-semibold text-muted mb-1"><?= e($categoryName) ?></small>
            <?php endif; ?>
            <h3 class="shop-product-name mb-2" data-sesli><?= e($product['name']) ?></h3>
            <div class="d-flex justify-content-between align-items-center mb-3">
                <span class="shop-product-price" data-sesli data-sesli-metin="<?= e(number_format((float)$product['sale_price'], 2, ',', '.')) ?> Türk lirası"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> ₺</span>
                <span class="badge shop-stock-status js-product-stock" data-sesli data-sesli-metin="Stok <?= $stock ?> adet">Stok: <?= $stock ?></span>
            </div>
            <form action="<?= base_url('shop/cart/add') ?>" method="POST" class="mt-auto">
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
                <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                <label class="form-label small mb-1" for="add-quantity-<?= (int)$product['id'] ?>">Miktar</label>
                <div class="input-group">
                    <input id="add-quantity-<?= (int)$product['id'] ?>"
                           class="form-control text-end"
                           type="number"
                           name="quantity"
                           min="1"
                           max="<?= $stock ?>"
                           data-stock-product-id="<?= (int)$product['id'] ?>"
                           value="1"
                           required>
                    <button class="btn btn-primary js-stock-add" type="submit" <?= $stock <= 0 ? 'disabled' : '' ?>>
                        <i class="bi bi-cart-plus me-1"></i> Sepete ekle
                    </button>
                </div>
            </form>
        </div>
    </article>
</div>
