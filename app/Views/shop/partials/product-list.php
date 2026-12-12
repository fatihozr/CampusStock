<?php

declare(strict_types=1);

/**
 * Seçili kırtasiyenin ürünleri: kategori süzgeci, arama ve ürün kartları.
 * Stoklar shop.js tarafından 15 saniyede bir yenilenir.
 *
 * @var list<array> $products
 * @var array $selectedStore
 */
?>
<?php
$productCategories = [];
foreach ($products as $product) {
    $categoryName = trim((string)($product['category_name'] ?? ''));
    if ($categoryName !== '') {
        $productCategories[$categoryName] = true;
    }
}
?>
<section id="products"
         class="shop-products"
         aria-labelledby="products-heading"
         data-store-id="<?= (int)$selectedStore['id'] ?>">
    <div class="shop-section-heading">
        <div>
            <h2 id="products-heading" data-sesli><?= e($selectedStore['name']) ?> ürünleri</h2>
            <p>İhtiyacını seç, stoğu gör, kampüsten teslim al.</p>
            <?php /* Sesli Oku (K6): görünen ürünlerin adını, fiyatını ve stoğunu okur. */ include dirname(__DIR__, 2) . '/partials/sesli-oku.php'; ?>
        </div>
        <div class="text-end">
            <span id="shop-product-count" class="badge rounded-pill text-bg-light border"><?= count($products) ?> ürün</span>
            <div id="stock-sync-status" class="small text-muted mt-1" role="status" aria-live="polite">
                Stoklar 15 saniyede bir yenilenir.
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
                <i class="bi bi-search" aria-hidden="true"></i>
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
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5 text-muted">Bu kırtasiyede şu anda stokta olan ürün bulunmuyor.</div>
        </div>
    <?php endif; ?>
</section>
