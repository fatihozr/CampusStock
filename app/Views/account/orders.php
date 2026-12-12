<?php

declare(strict_types=1);

include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content" id="main-content">
        <div class="container-fluid p-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1">Siparişlerim</h1>
                    <p class="text-muted mb-0">Sipariş ve ödeme durumlarını buradan takip edebilirsin.</p>
                </div>
                <a class="btn btn-primary" href="<?= base_url('shop') ?>">
                    <i class="bi bi-bag me-1"></i> Mağazaya dön
                </a>
            </div>

            <?php if (!empty($ordersFlash)): ?>
                <?php $flashType = in_array($ordersFlash['type'] ?? '', ['success', 'warning', 'danger', 'info'], true) ? $ordersFlash['type'] : 'info'; ?>
                <div class="alert alert-<?= e($flashType) ?>" role="status"><?= e($ordersFlash['message'] ?? '') ?></div>
            <?php endif; ?>

            <section class="card border-0 shadow-sm" aria-label="Sipariş geçmişi">
                <?php if ($orders): ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Sipariş</th>
                                    <th>Kırtasiye</th>
                                    <th>Sipariş durumu</th>
                                    <th>Ödeme</th>
                                    <th>Teslimat</th>
                                    <th>Tarih</th>
                                    <th class="text-end">Tutar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($order['order_no'] ?? ('#' . ($order['id'] ?? ''))) ?></td>
                                        <td><?= e($order['store_name'] ?? '—') ?></td>
                                        <td><?php $status = $order['order_status'] ?? null; include dirname(__DIR__) . '/partials/status-badge.php'; ?></td>
                                        <td>
                                            <div><?= e($order['payment_method'] ?? '—') ?></div>
                                            <small class="text-muted"><?= e($order['payment_status'] ?? '—') ?></small>
                                        </td>
                                        <td>
                                            <?php if (($order['delivery_type'] ?? null) === \App\Enums\DeliveryType::Shipping->value): ?>
                                                <div>Kargo</div>
                                                <small class="text-muted">Ücret: <?= $order['shipping_fee'] !== null ? e(number_format((float)$order['shipping_fee'], 2, ',', '.')) . ' ₺' : '—' ?></small>
                                            <?php else: ?>
                                                <div>Gel-Al</div>
                                                <small class="text-muted">Kod: <?= e($order['pickup_code'] ?? '—') ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= !empty($order['created_at']) ? e(date('d.m.Y H:i', strtotime($order['created_at']))) : '—' ?></td>
                                        <td class="text-end"><?= number_format((float)($order['final_amount'] ?? $order['total_amount'] ?? 0), 2, ',', '.') ?> ₺</td>
                                    </tr>
                                    <?php if (!empty($order['items'])): ?>
                                        <tr>
                                            <td colspan="7" class="bg-light-subtle">
                                                <ul class="list-group list-group-flush" aria-label="<?= e(($order['order_no'] ?? '') . ' ürünleri') ?>">
                                                    <?php foreach ($order['items'] as $item): ?>
                                                        <?php
                                                        $returnStatus = $returnStatuses[(int)$order['id']][(int)($item['product_id'] ?? 0)] ?? null;
                                                        include __DIR__ . '/partials/return-item.php';
                                                        ?>
                                                    <?php endforeach; ?>
                                                </ul>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="card-body text-center py-5">
                        <i class="bi bi-receipt display-5 text-muted"></i>
                        <p class="text-muted mt-3 mb-0">Henüz siparişin bulunmuyor.</p>
                    </div>
                <?php endif; ?>
            </section>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
