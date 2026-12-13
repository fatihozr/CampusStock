<?php

declare(strict_types=1);

include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid p-0">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
                <div>
                    <h4 class="fw-bold mb-1">Stok ve sipariş raporları</h4>
                    <p class="text-muted mb-0">Ürün, stok, sipariş ve stok hareketi kayıtları</p>
                </div>
                <div class="d-flex gap-2">
                    <a href="<?= e(base_url('reports/export' . ($storeId !== null ? '?store_id=' . (int)$storeId : ''))) ?>" class="btn btn-outline-primary"><i class="bi bi-download me-1"></i>CSV indir</a>
                    <a href="<?= e(base_url('reports/pdf' . ($storeId !== null ? '?store_id=' . (int)$storeId : ''))) ?>" target="_blank" rel="noopener" class="btn btn-primary"><i class="bi bi-printer me-1"></i>Yazdır</a>
                </div>
            </div>

            <?php if (count($assignedStores) > 1): ?>
                <form method="GET" action="<?= e(base_url('reports')) ?>" class="mb-4 d-flex align-items-end gap-2">
                    <div class="flex-grow-1">
                        <label for="store_id" class="form-label fw-semibold">Yönettiğiniz kırtasiye</label>
                        <select class="form-select" id="store_id" name="store_id">
                            <?php foreach ($assignedStores as $assignedStore): ?>
                                <option value="<?= (int)$assignedStore['id'] ?>" <?= (int)$storeId === (int)$assignedStore['id'] ? 'selected' : '' ?>>
                                    <?= e($assignedStore['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Göster</button>
                </form>
            <?php endif; ?>

            <div class="row g-3 mb-4">
                <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="small text-muted">Ürün sayısı</div><div class="fs-3 fw-bold"><?= count($products) ?></div>
                </div></div></div>
                <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="small text-muted">Toplam stok miktarı</div><div class="fs-3 fw-bold"><?= number_format(array_sum(array_map(fn(array $product): float => (float)$product['current_stock'], $products)), 0, ',', '.') ?></div>
                </div></div></div>
                <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="small text-muted">Bugünkü sipariş sayısı</div><div class="fs-3 fw-bold"><?= e((string)(int)($dailySummary['total_orders_count'] ?? 0)) ?></div>
                </div></div></div>
                <div class="col-sm-6 col-xl-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
                    <div class="small text-muted">Bugünkü sipariş tutarı (iptaller hariç)</div><div class="fs-3 fw-bold text-primary"><?= e(number_format((float)($dailySummary['total_revenue'] ?? 0), 2, ',', '.')) ?> ₺</div>
                </div></div></div>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h5 class="mb-0 fw-bold">Ürün ve stok durumu</h5>
                    <span class="small text-muted">Tahmini satış değeri: <?= number_format((float)$totalInventoryValue, 2, ',', '.') ?> ₺</span>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>Ürün</th><th>Açıklama</th><th>Kategori</th><th class="text-end">Stok</th><th class="text-end">Fiyat</th><th class="text-end">Tahmini değer</th></tr></thead>
                            <tbody>
                                <?php foreach ($products as $product): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= e($product['name']) ?></td>
                                        <td><?= e($product['description'] ?? '') ?></td>
                                        <td><?= e($product['category_name'] ?? '—') ?></td>
                                        <td class="text-end"><?= number_format((float)$product['current_stock'], 0, ',', '.') ?></td>
                                        <td class="text-end"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> ₺</td>
                                        <td class="text-end"><?= number_format((float)$product['current_stock'] * (float)$product['sale_price'], 2, ',', '.') ?> ₺</td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($products)): ?><tr><td colspan="6" class="text-center text-muted py-4">Ürün bulunamadı.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="row g-4">
                <div class="col-xl-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white"><h5 class="mb-0 fw-bold">Son siparişler</h5></div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light"><tr><th>Sipariş</th><th>Öğrenci</th><th>Ödeme</th><th>Durum</th><th class="text-end">Tutar</th></tr></thead>
                                    <tbody>
                                        <?php foreach ($orders as $order): ?>
                                            <tr>
                                                <td><a href="<?= e(base_url('orders/detail?id=' . (int)$order['id'] . ($storeId !== null ? '&store_id=' . (int)$storeId : ''))) ?>"><?= e($order['order_no']) ?></a><div class="small text-muted"><?= e($order['created_at'] ?? '—') ?></div></td>
                                                <td><?= e($order['student_name'] ?? '—') ?></td>
                                                <td><?= e($order['payment_method'] ?? '—') ?></td>
                                                <td><?= e($order['order_status'] ?? '—') ?></td>
                                                <td class="text-end fw-semibold"><?= e(number_format((float)$order['total_amount'], 2, ',', '.')) ?> ₺</td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (empty($orders)): ?><tr><td colspan="5" class="text-center text-muted py-4">Sipariş bulunamadı.</td></tr><?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="card border-0 shadow-sm mt-4">
                            <div class="card-header bg-white"><h5 class="mb-0 fw-bold">İade kayıtları</h5></div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover align-middle mb-0">
                                        <thead class="table-light"><tr><th>Sipariş</th><th>Ürün</th><th>Müşteri</th><th>Neden</th><th>Durum</th><th class="text-end">Tutar</th><th>Tarih</th></tr></thead>
                                        <tbody>
                                            <?php foreach (array_slice($returns, 0, 15) as $return): ?>
                                                <tr>
                                                    <td><?= e($return['order_no'] ?? '—') ?></td>
                                                    <td><?= e($return['product_name'] ?? '—') ?></td>
                                                    <td><?= e($return['customer_name'] ?? '') ?></td>
                                                    <td><?= e($return['reason'] ?? '') ?></td>
                                                    <td><?= e($return['status'] ?? '') ?></td>
                                                    <td class="text-end"><?= number_format((float)($return['return_amount'] ?? 0), 2, ',', '.') ?> ₺</td>
                                                    <td><?= e($return['created_at'] ?? '') ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                            <?php if (empty($returns)): ?><tr><td colspan="7" class="text-center text-muted py-4">İade kaydı bulunamadı.</td></tr><?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-white"><h5 class="mb-0 fw-bold">Son stok hareketleri</h5></div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light"><tr><th>Ürün</th><th>Yön / hareket</th><th class="text-end">Miktar</th><th>Açıklama</th></tr></thead>
                                    <tbody>
                                        <?php foreach (array_slice($movements, 0, 15) as $movement): ?>
                                            <?php
                                                $movementQuantity = (float)($movement['quantity'] ?? 0);
                                                $movementIsIncome = $movementQuantity >= 0;
                                            ?>
                                            <tr>
                                                <td><?= e($movement['product_name'] ?? '—') ?></td>
                                                <td>
                                                    <span class="badge <?= $movementIsIncome ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>"><?= $movementIsIncome ? 'Giriş' : 'Çıkış' ?></span>
                                                    <div class="small text-muted mt-1"><?= e($movement['movement_type'] ?? '') ?></div>
                                                </td>
                                                <td class="text-end"><?= number_format(abs($movementQuantity), 0, ',', '.') ?></td>
                                                <td><?= e($movement['notes'] ?? '') ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                        <?php if (empty($movements)): ?><tr><td colspan="4" class="text-center text-muted py-4">Stok hareketi bulunamadı.</td></tr><?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
