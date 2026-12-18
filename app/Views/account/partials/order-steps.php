<?php

declare(strict_types=1);

/**
 * Öğrencinin siparişindeki adımlar (OrderStatus::studentSteps). Şu anki adım aria-current="step" taşır;
 * durum renkle birlikte metinle de söylenir. İptal edilen siparişte adım yerine uyarı çizilir.
 *
 * @var array<string, mixed> $order
 */

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;

$stepStatus = OrderStatus::tryFrom((string)($order['order_status'] ?? ''));
$steps = $stepStatus?->studentSteps(($order['delivery_type'] ?? null) === DeliveryType::Shipping->value) ?? [];
$stepStateText = ['done' => 'tamamlandı', 'current' => 'şu an', 'todo' => 'sırada'];
?>
<?php if ($stepStatus === OrderStatus::Cancelled): ?>
    <p class="order-cancelled mb-0" role="note"><i class="icon icon-x-circle me-1" aria-hidden="true"></i>Bu sipariş iptal edildi.</p>
<?php elseif ($steps !== []): ?>
    <ol class="order-steps" aria-label="<?= e(($order['order_no'] ?? 'Sipariş') . ' adımları') ?>">
        <?php foreach ($steps as $step): ?>
            <li class="order-step order-step-<?= e($step['state']) ?>"<?= $step['state'] === 'current' ? ' aria-current="step"' : '' ?>>
                <span class="order-step-dot" aria-hidden="true"><?php if ($step['state'] === 'done'): ?><i class="icon icon-check-lg"></i><?php endif; ?></span>
                <span class="order-step-label"><?= e($step['label']) ?><span class="visually-hidden"> (<?= e($stepStateText[$step['state']]) ?>)</span></span>
            </li>
        <?php endforeach; ?>
    </ol>
<?php else: ?>
    <p class="text-muted small mb-0">Sipariş durumu: —</p>
<?php endif; ?>
<?php unset($stepStatus, $steps, $stepStateText, $step);
