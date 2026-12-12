<?php

declare(strict_types=1);

/**
 * Sepetteki bir ürün satırı: miktar güncelleme ve çıkarma formları.
 *
 * @var array $cartItem
 * @var array $selectedStore
 */
?>
<div class="d-flex flex-wrap align-items-center gap-3 py-3 border-bottom">
    <?php if (!empty($cartItem['image_url'])): ?>
        <img src="<?= e($cartItem['image_url']) ?>"
             alt=""
             width="64"
             height="64"
             class="rounded object-fit-contain bg-light p-1"
             loading="lazy"
             decoding="async">
    <?php else: ?>
        <div class="rounded bg-light d-flex align-items-center justify-content-center text-secondary shop-cart-thumb"
             aria-hidden="true">
            <i class="bi bi-image fs-4"></i>
        </div>
    <?php endif; ?>

    <div class="flex-grow-1">
        <div class="fw-semibold"><?= e($cartItem['name'] ?? '—') ?></div>
        <small class="text-muted">
            <?= number_format((float)$cartItem['sale_price'], 2, ',', '.') ?> ₺ ×
            <?= (int)$cartItem['quantity'] ?>
            <span class="js-cart-stock-warning <?= empty($cartItem['available']) || (int)$cartItem['quantity'] > (int)$cartItem['current_stock'] ? '' : 'd-none' ?>"
                  data-cart-stock-warning="<?= (int)$cartItem['id'] ?>">
                <?php if (empty($cartItem['available'])): ?>
                    · Ürün artık satışta değil
                <?php elseif ((int)$cartItem['quantity'] > (int)$cartItem['current_stock']): ?>
                    · Stok güncellendi (mevcut: <?= (int)$cartItem['current_stock'] ?>)
                <?php endif; ?>
            </span>
        </small>
    </div>

    <div class="fw-bold"><?= number_format((float)$cartItem['line_total'], 2, ',', '.') ?> ₺</div>

    <form action="<?= base_url('shop/cart/update') ?>" method="POST" class="d-flex gap-2 align-items-center">
        <?= \App\Helpers\Csrf::field() ?>
        <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
        <input type="hidden" name="product_id" value="<?= (int)$cartItem['id'] ?>">
        <label class="visually-hidden" for="cart-quantity-<?= (int)$cartItem['id'] ?>">Miktar: <?= e($cartItem['name'] ?? '—') ?></label>
        <input id="cart-quantity-<?= (int)$cartItem['id'] ?>"
               class="form-control form-control-sm text-end js-cart-quantity shop-cart-quantity"
               type="number"
               name="quantity"
               min="0"
               max="<?= (int)$cartItem['current_stock'] ?>"
               value="<?= (int)$cartItem['quantity'] ?>"
               data-saved-quantity="<?= (int)$cartItem['quantity'] ?>"
               data-stock-product-id="<?= (int)$cartItem['id'] ?>"
               data-price="<?= e((string)$cartItem['sale_price']) ?>">
        <button class="btn btn-outline-primary btn-sm" type="submit">Güncelle</button>
    </form>

    <form action="<?= base_url('shop/cart/remove') ?>" method="POST">
        <?= \App\Helpers\Csrf::field() ?>
        <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
        <input type="hidden" name="product_id" value="<?= (int)$cartItem['id'] ?>">
        <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="<?= e($cartItem['name'] ?? '—') ?> ürününü sepetten çıkar">
            <i class="bi bi-trash"></i>
        </button>
    </form>
</div>
