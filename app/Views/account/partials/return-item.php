<?php

declare(strict_types=1);

/**
 * Siparişin tek ürün satırı: ürün, adet ve tutar her siparişte görünür. Teslim edilmiş siparişte ayrıca iade durumu /
 * iade talebi formu ve puan / yorum (review-form.php) çıkar.
 *
 * @var array<string, mixed> $order
 * @var array<string, mixed> $item
 * @var string|null          $returnStatus Bu satır için açılmış iadenin durumu; yoksa null
 */

use App\Enums\OrderStatus;
use App\Helpers\Csrf;
use App\Services\ReturnService;

$orderId = (int)($order['id'] ?? 0);
$productId = (int)($item['product_id'] ?? 0);
$fieldId = 'return-reason-' . $orderId . '-' . $productId;
$isDelivered = ($order['order_status'] ?? null) === OrderStatus::Delivered->value;
?>
<li class="list-group-item d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
        <div class="fw-semibold"><?= e($item['product_name'] ?? '—') ?></div>
        <small class="text-muted">
            <?= e((string)(int)($item['quantity'] ?? 0)) ?> adet ·
            <?= e(number_format((float)($item['line_total'] ?? 0), 2, ',', '.')) ?> ₺
        </small>
    </div>
    <?php if ($isDelivered && $returnStatus !== null): ?>
        <?php $status = $returnStatus; $statusPrefix = 'İade: '; include dirname(__DIR__, 2) . '/partials/status-badge.php'; ?>
    <?php elseif ($isDelivered): ?>
        <details class="return-request">
            <summary class="btn btn-sm btn-outline-danger">İade talebi</summary>
            <form method="POST" action="<?= e(base_url('account/orders/' . $orderId . '/returns')) ?>" class="mt-2">
                <?= Csrf::field() ?>
                <input type="hidden" name="product_id" value="<?= e((string)$productId) ?>">
                <label for="<?= e($fieldId) ?>" class="form-label small mb-1">İade nedeni</label>
                <textarea id="<?= e($fieldId) ?>" name="reason" class="form-control form-control-sm" rows="2"
                          maxlength="<?= e((string)ReturnService::REASON_MAX_LENGTH) ?>" required></textarea>
                <small class="text-muted d-block mt-1">İade bu satırdaki ürünlerin tamamını kapsar.</small>
                <button type="submit" class="btn btn-sm btn-danger mt-2">Talebi gönder</button>
            </form>
        </details>
    <?php endif; ?>
    <?php if ($isDelivered): ?>
        <div class="w-100">
            <?php include __DIR__ . '/review-form.php'; ?>
        </div>
    <?php endif; ?>
</li>
