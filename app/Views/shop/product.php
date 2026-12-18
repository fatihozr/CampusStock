<?php

declare(strict_types=1);

/**
 * Ürün detayı (/shop/products/{id}): ürün bilgisi ve ürünü stokta tutan kampüs kırtasiyeleri,
 * fiyata göre artan sırada, fiyat ve stokla. Stoğu 0 olan kırtasiye listelenmez. Her satırdan
 * ürün o kırtasiyeden sepete eklenir; sepet sağda, mağaza sayfasındakiyle aynıdır.
 * Veri ShopController::product → ShopService::productDetail'den gelir.
 *
 * @var array $currentUser
 * @var array $product id, name, description, category_name, image_url
 * @var list<array{store_id: int, store_name: string, store_address: ?string, price: float, stock: int}> $offers
 * @var array $cart
 * @var list<array> $deliveryOptions
 * @var bool $canCheckout
 * @var string|null $flashSuccess
 * @var string|null $flashError
 * @var array{average: ?float, count: int, reviews: list<array<string, mixed>>}|null $reviews null: okunamadı
 */
$pageStyles = ['css/student.css', 'css/shop.css'];
$defterTheme = true;
$shellClass = 'shop-shell';
$pageModules = ['js/shop.js'];
$returnProductId = (int)$product['id'];
$imageUrl = trim((string)$product['image_url']);
$cartQuantities = [];
foreach ($cart['groups'] ?? [] as $cartGroup) {
    foreach ($cartGroup['items'] as $cartLine) {
        $cartQuantities[(int)$cartLine['id'] . ':' . (int)$cartGroup['store_id']] = (int)$cartLine['quantity'];
    }
}
include dirname(__DIR__) . '/partials/header.php';
?>

<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>
    <?php include dirname(__DIR__) . '/partials/flash.php'; ?>

    <div class="shop-layout">
        <div class="shop-main">
            <nav aria-label="Konum" class="mb-3">
                <ol class="breadcrumb mb-0">
                    <li class="breadcrumb-item"><a href="<?= e(base_url('shop')) ?>">Kampüs mağazası</a></li>
                    <li class="breadcrumb-item active" aria-current="page"><?= e($product['name']) ?></li>
                </ol>
            </nav>

            <article class="card shop-detail mb-4">
                <span class="defter-bant" aria-hidden="true"></span>
                <div class="row g-0">
                    <div class="col-12 col-md-4">
                        <div class="shop-product-image-frame shop-detail-image rounded-start overflow-hidden">
                            <?php if ($imageUrl !== ''): ?>
                                <img src="<?= e($imageUrl) ?>" alt="<?= e($product['name']) ?>" class="w-100 h-100 object-fit-contain p-3 js-product-image" loading="lazy" decoding="async">
                                <div class="d-none w-100 h-100 align-items-center justify-content-center text-secondary js-product-image-fallback" aria-hidden="true">
                                    <i class="icon icon-image fs-1"></i>
                                </div>
                            <?php else: ?>
                                <div class="d-flex w-100 h-100 align-items-center justify-content-center text-secondary" aria-hidden="true">
                                    <i class="icon icon-image fs-1"></i>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="col-12 col-md-8">
                        <div class="card-body">
                            <small class="text-uppercase fw-semibold text-muted"><?= e($product['category_name'] ?? '—') ?></small>
                            <h1 class="h3 mt-1" data-sesli><?= e($product['name']) ?></h1>
                            <p class="text-muted mb-0"><?= e($product['description'] ?? '—') ?></p>
                        </div>
                    </div>
                </div>
            </article>

            <section aria-labelledby="offers-heading">
                <div class="shop-section-heading">
                    <div>
                        <h2 id="offers-heading">Bu ürünü satan kırtasiyeler</h2>
                        <p>Kampüsündeki kırtasiyeler, fiyata göre artan sırada.</p>
                    </div>
                    <?php /* Sesli Oku (K6): satıcıların adını, fiyatını ve stoğunu okur. */ include dirname(__DIR__) . '/partials/sesli-oku.php'; ?>
                </div>

                <?php if ($offers): ?>
                    <ol class="shop-offers">
                        <?php foreach ($offers as $index => $offer): ?>
                            <?php
                            $storeId = (int)$offer['store_id'];
                            $stock = (int)$offer['stock'];
                            $price = number_format((float)$offer['price'], 2, ',', '.');
                            ?>
                            <li class="shop-offer <?= $index === 0 ? 'is-lowest' : '' ?>">
                                <div class="shop-offer-info">
                                    <div class="shop-offer-name" data-sesli>
                                        <?= e($offer['store_name']) ?>
                                        <?php if ($index === 0 && count($offers) > 1): ?>
                                            <span class="badge shop-offer-badge">En uygun</span>
                                        <?php endif; ?>
                                    </div>
                                    <small class="text-muted"><?= e($offer['store_address'] ?? '—') ?></small>
                                </div>
                                <div class="shop-offer-numbers">
                                    <span class="shop-product-price" data-sesli data-sesli-metin="<?= e($price) ?> Türk lirası"><?= e($price) ?> ₺</span>
                                    <span class="badge shop-stock-status" data-sesli data-sesli-metin="Stok <?= $stock ?> adet">Stok: <?= $stock ?></span>
                                </div>
                                <div class="shop-offer-action">
                                    <?php
                                    $productId = (int)$product['id'];
                                    $productName = (string)$product['name'];
                                    $inCart = (int)($cartQuantities[$productId . ':' . $storeId] ?? 0);
                                    include __DIR__ . '/partials/cart-controls.php';
                                    ?>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                <?php else: ?>
                    <?php
                    $emptyTitle = 'Bu ürün kampüsünde şu anda stokta yok';
                    $emptyText = 'Kırtasiyeler stok girdiğinde burada görünür. Mağazadaki diğer ürünlere bakabilirsin.';
                    $emptyIcon = 'icon-box-seam';
                    $emptyActionUrl = 'shop';
                    $emptyActionLabel = 'Mağazaya dön';
                    include dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                <?php endif; ?>
            </section>

            <?php include __DIR__ . '/partials/product-reviews.php'; ?>
        </div>
        <?php include __DIR__ . '/partials/cart.php'; ?>
    </div>

    <?php include __DIR__ . '/partials/checkout-form.php'; ?>
    <?php include __DIR__ . '/partials/cart-fab.php'; ?>
    <div id="shop-notice" class="shop-notice" role="status" aria-live="polite" hidden></div>
<?php include dirname(__DIR__) . '/partials/page-end.php'; ?>
