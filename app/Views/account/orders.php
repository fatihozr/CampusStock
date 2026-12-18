<?php

declare(strict_types=1);

/**
 * Öğrencinin siparişleri (AccountController::orders). Her sipariş bir kart: adımlar, teslimat (Gel-Al kodu
 * ya da kargo bilgisi), ödeme ve teslim edilen siparişte ürün satırları (iade).
 *
 * @var list<array<string, mixed>>               $orders
 * @var array<int, array<int, string>>           $returnStatuses sipariş => ürün => iade durumu
 * @var array{type?: string, message?: string}|null $ordersFlash
 */

$pageStyles = ['css/student.css'];
$defterTheme = true;
include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>
        <div class="container-fluid p-0">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1">Siparişlerim</h1>
                    <p class="text-muted mb-0">Siparişinin hangi adımda olduğunu, teslim kodunu ve kargo bilgisini buradan takip edebilirsin.</p>
                </div>
                <a class="btn btn-primary" href="<?= e(base_url('shop')) ?>">
                    <i class="icon icon-bag me-1" aria-hidden="true"></i> Mağazaya dön
                </a>
            </div>

            <?php if (!empty($ordersFlash)): ?>
                <?php $flashType = in_array($ordersFlash['type'] ?? '', ['success', 'warning', 'danger', 'info'], true) ? $ordersFlash['type'] : 'info'; ?>
                <div class="alert alert-<?= e($flashType) ?>" role="<?= $flashType === 'danger' ? 'alert' : 'status' ?>"><?= e($ordersFlash['message'] ?? '') ?></div>
            <?php endif; ?>

            <?php if ($orders): ?>
                <div class="order-list">
                    <?php foreach ($orders as $order): ?>
                        <?php $titleId = 'order-title-' . (int)($order['id'] ?? 0); ?>
                        <article id="order-<?= e((string)(int)($order['id'] ?? 0)) ?>" class="card border-0 shadow-sm order-card" aria-labelledby="<?= e($titleId) ?>">
                            <header class="order-card-header">
                                <div>
                                    <h2 id="<?= e($titleId) ?>" class="h6 fw-bold mb-1"><?= e($order['order_no'] ?? ('#' . ($order['id'] ?? ''))) ?></h2>
                                    <p class="small text-muted mb-0">
                                        <?= e($order['store_name'] ?? '—') ?> ·
                                        <?= !empty($order['created_at']) ? e(date('d.m.Y H:i', strtotime((string)$order['created_at']))) : '—' ?>
                                    </p>
                                </div>
                                <div class="text-end">
                                    <?php $status = $order['order_status'] ?? null; include dirname(__DIR__) . '/partials/status-badge.php'; ?>
                                    <div class="fw-bold mt-1"><?= e(number_format((float)($order['final_amount'] ?? $order['total_amount'] ?? 0), 2, ',', '.')) ?> ₺</div>
                                </div>
                            </header>

                            <div class="card-body">
                                <?php include __DIR__ . '/partials/order-steps.php'; ?>

                                <div class="order-card-details">
                                    <?php include __DIR__ . '/partials/order-delivery.php'; ?>
                                    <dl class="order-facts">
                                        <dt>Ödeme</dt>
                                        <dd><?= e($order['payment_method'] ?? '—') ?> · <?= e($order['payment_status'] ?? '—') ?></dd>
                                    </dl>
                                </div>

                                <?php if (!empty($order['items'])): ?>
                                    <ul class="list-group list-group-flush mt-3" aria-label="<?= e(($order['order_no'] ?? '') . ' ürünleri') ?>">
                                        <?php foreach ($order['items'] as $item): ?>
                                            <?php
                                            $returnStatus = $returnStatuses[(int)$order['id']][(int)($item['product_id'] ?? 0)] ?? null;
                                            include __DIR__ . '/partials/return-item.php';
                                            ?>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <section class="card border-0 shadow-sm">
                    <?php
                    $emptyTitle = 'Henüz siparişin yok';
                    $emptyText = 'Mağazadan ürün ekleyip siparişini tamamladığında burada görünür.';
                    $emptyIcon = 'icon-receipt';
                    $emptyActionUrl = 'shop';
                    $emptyActionLabel = 'Mağazaya git';
                    include dirname(__DIR__) . '/partials/empty-state.php';
                    ?>
                </section>
            <?php endif; ?>
        </div>
<?php include dirname(__DIR__) . '/partials/page-end.php'; ?>
