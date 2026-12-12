<?php

declare(strict_types=1);

/**
 * Ürün kartı: görsel, ad, fiyat, stok ve sepet düğmesi. Ürün sepette değilse "Sepete ekle",
 * sepetteyse − adet + gösterilir; shop.js her sepet işleminden sonra ikisini değiştirir.
 *
 * @var array $product
 * @var array $selectedStore
 * @var array<int, int> $cartQuantities ürün kimliği => sepetteki adet
 */
?>
<?php
$stock = (int)floor((float)$product['current_stock']);
$imageUrl = trim((string)($product['image_url'] ?? ''));
$categoryName = trim((string)($product['category_name'] ?? ''));
$productId = (int)$product['id'];
$inCart = (int)($cartQuantities[$productId] ?? 0);
?>
<div class="col-12 col-sm-6 col-xl-4 col-xxl-3 shop-product-col"
     data-product-name="<?= e($product['name']) ?>"
     data-product-category="<?= e($categoryName) ?>">
    <article class="card shop-product-card h-100" data-stock-product="<?= $productId ?>" data-stock="<?= $stock ?>">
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
            <div class="shop-card-cart mt-auto" data-card-cart="<?= $productId ?>">
                <form action="<?= base_url('shop/cart/add') ?>" method="POST" data-cart-action="add" data-no-loading="true" <?= $inCart > 0 ? 'hidden' : '' ?>>
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                    <input type="hidden" name="quantity" value="1">
                    <button class="btn btn-primary w-100 js-stock-add" type="submit" <?= $stock <= 0 ? 'disabled' : '' ?>>
                        <i class="bi bi-cart-plus me-1" aria-hidden="true"></i> Sepete ekle
                    </button>
                </form>
                <form action="<?= base_url('shop/cart/update') ?>" method="POST" class="shop-qty shop-qty-card" data-cart-action="update" data-no-loading="true" <?= $inCart > 0 ? '' : 'hidden' ?>>
                    <?= \App\Helpers\Csrf::field() ?>
                    <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
                    <input type="hidden" name="product_id" value="<?= $productId ?>">
                    <button class="shop-qty-btn" type="submit" name="quantity" value="<?= max(0, $inCart - 1) ?>" data-field="decrease" aria-label="<?= e($product['name']) ?> adedini azalt"><i class="bi bi-dash" aria-hidden="true"></i></button>
                    <output class="shop-qty-value" data-field="quantity" aria-label="Sepetteki <?= e($product['name']) ?> adedi"><?= $inCart ?></output>
                    <button class="shop-qty-btn" type="submit" name="quantity" value="<?= $inCart + 1 ?>" data-field="increase" aria-label="<?= e($product['name']) ?> adedini artır" <?= $inCart >= $stock ? 'disabled' : '' ?>><i class="bi bi-plus" aria-hidden="true"></i></button>
                </form>
            </div>
        </div>
    </article>
</div>
