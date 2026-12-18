<?php

declare(strict_types=1);

/**
 * Kampüsteki ürünler: kategori süzgeci, arama ve ürün kartları. Her kartta stokta olan en düşük
 * fiyat (veya süzgeçte seçili kırtasiyenin fiyatı) görünür. Fiyat ve stok shop.js tarafından
 * 15 saniyede bir yenilenir.
 *
 * @var list<array> $products
 * @var array|null $selectedStore
 * @var array $cart
 */
$productCategories = [];
foreach ($products as $product) {
    $categoryName = trim((string)($product['category_name'] ?? ''));
    if ($categoryName !== '') {
        $productCategories[$categoryName] = true;
    }
}
// Kartın − adet + düğmeleri için: "ürün:kırtasiye" => sepetteki adet
$cartQuantities = [];
foreach ($cart['groups'] ?? [] as $cartGroup) {
    foreach ($cartGroup['items'] as $cartLine) {
        $cartQuantities[(int)$cartLine['id'] . ':' . (int)$cartGroup['store_id']] = (int)$cartLine['quantity'];
    }
}
$filtered = $selectedStore !== null;
?>
<section id="products"
         class="shop-products"
         aria-labelledby="products-heading"
         data-store-filter="<?= $filtered ? (int)$selectedStore['id'] : '' ?>">
    <div class="shop-section-heading">
        <div>
            <h2 id="products-heading" data-sesli><?= $filtered ? e($selectedStore['name']) . ' ürünleri' : 'Kampüsündeki ürünler' ?></h2>
            <p><?= $filtered ? 'Bu kırtasiyenin stoktaki ürünleri ve fiyatları.' : 'Kampüsündeki kırtasiyelerin stoktaki ürünleri. Ürüne dokununca bütün satıcıları fiyatlarıyla görürsün.' ?></p>
            <?php /* Sesli Oku (K6): görünen ürünlerin adını, fiyatını ve stoğunu okur. */ include dirname(__DIR__, 2) . '/partials/sesli-oku.php'; ?>
        </div>
        <div class="text-end">
            <span id="shop-product-count" class="badge rounded-pill text-bg-light border"><?= count($products) ?> ürün</span>
            <div id="stock-sync-status" class="small text-muted mt-1" role="status" aria-live="polite">
                Fiyat ve stoklar 15 saniyede bir yenilenir.
            </div>
            <small id="stock-sync-time" class="d-block text-muted"></small>
        </div>
    </div>

    <?php if ($products): ?>
        <div class="shop-product-toolbar">
            <div class="shop-filters" role="group" aria-label="Ürün kategorileri">
                <button class="shop-filter" type="button" data-shop-filter="*" aria-pressed="true">Tümü</button>
                <?php foreach (array_keys($productCategories) as $categoryName): ?>
                    <button class="shop-filter" type="button" data-shop-filter="<?= e($categoryName) ?>" aria-pressed="false"><?= e($categoryName) ?></button>
                <?php endforeach; ?>
            </div>
            <label class="shop-search" for="shop-search">
                <span class="visually-hidden">Ürün ara</span>
                <i class="icon icon-search" aria-hidden="true"></i>
                <input id="shop-search" class="form-control" type="search" placeholder="Ürünlerde ara">
            </label>
        </div>

        <div class="row g-4" id="shop-products-grid">
            <?php foreach ($products as $product): ?>
                <?php include __DIR__ . '/product-card.php'; ?>
            <?php endforeach; ?>
        </div>
        <div id="shop-filter-empty" class="alert alert-light border mt-3" role="status" hidden>
            Aramanla eşleşen ürün bulunamadı. Başka bir kelime veya kategori deneyebilirsin.
        </div>
    <?php else: ?>
        <?php
        $emptyTitle = $filtered ? 'Bu kırtasiyede stokta ürün yok' : 'Kampüsünde şu anda stokta ürün yok';
        $emptyText = $filtered ? 'Bütün kırtasiyeleri seçerek diğer kırtasiyelerin ürünlerine bakabilirsin.' : 'Kırtasiyeler stok girdiğinde ürünler burada görünür.';
        $emptyIcon = 'icon-box-seam';
        include dirname(__DIR__, 2) . '/partials/empty-state.php';
        ?>
    <?php endif; ?>
</section>
