<?php

declare(strict_types=1);

/**
 * Öğrenci mağazası (/shop). Veri ShopController/ShopService'ten gelir; bölümler shop/partials altında.
 * Ürünler solda, sepet sağda şerit olarak durur (telefonda sağdan açılan panel). Sepet işlemleri
 * shop.js ile /api/v1/cart uçlarından sayfa yenilenmeden yapılır; JS yoksa formlar yine çalışır.
 * Stil public/assets/css/shop.css, davranış public/assets/js/shop.js (ES modülü).
 *
 * @var array $currentUser
 * @var list<array> $stores
 * @var array|null $selectedStore
 * @var list<array> $products
 * @var array $cart
 * @var list<array> $deliveryOptions
 * @var bool $canCheckout
 * @var array|null $shopFlash
 */
$pageStyles = ['css/shop.css'];
$pageModules = ['js/shop.js'];
include dirname(__DIR__) . '/partials/header.php';
?>

<main id="main-content" class="container-fluid py-4 shop-shell">
    <?php include __DIR__ . '/partials/topbar.php'; ?>

    <?php if (!empty($shopFlash)): ?>
        <div class="alert alert-<?= e($shopFlash['type'] ?? 'info') ?> alert-dismissible fade show" role="status">
            <?= e($shopFlash['message'] ?? '') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
        </div>
    <?php endif; ?>

    <?php if (empty($currentUser['university_id'])): ?>
        <div class="alert alert-info" role="status">
            Sipariş verebilmek için hesabınıza üniversite bilgisi tanımlanmalıdır.
        </div>
    <?php elseif (!$stores): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5 text-muted">Üniversitenize bağlı aktif kırtasiye bulunamadı.</div>
        </div>
    <?php elseif (!$selectedStore): ?>
        <?php include __DIR__ . '/partials/store-list.php'; ?>
    <?php else: ?>
        <?php $cartQuantities = array_map(fn (array $item): int => (int)$item['quantity'], $cart['items'] ?? []); ?>
        <div class="shop-layout">
            <div class="shop-main">
                <?php include __DIR__ . '/partials/store-list.php'; ?>
                <?php include __DIR__ . '/partials/product-list.php'; ?>
            </div>
            <?php include __DIR__ . '/partials/cart.php'; ?>
        </div>

        <?php include __DIR__ . '/partials/checkout-form.php'; ?>
        <?php include __DIR__ . '/partials/cart-fab.php'; ?>
        <div id="shop-notice" class="shop-notice" role="status" aria-live="polite" hidden></div>
    <?php endif; ?>
</main>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
