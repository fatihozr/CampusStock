<?php

declare(strict_types=1);

/**
 * Sepet bölümü: öğrencinin seçili kırtasiyedeki sepeti ve sipariş özeti.
 *
 * @var array $cart
 * @var array $selectedStore
 * @var list<array> $deliveryOptions
 * @var bool $cartCanCheckout
 */
?>
<section id="cart" class="shop-cart-section" aria-labelledby="cart-heading">
    <div class="shop-section-heading">
        <div>
            <h2 id="cart-heading">Sepetim</h2>
            <p><?= e($selectedStore['name']) ?> · Siparişini gözden geçir</p>
        </div>
        <span class="badge rounded-pill text-bg-light border"><?= (int)($cart['quantity'] ?? 0) ?> ürün</span>
    </div>

    <?php if (!empty($cart['items'])): ?>
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <?php foreach ($cart['items'] as $cartItem): ?>
                    <?php include __DIR__ . '/cart-item.php'; ?>
                <?php endforeach; ?>

                <div id="cart-unsaved-warning" class="alert alert-info mt-3 mb-0 d-none" role="status">
                    Miktar değişikliklerini sipariş vermeden önce Güncelle düğmesiyle kaydet.
                </div>
                <div class="d-flex justify-content-end pt-3">
                    <div class="fw-bold">Sepet toplamı: <span id="cart-total"><?= number_format((float)($cart['total'] ?? 0), 2, ',', '.') ?> ₺</span></div>
                </div>
            </div>
        </div>

        <div id="cart-stock-warning" class="alert alert-warning <?= $cartCanCheckout ? 'd-none' : '' ?>" role="status">
            Sipariş vermeden önce stokta olmayan veya miktarı fazla olan ürünleri sepetten çıkarın ya da miktarını güncelleyin.
        </div>

        <?php include __DIR__ . '/checkout-form.php'; ?>
    <?php else: ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-4 text-muted">Bu kırtasiye için sepetin boş. Ürün kartlarından sepete ekleyebilirsin.</div>
        </div>
    <?php endif; ?>
</section>
