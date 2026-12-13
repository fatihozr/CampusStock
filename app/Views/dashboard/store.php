<?php

declare(strict_types=1);

include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main id="main-content" class="main-content">
        <div class="container-fluid p-0">
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-1">Kırtasiye yönetim paneli</h1>
                <p class="text-muted mb-0">
                    <?= e($store['name'] ?? 'Atanmış kırtasiye') ?> — yalnızca yetkili olduğunuz kırtasiyenin stok ve sipariş özeti.
                </p>
            </div>

            <?php if (!empty($assignmentMissing)): ?>
                <div class="alert alert-warning">
                    <?php if (!empty($assignedStores)): ?>
                        Seçilen kırtasiye hesabınıza atanmış değil. Lütfen size atanmış bir kırtasiye seçin.
                    <?php else: ?>
                        Hesabınıza henüz kırtasiye atanmamış. Genel yöneticinizden kırtasiye ataması yapmasını isteyin.
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php if (count($assignedStores) > 1): ?>
                    <form method="GET" action="<?= e(base_url('dashboard')) ?>" class="mb-4">
                        <label for="store_id" class="form-label fw-semibold">Yönettiğiniz kırtasiye</label>
                        <div class="d-flex gap-2">
                            <select class="form-select" id="store_id" name="store_id" aria-label="Kırtasiye seçin">
                                <?php foreach ($assignedStores as $assignedStore): ?>
                                    <option value="<?= (int)$assignedStore['id'] ?>" <?= (int)$selectedStoreId === (int)$assignedStore['id'] ? 'selected' : '' ?>>
                                        <?= e($assignedStore['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <button type="submit" class="btn btn-primary">Göster</button>
                        </div>
                    </form>
                <?php endif; ?>
                <form method="GET" action="<?= e(base_url('dashboard')) ?>" class="mb-4 d-flex align-items-end gap-2">
                    <input type="hidden" name="store_id" value="<?= (int)$selectedStoreId ?>">
                    <div class="flex-grow-1">
                        <label for="month" class="form-label fw-semibold">Aylık sipariş dönemi</label>
                        <input type="month" class="form-control" id="month" name="month" value="<?= e($monthlySummary['month'] ?? date('Y-m')) ?>" required>
                    </div>
                    <button type="submit" class="btn btn-primary">Göster</button>
                </form>

            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-xl-3">
                    <a href="<?= e(base_url('products?store_id=' . (int)$selectedStoreId)) ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100">
                            <div class="ds-card-body">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-primary-subtle); color: var(--c-primary);">✏️</div>
                                    <div class="ds-stat-info">
                                        <p>Ürün çeşidi</p>
                                        <h3><?= (int)($stats['total_stock_items'] ?? 0) ?></h3>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <a href="<?= e(base_url('products?tab=critical&store_id=' . (int)$selectedStoreId)) ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100">
                            <div class="ds-card-body">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-danger-subtle); color: var(--c-danger);">⚠️</div>
                                    <div class="ds-stat-info">
                                        <p>Kritik stok</p>
                                        <h3 class="text-danger"><?= (int)($stats['critical_stock'] ?? 0) ?></h3>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <a href="<?= e(base_url('orders?store_id=' . (int)$selectedStoreId)) ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100">
                            <div class="ds-card-body">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-warning-subtle); color: var(--c-warning);">🧾</div>
                                    <div class="ds-stat-info">
                                        <p>Aylık sipariş (<?= e($monthlySummary['month'] ?? date('Y-m')) ?>)</p>
                                        <h3><?= (int)($monthlySummary['total_orders_count'] ?? 0) ?></h3>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
                <div class="col-12 col-sm-6 col-xl-3">
                    <div class="ds-card h-100">
                        <div class="ds-card-body">
                            <div class="ds-stat-card">
                                <div class="ds-stat-icon" style="background: var(--c-success-subtle); color: var(--c-success);">₺</div>
                                <div class="ds-stat-info">
                                    <p>Aylık sipariş tutarı</p>
                                    <h3><?= number_format((float)($monthlySummary['total_revenue'] ?? 0), 2, ',', '.') ?> ₺</h3>
                                    </div>
                                </div>
                            </div>
                </div>
            </div>

            <div class="row g-4 mb-4">
                <div class="col-12 col-xl-8">
                    <?php include __DIR__ . '/partials/today-orders.php'; ?>
                </div>
                <div class="col-12 col-xl-4">
                    <?php include __DIR__ . '/partials/top-products.php'; ?>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-12 col-xl-8">
                    <section class="ds-card h-100" aria-labelledby="movement-heading">
                        <div class="ds-card-header">
                            <h2 id="movement-heading" class="ds-card-title">Son stok hareketleri</h2>
                            <a href="<?= e(base_url('products/movements?store_id=' . (int)$selectedStoreId)) ?>" class="ds-btn ds-btn-secondary">Tümünü gör</a>
                        </div>
                        <div class="ds-table-container">
                            <table class="ds-table">
                                <thead>
                                    <tr><th>Ürün</th><th>İşlem</th><th>Miktar</th><th>Tarih</th></tr>
                                </thead>
                                <tbody>
                                    <?php if ($recentActivities): ?>
                                        <?php foreach ($recentActivities as $activity): ?>
                                            <tr>
                                                <td><?= e($activity['product_name'] ?? '—') ?></td>
                                                <td><?= $activity['type'] === 'in' ? 'Giriş' : 'Çıkış' ?></td>
                                                <td><?= e($activity['quantity']) ?></td>
                                                <td><?= e(!empty($activity['created_at']) ? date('d.m.Y H:i', strtotime((string)$activity['created_at'])) : '—') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr><td colspan="4" class="text-center text-muted py-4">Bu kırtasiyede stok hareketi bulunmuyor.</td></tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>
                </div>

                <div class="col-12 col-xl-4">
                    <section class="ds-card h-100" aria-labelledby="critical-heading">
                        <div class="ds-card-header">
                            <h2 id="critical-heading" class="ds-card-title">Kritik stoklar</h2>
                        </div>
                        <div class="ds-card-body">
                            <?php if ($criticalStocks): ?>
                                <ul class="list-group list-group-flush">
                                    <?php foreach ($criticalStocks as $stock): ?>
                                        <li class="list-group-item px-0 d-flex justify-content-between align-items-center gap-3">
                                            <span>
                                                <?= e($stock['name']) ?>
                                                <span class="d-block small text-danger fw-semibold">Stok <?= e($stock['current_stock']) ?> / <?= e((string)$criticalThreshold) ?></span>
                                            </span>
                                            <a href="<?= e(base_url('products/detail?id=' . (int)$stock['id'] . '&store_id=' . (int)$selectedStoreId . '#stockInModal')) ?>" class="btn btn-sm btn-outline-primary text-nowrap" aria-label="<?= e($stock['name']) ?> için stok girişi yap">Stok gir</a>
                                        </li>
                                    <?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p class="text-muted mb-0">Kritik seviyedeki ürün bulunmuyor.</p>
                            <?php endif; ?>
                        </div>
                    </section>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
