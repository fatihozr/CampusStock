<?php

declare(strict_types=1);

/**
 * KAdmin panosu: bugünkü siparişler (DashboardService::storeOverview, "Hazırlanıyor" olanlar önce).
 *
 * @var list<array<string, mixed>> $todayOrders
 * @var int $selectedStoreId
 */
$waitingCount = count(array_filter($todayOrders, static fn (array $o): bool => $o['order_status'] === \App\Enums\OrderStatus::Preparing->value));
?>
<section class="ds-card h-100" aria-labelledby="today-orders-heading">
    <div class="ds-card-header">
        <h2 id="today-orders-heading" class="ds-card-title">Bugünkü siparişler <span class="badge bg-primary ms-1"><?= e((string)count($todayOrders)) ?></span></h2>
        <a href="<?= e(base_url('orders?store_id=' . (int)$selectedStoreId)) ?>" class="ds-btn ds-btn-secondary">Tüm siparişler</a>
    </div>
    <div class="ds-card-body">
        <?php if ($todayOrders === []): ?>
            <?php
            $emptyTitle = 'Bugün sipariş gelmedi';
            $emptyText = 'Öğrenciler sipariş verdiğinde burada görünür.';
            $emptyIcon = 'bi-receipt';
            include dirname(__DIR__, 2) . '/partials/empty-state.php';
            ?>
        <?php else: ?>
            <?php if ($waitingCount > 0): ?>
                <p class="small mb-2"><strong><?= e((string)$waitingCount) ?></strong> sipariş hazırlanmayı bekliyor.</p>
            <?php endif; ?>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th scope="col">Sipariş</th><th scope="col">Öğrenci</th><th scope="col">Saat</th><th scope="col">Durum</th><th scope="col" class="text-end">Tutar</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($todayOrders as $order): ?>
                            <tr>
                                <td><a href="<?= e(base_url('orders/detail?id=' . (int)$order['id'] . '&store_id=' . (int)$selectedStoreId)) ?>" class="fw-semibold text-decoration-none"><?= e($order['order_no']) ?></a></td>
                                <td><?= e($order['student_name'] ?? '—') ?></td>
                                <td class="text-nowrap"><?= e(!empty($order['created_at']) ? date('H:i', (int)strtotime((string)$order['created_at'])) : '—') ?></td>
                                <td><?php $status = $order['order_status']; include dirname(__DIR__, 2) . '/partials/status-badge.php'; ?></td>
                                <td class="text-end text-nowrap"><?= e(number_format((float)$order['total_amount'], 2, ',', '.')) ?> ₺</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</section>
