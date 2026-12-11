<?php

declare(strict_types=1);

include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid p-0">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">
                <div>
                    <h4 class="fw-bold mb-1">Stok hareketleri</h4>
                    <p class="text-muted mb-0">Supabase stok giriş ve çıkış kayıtları</p>
                </div>
                <a href="<?= base_url('products' . ($selectedStoreId !== null ? '?store_id=' . (int)$selectedStoreId : '')) ?>" class="btn btn-outline-primary"><i class="bi bi-boxes me-1"></i>Ürünlere dön</a>
            </div>

            <div class="card border-0 shadow-sm mb-4">
                <div class="card-body">
                    <form method="GET" action="<?= base_url('products/movements') ?>" class="row g-2 align-items-center">
                        <?php if ($selectedStoreId !== null): ?><input type="hidden" name="store_id" value="<?= (int)$selectedStoreId ?>"><?php endif; ?>
                        <div class="col-md-6">
                            <select name="product_id" class="form-select" onchange="this.form.submit()">
                                <option value="">Tüm ürünler</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= (int)$product['id'] ?>" <?= $selectedId === (int)$product['id'] ? 'selected' : '' ?>><?= e($product['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($selectedId): ?><div class="col-md-2"><a href="<?= base_url('products/movements' . ($selectedStoreId !== null ? '?store_id=' . (int)$selectedStoreId : '')) ?>" class="btn btn-outline-secondary w-100">Filtreyi temizle</a></div><?php endif; ?>
                    </form>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white"><h5 class="mb-0 fw-bold">Hareket kayıtları <span class="badge bg-primary ms-2"><?= count($movements) ?></span></h5></div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light"><tr><th>Tarih</th><th>Ürün</th><th>Şube</th><th>Yön / tür</th><th class="text-end">Miktar</th><th>Açıklama</th></tr></thead>
                        <tbody>
                            <?php foreach ($movements as $movement): ?>
                                <?php
                                    $quantityValue = (float)($movement['quantity'] ?? 0);
                                    $isIncome = $quantityValue >= 0;
                                    $quantity = abs($quantityValue);
                                ?>
                                <tr>
                                    <td><?= e($movement['created_at'] ?? '') ?></td>
                                    <td><a href="<?= base_url('products/detail?id=' . (int)$movement['product_id'] . ($selectedStoreId !== null ? '&store_id=' . (int)$selectedStoreId : '')) ?>" class="text-decoration-none"><?= e($movement['product_name'] ?? 'Ürün') ?></a></td>
                                    <td><?= e($movement['store_name'] ?? '') ?></td>
                                    <td>
                                        <span class="badge <?= $isIncome ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>"><?= $isIncome ? 'Giriş' : 'Çıkış' ?></span>
                                        <div class="small text-muted mt-1"><?= e($movement['movement_type'] ?? '') ?></div>
                                    </td>
                                    <td class="text-end fw-semibold <?= $isIncome ? 'text-success' : 'text-danger' ?>"><?= number_format($quantity, 0, ',', '.') ?></td>
                                    <td><?= e($movement['notes'] ?? '') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($movements)): ?><tr><td colspan="6" class="text-center text-muted py-4">Stok hareketi bulunamadı.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
