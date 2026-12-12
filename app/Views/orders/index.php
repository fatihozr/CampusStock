<?php

declare(strict_types=1);

/**
 * @var list<array<string, mixed>>       $orders
 * @var list<\App\Enums\OrderStatus>     $statuses
 * @var string|null                      $selectedStatus
 * @var int|null                         $selectedStore
 * @var list<array<string, mixed>>       $assignedStores
 */

include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content" id="main-content">
        <div class="container-fluid p-0">
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-1 text-dark">Siparişler</h1>
                <p class="text-muted mb-0">Öğrenci siparişleri. Durumu değiştirmek için siparişin detayına gidin.</p>
            </div>

            <?php if (!empty($_SESSION['flash_message'])): ?>
                <?php $flashType = in_array($_SESSION['flash_type'] ?? '', ['success', 'danger', 'warning', 'info'], true) ? $_SESSION['flash_type'] : 'info'; ?>
                <div class="alert alert-<?= e($flashType) ?> alert-dismissible fade show" role="status">
                    <?= e($_SESSION['flash_message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
                <?php unset($_SESSION['flash_message'], $_SESSION['flash_type']); ?>
            <?php endif; ?>

            <form method="GET" action="<?= e(base_url('orders')) ?>" class="row g-2 align-items-end mb-4">
                <?php if (count($assignedStores) > 1): ?>
                    <div class="col-md-4">
                        <label for="store_id" class="form-label fw-semibold">Kırtasiye</label>
                        <select class="form-select" id="store_id" name="store_id">
                            <?php foreach ($assignedStores as $assignedStore): ?>
                                <option value="<?= e((string)(int)$assignedStore['id']) ?>" <?= (int)$assignedStore['id'] === (int)$selectedStore ? 'selected' : '' ?>>
                                    <?= e($assignedStore['name'] ?? '—') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php elseif ($selectedStore !== null): ?>
                    <input type="hidden" name="store_id" value="<?= e((string)$selectedStore) ?>">
                <?php endif; ?>
                <div class="col-md-4">
                    <label for="status" class="form-label fw-semibold">Durum</label>
                    <select class="form-select" id="status" name="status">
                        <option value="">Tümü</option>
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= e($status->value) ?>" <?= $status->value === $selectedStatus ? 'selected' : '' ?>><?= e($status->value) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary w-100">Filtrele</button>
                </div>
            </form>

            <div class="card border-0 shadow-sm">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Sipariş</th>
                                <th>Tarih</th>
                                <th>Öğrenci</th>
                                <th>Kırtasiye</th>
                                <th>Ödeme</th>
                                <th>Durum</th>
                                <th class="text-end">Tutar</th>
                                <th><span class="visually-hidden">İşlem</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($orders)): ?>
                                <tr><td colspan="8" class="text-center py-4 text-muted">Sipariş bulunamadı.</td></tr>
                            <?php else: ?>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($order['order_no'] ?? '—') ?></td>
                                        <td class="small text-muted"><?= e(!empty($order['created_at']) ? date('d.m.Y H:i', strtotime((string)$order['created_at'])) : '—') ?></td>
                                        <td><?= e($order['student_full_name'] ?? '—') ?></td>
                                        <td><?= e($order['store_name'] ?? '—') ?></td>
                                        <td>
                                            <div><?= e($order['payment_method'] ?? '—') ?></div>
                                            <small class="text-muted"><?= e($order['payment_status'] ?? '—') ?></small>
                                        </td>
                                        <td><?php $status = $order['order_status'] ?? null; include dirname(__DIR__) . '/partials/status-badge.php'; ?></td>
                                        <td class="text-end fw-bold"><?= e(number_format((float)($order['final_amount'] ?? 0), 2, ',', '.')) ?> ₺</td>
                                        <td class="text-end">
                                            <a href="<?= e(base_url('orders/detail?id=' . (int)$order['id'] . ($selectedStore !== null ? '&store_id=' . $selectedStore : ''))) ?>"
                                               class="btn btn-sm btn-outline-secondary"
                                               aria-label="<?= e(($order['order_no'] ?? '') . ' detayı') ?>">Detay</a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
