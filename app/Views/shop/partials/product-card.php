<?php

declare(strict_types=1);

/**
 * Ürün kartı (Defter temasında üstü bantlı dizin kartı): görsel, ad, kampüsteki en ucuz fiyat ve onu veren kırtasiye, stok, satıcı sayısı
 * ("2 kırtasiyede", bağlantı değil) ve sepet düğmesi.
 * Kartın tamamı ürün detayına (satıcı listesi) gider: ürün adındaki bağlantı stretched-link ile kartı
 * kaplar, klavyede de Tab ile bu bağlantıya gelinip Enter ile açılır. Sepet düğmeleri bağlantının
 * üstünde durur (shop.css .shop-card-cart), basınca detaya gitmez, kendi işini yapar.
 * Önce adet seçilir (− adet +), "Sepete ekle" o adedi karttaki kırtasiyeden (en ucuz olan) ekler;
 * ürün sepetteyse altında "Sepette: N adet" yazar (shop/partials/cart-controls.php). shop.js fiyat yenilenince kırtasiyeyi, fiyatı ve stoğu değiştirir.
 *
 * @var array $product ShopService::catalog() kaydı: id, name, category_name, image_url, price, store_id, store_name, stock, seller_count
 * @var array<string, int> $cartQuantities "ürün:kırtasiye" => sepetteki adet
 */
$productId = (int)$product['id'];
$storeId = (int)$product['store_id'];
$stock = (int)$product['stock'];
$price = number_format((float)$product['price'], 2, ',', '.');
$imageUrl = trim((string)($product['image_url'] ?? ''));
$categoryName = trim((string)($product['category_name'] ?? ''));
$sellerCount = (int)$product['seller_count'];
$inCart = (int)($cartQuantities[$productId . ':' . $storeId] ?? 0);
$detailUrl = base_url('shop/products/' . $productId);
?>
<div class="col-12 col-sm-6 col-xl-4 col-xxl-3 shop-product-col"
     data-product-name="<?= e($product['name']) ?>"
     data-product-category="<?= e($categoryName) ?>">
    <article class="card shop-product-card h-100" data-stock-product="<?= $productId ?>">
        <span class="defter-bant" aria-hidden="true"></span>
        <div class="shop-product-image-frame bg-light rounded-top overflow-hidden">
            <?php if ($imageUrl !== ''): ?>
                <img src="<?= e($imageUrl) ?>"
                     alt=""
                     class="w-100 h-100 object-fit-contain p-3 js-product-image"
                     loading="lazy"
                     decoding="async">
                <div class="d-none w-100 h-100 align-items-center justify-content-center text-secondary js-product-image-fallback"
                     aria-hidden="true">
                    <i class="icon icon-image fs-1"></i>
                </div>
            <?php else: ?>
                <div class="d-flex w-100 h-100 align-items-center justify-content-center text-secondary"
                     aria-hidden="true">
                    <i class="icon icon-image fs-1"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="card-body d-flex flex-column">
            <?php if ($categoryName !== ''): ?>
                <small class="shop-product-category text-uppercase fw-semibold text-muted mb-1"><?= e($categoryName) ?></small>
            <?php endif; ?>
            <h3 class="shop-product-name mb-2" data-sesli>
                <a class="shop-product-link stretched-link" href="<?= e($detailUrl) ?>"><?= e($product['name']) ?></a>
            </h3>
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="shop-product-price js-product-price" data-sesli data-sesli-metin="<?= e($price) ?> Türk lirası"><?= e($price) ?> ₺</span>
                <span class="badge shop-stock-status js-product-stock" data-sesli data-sesli-metin="Stok <?= $stock ?> adet">Stok: <?= $stock ?></span>
            </div>
            <p class="shop-offer-store mb-3">
                <i class="icon icon-shop-window" aria-hidden="true"></i>
                <span class="js-product-store" data-sesli><?= e($product['store_name']) ?></span>
                <br>
                <span class="shop-offer-count js-product-sellers"><?= e($sellerCount . ' kırtasiyede') ?></span>
            </p>
            <div class="mt-auto">
                <?php $productName = (string)$product['name']; $returnProductId = null; include __DIR__ . '/cart-controls.php'; ?>
            </div>
        </div>
    </article>
</div>
