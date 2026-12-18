<?php

declare(strict_types=1);

/**
 * Sepet şeridi: geniş ekranda ürünlerin sağında sabit durur, dar ekranda sağdan açılan paneldir
 * (offcanvas-lg: base.css, açma/kapama ui.js). Kalemler kırtasiyeye göre gruplanır; her grup ayrı sipariş olur.
 * İçerik shop.js tarafından her sepet işleminden sonra yeniden çizilir; grubun tek kaynağı
 * cart-group.php, kalemin tek kaynağı cart-item.php'dir (<template>'ler de aynı dosyalardan üretilir).
 *
 * @var array $cart ShopService::cartState() sepeti: groups, total, quantity
 * @var bool $canCheckout
 * @var int|null $returnProductId ürün detayındaysa JS yokken formların döneceği ürün
 */
$hasItems = !empty($cart['groups']);
$groupCount = count($cart['groups'] ?? []);
?>
<aside id="cart" class="offcanvas-lg offcanvas-end shop-cart-panel" tabindex="-1" aria-labelledby="cart-heading">
<div class="shop-cart-inner">
    <div class="shop-cart-header">
        <div>
            <h2 id="cart-heading" class="h5 mb-0" tabindex="-1">Sepetim</h2>
            <small id="cart-store-count" class="text-muted" <?= $groupCount > 1 ? '' : 'hidden' ?>><?= $groupCount ?> kırtasiye, her biri ayrı sipariş</small>
        </div>
        <span id="cart-count-badge" class="badge rounded-pill text-bg-light border ms-auto"><?= (int)($cart['quantity'] ?? 0) ?> ürün</span>
        <button type="button" class="btn-close d-lg-none ms-2" data-ui-dismiss="offcanvas" data-ui-target="#cart" aria-label="Sepeti kapat"></button>
    </div>

    <div class="shop-cart-body">
        <div id="cart-groups">
            <?php foreach ($cart['groups'] ?? [] as $cartGroup): ?>
                <?php include __DIR__ . '/cart-group.php'; ?>
            <?php endforeach; ?>
        </div>
        <p id="cart-empty" class="shop-cart-empty" <?= $hasItems ? 'hidden' : '' ?>>
            <i class="icon icon-bag" aria-hidden="true"></i>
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
        <button id="cart-checkout-open" class="btn btn-primary w-100" type="button" data-ui-toggle="modal" data-ui-target="#checkout-modal" <?= $canCheckout ? '' : 'disabled' ?>>
            <i class="icon icon-bag-check me-1" aria-hidden="true"></i> Siparişi tamamla
        </button>
    </div>

    <template id="cart-group-template">
        <?php $cartGroup = null; include __DIR__ . '/cart-group.php'; ?>
    </template>
    <template id="cart-item-template">
        <?php $cartItem = null; $cartItemStoreId = 0; include __DIR__ . '/cart-item.php'; ?>
    </template>
</div>
</aside>
