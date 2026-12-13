<?php

declare(strict_types=1);

/**
 * Siparişin teslimat bilgisi: Gel-Al'da teslim kodu (yalnızca öğrenci görür, kasada söyler),
 * kargoda firma, takip numarası ve tahmini teslim. Girilmemiş bilgi "—".
 *
 * @var array<string, mixed> $order
 */

use App\Enums\DeliveryType;
use App\Enums\OrderStatus;

$isShipping = ($order['delivery_type'] ?? null) === DeliveryType::Shipping->value;
$deliveryStatus = OrderStatus::tryFrom((string)($order['order_status'] ?? ''));
?>
<?php if ($isShipping): ?>
    <dl class="order-facts">
        <dt>Teslimat</dt>
        <dd>Kargo · <?= $order['shipping_fee'] !== null ? e(number_format((float)$order['shipping_fee'], 2, ',', '.')) . ' ₺' : '—' ?></dd>
        <dt>Kargo firması</dt>
        <dd><?= e($order['carrier'] ?? '—') ?></dd>
        <dt>Takip no</dt>
        <dd class="font-monospace"><?= e($order['tracking_no'] ?? '—') ?></dd>
        <?php if (!empty($order['estimated_delivery'])): ?>
            <dt>Tahmini teslim</dt>
            <dd><?= e(date('d.m.Y', strtotime((string)$order['estimated_delivery']))) ?></dd>
        <?php endif; ?>
    </dl>
<?php else: ?>
    <dl class="order-facts">
        <dt>Teslimat</dt>
        <dd>Kırtasiyeden Gel-Al</dd>
        <?php if ($deliveryStatus !== null && !$deliveryStatus->isFinal()): ?>
            <dt>Teslim kodu</dt>
            <dd><span class="pickup-code"><?= e($order['pickup_code'] ?? '—') ?></span></dd>
        <?php endif; ?>
    </dl>
    <?php if ($deliveryStatus !== null && !$deliveryStatus->isFinal()): ?>
        <p class="small text-muted mb-0">Siparişini alırken bu kodu kırtasiyeye söyle. Kodu kimseyle paylaşma.</p>
    <?php endif; ?>
<?php endif; ?>
<?php unset($isShipping, $deliveryStatus);
