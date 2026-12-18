<?php

declare(strict_types=1);

/**
 * Öğrenci mağazası (/shop). Veri ShopController/ShopService'ten gelir; bölümler shop/partials altında.
 * Kampüsteki bütün kırtasiyelerin ürünleri tek listede, her kartta stokta olan en düşük fiyatla
 * gösterilir; ürün adı satıcı listesine (/shop/products/{id}) gider. Sepet sağda şerit olarak durur
 * (telefonda sağdan açılan panel) ve kırtasiyeye göre gruplanır. Sepet işlemleri shop.js ile
 * /api/v1/cart uçlarından sayfa yenilenmeden yapılır; JS yoksa formlar yine çalışır.
 * Stil public/assets/css/shop.css ve Defter teması (defter.css), davranış public/assets/js/shop.js (ES modülü).
 * Sayfanın başında karşılama ve kırtasiye seçimi (shop/partials/shop-welcome.php) durur.
 *
 * @var array $currentUser
 * @var list<array> $stores
 * @var array|null $selectedStore
 * @var list<array> $products
 * @var array $cart
 * @var list<array> $deliveryOptions
 * @var bool $canCheckout
 * @var string|null $flashSuccess
 * @var string|null $flashError
 */
$pageStyles = ['css/student.css', 'css/shop.css'];
$defterTheme = true;
$shellClass = 'shop-shell';
$pageModules = ['js/shop.js'];
include dirname(__DIR__) . '/partials/header.php';
?>

<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>
    <?php include dirname(__DIR__) . '/partials/flash.php'; ?>

    <?php if (!$stores): ?>
        <?php
        $emptyTitle = 'Üniversitende henüz kırtasiye yok';
        $emptyText = 'Kampüsüne bir kırtasiye katıldığında ürünleri burada görebilirsin.';
        $emptyIcon = 'icon-shop-window';
        include dirname(__DIR__) . '/partials/empty-state.php';
        ?>
    <?php else: ?>
        <div class="shop-layout">
            <div class="shop-main">
                <?php include __DIR__ . '/partials/shop-welcome.php'; ?>
                <?php include __DIR__ . '/partials/product-list.php'; ?>
            </div>
            <?php include __DIR__ . '/partials/cart.php'; ?>
        </div>

        <?php include __DIR__ . '/partials/checkout-form.php'; ?>
        <?php include __DIR__ . '/partials/cart-fab.php'; ?>
        <div id="shop-notice" class="shop-notice" role="status" aria-live="polite" hidden></div>
    <?php endif; ?>
<?php include dirname(__DIR__) . '/partials/page-end.php'; ?>
