<?php

declare(strict_types=1);

/**
 * @var list<array<string, mixed>> $returns
 * @var string $pendingStatus
 * @var string $approvedStatus
 * @var string $rejectedStatus
 */

use App\Helpers\Auth;
use App\Helpers\Csrf;

include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content" id="main-content">
        <div class="container-fluid p-0">
            <div class="d-md-flex align-items-center justify-content-between mb-4">
                <div>
                    <h1 class="h4 fw-bold mb-1 text-dark">İade Talepleri</h1>
                    <p class="text-muted mb-0 fs-7">Öğrencilerin teslim edilmiş siparişleri için açtığı iade talepleri. Onaylanan iadede ürünler stoğa geri eklenir.</p>
                </div>
                <div>
                    <a href="<?= e(base_url('orders')) ?>" class="ds-btn ds-btn-outline">
                        <i class="bi bi-receipt" aria-hidden="true"></i> Siparişlere dön
                    </a>
                </div>
            </div>

            <?php if (!empty($_SESSION['flash_message'])): ?>
                <?php $flashType = in_array($_SESSION['flash_type'] ?? '', ['success', 'danger', 'warning', 'info'], true) ? $_SESSION['flash_type'] : 'info'; ?>
                <div class="alert alert-<?= e($flashType) ?> alert-dismissible fade show" role="status">
                    <?= e($_SESSION['flash_message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
                <?php unset($_SESSION['flash_message'], $_SESSION['flash_type']); ?>
            <?php endif; ?>

            <div class="ds-card">
                <div class="ds-card-header">
                    <h2 class="ds-card-title h5 mb-0"><i class="bi bi-arrow-return-left me-2 text-warning" aria-hidden="true"></i>İade kayıtları</h2>
                    <span class="ds-badge ds-badge-warning"><?= e((string)count($returns)) ?> kayıt</span>
                </div>
                <div class="ds-card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Sipariş No</th>
                                    <th>Ürün</th>
                                    <th>Öğrenci</th>
                                    <th>İade nedeni</th>
                                    <th>İade tutarı</th>
                                    <th>Tarih</th>
                                    <th>Durum</th>
                                    <th class="text-end">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($returns)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center py-5 text-muted">Henüz iade talebi bulunmuyor.</td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($returns as $ret): ?>
                                        <?php
                                        $status = $ret['status'] ?? null;
                                        $badgeClass = match ($status) {
                                            $approvedStatus => 'bg-success-subtle text-success',
                                            $rejectedStatus => 'bg-danger-subtle text-danger',
                                            default => 'bg-warning-subtle text-warning',
                                        };
                                        ?>
                                        <tr>
                                            <td class="fw-bold"><?= e($ret['order_no'] ?? '—') ?></td>
                                            <td><?= e($ret['product_name'] ?? '—') ?></td>
                                            <td><?= e($ret['customer_name'] ?? '—') ?></td>
                                            <td><small class="text-muted"><?= e($ret['reason'] ?? '—') ?></small></td>
                                            <td class="fw-bold text-danger"><?= e(number_format((float)($ret['return_amount'] ?? 0), 2, ',', '.')) ?> ₺</td>
                                            <td class="fs-7"><?= e(!empty($ret['created_at']) ? date('d.m.Y H:i', strtotime((string)$ret['created_at'])) : '—') ?></td>
                                            <td><span class="badge <?= e($badgeClass) ?>"><?= e($status ?? '—') ?></span></td>
                                            <td class="text-end">
                                                <?php if ($status === $pendingStatus && Auth::canManageOrders(isset($ret['store_id']) ? (int)$ret['store_id'] : null)): ?>
                                                    <form action="<?= e(base_url('returns/status')) ?>" method="POST" class="d-inline-flex gap-1">
                                                        <?= Csrf::field() ?>
                                                        <input type="hidden" name="id" value="<?= e((string)$ret['id']) ?>">
                                                        <button type="submit" name="status" value="<?= e($approvedStatus) ?>" class="btn btn-sm btn-success">Onayla</button>
                                                        <button type="submit" name="status" value="<?= e($rejectedStatus) ?>" class="btn btn-sm btn-outline-danger">Reddet</button>
                                                    </form>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
