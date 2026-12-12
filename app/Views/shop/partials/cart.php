<?php

declare(strict_types=1);

/**
 * Sepet şeridi: geniş ekranda ürünlerin sağında sabit durur, dar ekranda sağdan açılan paneldir
 * (Bootstrap offcanvas-lg). İçerik shop.js tarafından her sepet işleminden sonra yeniden çizilir;
 * kalem satırının tek kaynağı cart-item.php'dir (<template> da aynı dosyadan üretilir).
 *
 * @var array $cart
 * @var array $selectedStore
 * @var bool $canCheckout
 */
$hasItems = !empty($cart['items']);
?>
<aside id="cart" class="offcanvas-lg offcanvas-end shop-cart-panel" tabindex="-1" aria-labelledby="cart-heading">
<div class="shop-cart-inner">
    <div class="shop-cart-header">
        <div>
            <h2 id="cart-heading" class="h5 mb-0" tabindex="-1">Sepetim</h2>
            <small class="text-muted"><?= e($selectedStore['name']) ?></small>
        </div>
        <span id="cart-count-badge" class="badge rounded-pill text-bg-light border ms-auto"><?= (int)($cart['quantity'] ?? 0) ?> ürün</span>
        <button type="button" class="btn-close d-lg-none ms-2" data-bs-dismiss="offcanvas" data-bs-target="#cart" aria-label="Sepeti kapat"></button>
    </div>

    <div class="shop-cart-body">
        <ul id="cart-items" class="shop-cart-items" aria-label="Sepetteki ürünler">
            <?php foreach ($cart['items'] ?? [] as $cartItem): ?>
                <?php include __DIR__ . '/cart-item.php'; ?>
            <?php endforeach; ?>
        </ul>
        <p id="cart-empty" class="shop-cart-empty" <?= $hasItems ? 'hidden' : '' ?>>
            <i class="bi bi-bag" aria-hidden="true"></i>
            Sepetin boş. Ürün kartlarındaki <strong>Sepete ekle</strong> düğmesiyle başla.
        </p>
    </div>

    <div class="shop-cart-footer">
        <div id="cart-stock-warning" class="alert alert-warning small py-2 mb-2" role="status" <?= $hasItems && !$canCheckout ? '' : 'hidden' ?>>
            Stokta olmayan veya stoğu yetmeyen ürünleri azaltın ya da çıkarın.
        </div>
        <div class="d-flex justify-content-between align-items-baseline mb-2">
            <span class="text-muted">Sepet toplamı</span>
            <strong id="cart-total" class="fs-5"><?= number_format((float)($cart['total'] ?? 0), 2, ',', '.') ?> ₺</strong>
        </div>
        <button id="cart-checkout-open" class="btn btn-primary w-100" type="button" data-bs-toggle="modal" data-bs-target="#checkout-modal" <?= $canCheckout ? '' : 'disabled' ?>>
            <i class="bi bi-bag-check me-1" aria-hidden="true"></i> Siparişi tamamla
        </button>
    </div>

    <template id="cart-item-template">
        <?php $cartItem = null; include __DIR__ . '/cart-item.php'; ?>
    </template>
</div>
</aside>
