<?php

declare(strict_types=1);

/**
 * Sipariş penceresi (sepet şeridindeki "Siparişi tamamla" açar): teslimat türü, ödeme yöntemi,
 * demo kart alanları ve ödenecek tutar. Tutarlar ve kargo ücreti sunucudan (ShopService::deliveryOptions)
 * gelir; sepet değişince shop.js bunları /api/v1/cart yanıtındaki değerlerle günceller.
 *
 * @var int|null $returnProductId ürün detayındaysa hata olursa dönülecek ürün
 * @var list<array> $deliveryOptions
 * @var bool $canCheckout
 */
?>
<div class="modal fade" id="checkout-modal" tabindex="-1" aria-labelledby="checkout-modal-title" aria-hidden="true">
<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable modal-fullscreen-sm-down">
<form id="checkout-form" action="<?= e(base_url('shop/checkout')) ?>" method="POST" class="modal-content">
    <div class="modal-header">
        <h2 class="modal-title h5" id="checkout-modal-title">Siparişi tamamla</h2>
        <button type="button" class="btn-close" data-ui-dismiss="modal" aria-label="Kapat"></button>
    </div>
    <?= \App\Helpers\Csrf::field() ?>
    <?php if (!empty($returnProductId)): ?><input type="hidden" name="return_product_id" value="<?= (int)$returnProductId ?>"><?php endif; ?>
    <input type="hidden" name="demo_payment_confirmed" id="demo-payment-confirmed" value="0">
    <input type="hidden" name="card_last4" id="demo-card-last4" value="">
    <div class="modal-body">
        <fieldset class="mb-4">
            <legend class="h6 fw-bold mb-3">Teslimat</legend>
            <div class="row g-3">
                <?php foreach ($deliveryOptions as $index => $option): ?>
                    <div class="col-12 col-md-6">
                        <label class="card h-100 p-3">
                            <span class="d-flex gap-2 align-items-start">
                                <input class="form-check-input mt-1" type="radio" name="delivery_type"
                                       value="<?= e($option['type']) ?>"
                                       data-checkout-total="<?= e(number_format($option['total'], 2, ',', '.')) ?> ₺"
                                       <?= $index === 0 ? 'checked' : '' ?> required>
                                <span>
                                    <span class="fw-semibold d-block"><?= e($option['label']) ?></span>
                                    <small class="text-muted">
                                        <?php if ($option['type'] === \App\Enums\DeliveryType::Pickup->value): ?>
                                            Her kırtasiyeden siparişini kendi Gel-Al koduyla teslim al. Ücretsiz.
                                        <?php else: ?>
                                            <span data-delivery-fee="<?= e($option['type']) ?>"><?= $option['fee'] > 0 ? 'Kargo ücreti ' . e(number_format($option['fee'], 2, ',', '.')) . ' ₺.' : 'Bu siparişte kargo ücretsiz.' ?></span>
                                            Kargo ücreti her kırtasiyenin siparişi için ayrı hesaplanır; <?= e(number_format(\App\Enums\DeliveryType::FREE_SHIPPING_THRESHOLD, 2, ",", ".")) ?> ₺ ve üstü siparişlerde ücretsiz.
                                        <?php endif; ?>
                                    </small>
                                </span>
                            </span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset>
        <legend class="h6 fw-bold mb-3">Ödeme yöntemi</legend>
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="card h-100 p-3">
                    <span class="d-flex gap-2 align-items-start">
                        <input class="form-check-input mt-1" type="radio" name="payment_method" value="<?= e(\App\Enums\PaymentMethod::PayOnDelivery->value) ?>" checked required>
                        <span>
                            <span class="fw-semibold d-block">Teslimde öde</span>
                            <small class="text-muted">Gel-Al'da kırtasiyede, kargoda kapıda ödersin.</small>
                        </span>
                    </span>
                </label>
            </div>
            <div class="col-12 col-md-6">
                <label class="card h-100 p-3">
                    <span class="d-flex gap-2 align-items-start">
                        <input class="form-check-input mt-1" type="radio" name="payment_method" value="<?= e(\App\Enums\PaymentMethod::CardDemo->value) ?>" required>
                        <span>
                            <span class="fw-semibold d-block">Kartla ödeme (Demo)</span>
                            <small class="text-muted">Gerçek tahsilat yapılmaz.</small>
                        </span>
                    </span>
                </label>
            </div>
        </div>
        </fieldset>

        <div id="demo-card-fields" class="d-none mt-3">
            <div class="alert alert-warning small" role="note">
                Demo ekranıdır: gerçek kart bilgisi girmeyin. Kart numarası ve güvenlik kodu sunucuya gönderilmez; yalnızca kart üzerindeki ad ve kartın son 4 hanesi kaydedilir.
            </div>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label" for="demo-cardholder">Kart üzerindeki ad</label>
                    <input id="demo-cardholder" class="form-control" type="text" name="card_holder" maxlength="100" autocomplete="off">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="demo-card-number">Kart numarası</label>
                    <input id="demo-card-number" class="form-control" type="text" inputmode="numeric" maxlength="23" autocomplete="off" pattern="[ ]*([0-9][ ]*){4,}" title="En az 4 rakam girin.">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="demo-card-expiry">Son kullanma</label>
                    <input id="demo-card-expiry" class="form-control" type="text" inputmode="numeric" maxlength="5" placeholder="AA/YY" autocomplete="off">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="demo-card-cvc">Güvenlik kodu</label>
                    <input id="demo-card-cvc" class="form-control" type="password" inputmode="numeric" maxlength="4" autocomplete="off">
                </div>
            </div>
        </div>

    </div>
    <div class="modal-footer justify-content-between">
        <div class="fw-bold">Ödenecek tutar: <span id="checkout-total" aria-live="polite"><?= e(number_format((float)($deliveryOptions[0]['total'] ?? 0), 2, ',', '.')) ?> ₺</span></div>
        <button id="checkout-submit" class="btn btn-primary" type="submit" <?= $canCheckout ? '' : 'disabled' ?>>
            <i class="icon icon-bag-check me-1" aria-hidden="true"></i> Siparişi ver
        </button>
    </div>
</form>
</div>
</div>
