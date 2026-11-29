<?php
require_once dirname(__DIR__) . '/partials/header.php';
require_once dirname(__DIR__) . '/partials/sidebar.php';
?>

<div class="content-wrapper p-4" style="min-height: calc(100vh - 65px); background: #F8FAFC;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-receipt text-primary me-2"></i>Siparişler ve satışlar</h4>
            <p class="text-muted small mb-0">Supabase sipariş ve ödeme kayıtları</p>
        </div>
        <?php if (\App\Helpers\Auth::canWriteManagementData()): ?>
            <a href="<?= base_url('pos') ?>" class="btn btn-primary"><i class="bi bi-cart-plus me-1"></i>Yeni satış</a>
        <?php endif; ?>
    </div>

    <?php if (count($assignedStores) > 1): ?>
        <form method="GET" action="<?= base_url('sales') ?>" class="mb-4 d-flex align-items-end gap-2">
            <div class="flex-grow-1">
                <label for="store_id" class="form-label fw-semibold">Yönettiğiniz kırtasiye</label>
                <select class="form-select" id="store_id" name="store_id">
                    <?php foreach ($assignedStores as $assignedStore): ?>
                        <option value="<?= (int)$assignedStore['id'] ?>" <?= (int)($filters['store_id'] ?? 0) === (int)$assignedStore['id'] ? 'selected' : '' ?>>
                            <?= e($assignedStore['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Göster</button>
        </form>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Bugünkü satış tutarı</div>
            <div class="fs-4 fw-bold text-primary"><?= number_format((float)($dailySummary['total_revenue'] ?? 0), 2, ',', '.') ?> ₺</div>
        </div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Nakit / kart</div>
            <div class="fs-5 fw-bold"><span class="text-success"><?= number_format((float)($dailySummary['cash_total'] ?? 0), 2, ',', '.') ?> ₺</span> / <span class="text-primary"><?= number_format((float)($dailySummary['card_total'] ?? 0), 2, ',', '.') ?> ₺</span></div>
        </div></div></div>
        <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
            <div class="small text-muted">Bugünkü sipariş sayısı</div>
            <div class="fs-4 fw-bold"><?= (int)($dailySummary['total_sales_count'] ?? 0) ?></div>
        </div></div></div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white"><h5 class="mb-0 fw-bold">Son siparişler</h5></div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light"><tr><th>Sipariş</th><th>Tarih</th><th>Müşteri</th><th>Ödeme yöntemi</th><th>Durum</th><th class="text-end">Tutar</th><th></th></tr></thead>
                <tbody>
                    <?php if (empty($sales)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">Henüz sipariş bulunmamaktadır.</td></tr>
                    <?php else: ?>
                        <?php foreach ($sales as $sale): ?>
                            <?php
                                $paymentMethod = $sale['payment_method'] ?? 'cash';
                                $status = $sale['order_status'] ?? $sale['status'] ?? '';
                            ?>
                            <tr>
                                <td class="fw-semibold"><?= e($sale['receipt_no']) ?></td>
                                <td class="small text-muted"><?= e(date('d.m.Y H:i', strtotime($sale['created_at'] ?? 'now'))) ?></td>
                                <td><?= e($sale['customer_name'] ?? $sale['customer_display'] ?? 'Genel müşteri') ?></td>
                                <td><?= e($paymentMethod === 'credit_card' || stripos((string)$paymentMethod, 'kart') !== false ? 'Kart' : 'Nakit') ?></td>
                                <td><?= e($status ?: ($sale['payment_status'] ?? '')) ?></td>
                                <td class="text-end fw-bold"><?= number_format((float)$sale['grand_total'], 2, ',', '.') ?> ₺</td>
                                <td class="text-end"><a href="<?= base_url('sales/detail?id=' . (int)$sale['id'] . (!empty($filters['store_id']) ? '&store_id=' . (int)$filters['store_id'] : '')) ?>" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye me-1"></i>Detay</a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once dirname(__DIR__) . '/partials/footer.php'; ?>
