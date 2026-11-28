<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main id="main-content" class="main-content">
        <div class="container-fluid p-0">
            <div class="mb-4">
                <h1 class="h4 fw-bold mb-1">Kırtasiye yönetim paneli</h1>
                <p class="text-muted mb-0">
                    <?= e($store['name'] ?? 'Atanmış kırtasiye') ?> — yalnızca bu kırtasiyenin stok ve sipariş özeti.
                </p>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-12 col-sm-6 col-xl-4">
                    <a href="<?= base_url('products') ?>" class="text-decoration-none d-block h-100">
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
                <div class="col-12 col-sm-6 col-xl-4">
                    <a href="<?= base_url('products?tab=critical') ?>" class="text-decoration-none d-block h-100">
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
                <div class="col-12 col-sm-6 col-xl-4">
                    <a href="<?= base_url('sales') ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100">
                            <div class="ds-card-body">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-warning-subtle); color: var(--c-warning);">🧾</div>
                                    <div class="ds-stat-info">
                                        <p>Bugünkü sipariş</p>
                                        <h3><?= (int)($stats['pending_requests'] ?? 0) ?></h3>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-12 col-xl-8">
                    <section class="ds-card h-100" aria-labelledby="movement-heading">
                        <div class="ds-card-header">
                            <h2 id="movement-heading" class="ds-card-title">Son stok hareketleri</h2>
                            <a href="<?= base_url('products/movements') ?>" class="ds-btn ds-btn-secondary">Tümünü gör</a>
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
                                                <td><?= e($activity['product_name']) ?></td>
                                                <td><?= $activity['type'] === 'in' ? 'Giriş' : 'Çıkış' ?></td>
                                                <td><?= $activity['type'] === 'in' ? '+' : '-' ?><?= e($activity['quantity']) ?></td>
                                                <td><?= e(date('d.m.Y H:i', strtotime($activity['created_at']))) ?></td>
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
                                        <li class="list-group-item px-0 d-flex justify-content-between gap-3">
                                            <span><?= e($stock['name']) ?></span>
                                            <span class="text-danger fw-semibold"><?= e($stock['current_stock']) ?> / <?= e($stock['min_stock']) ?></span>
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
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
