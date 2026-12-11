<?php

declare(strict_types=1);

/**
 * Öğrenci mağazası (/shop). Veri ShopController/ShopService'ten gelir; bölümler shop/partials altında.
 * Stil public/assets/css/shop.css, davranış public/assets/js/shop.js (ES modülü).
 *
 * @var array $currentUser
 * @var list<array> $stores
 * @var array|null $selectedStore
 * @var list<array> $products
 * @var array $cart
 * @var list<array> $deliveryOptions
 * @var array|null $shopFlash
 */
$pageStyles = ['css/shop.css'];
$pageModules = ['js/shop.js'];
include dirname(__DIR__) . '/partials/header.php';
?>

<main id="main-content" class="container py-4 shop-shell">
    <?php include __DIR__ . '/partials/topbar.php'; ?>

    <?php include __DIR__ . '/partials/hero.php'; ?>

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
    <?php else: ?>
        <?php include __DIR__ . '/partials/store-list.php'; ?>

        <?php if ($selectedStore): ?>
            <?php
            $cartCanCheckout = !empty($cart['items']);
            foreach ($cart['items'] ?? [] as $cartItem) {
                if (
                    empty($cartItem['available']) ||
                    (int)$cartItem['quantity'] > (int)$cartItem['current_stock']
                ) {
                    $cartCanCheckout = false;
                }
            }
            $cartQuantity = (int)($cart['quantity'] ?? 0);
            ?>
            <?php include __DIR__ . '/partials/cart.php'; ?>

            <?php include __DIR__ . '/partials/product-list.php'; ?>

            <?php include __DIR__ . '/partials/cart-fab.php'; ?>
        <?php else: ?>
            <div class="alert alert-light border" role="status">Ürünleri görüntülemek için yukarıdan bir kırtasiye seçin.</div>
        <?php endif; ?>
    <?php endif; ?>
</main>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
