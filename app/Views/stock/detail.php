<?php

declare(strict_types=1);

use App\Helpers\Auth;
include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid p-0">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
                <div>
                    <a href="<?= base_url('products' . ($selectedStoreId !== null ? '?store_id=' . (int)$selectedStoreId : '')) ?>" class="btn btn-sm btn-outline-secondary mb-2"><i class="bi bi-arrow-left me-1"></i>Ürünlere dön</a>
                    <h4 class="fw-bold mb-1"><?= e($product['name']) ?></h4>
                    <div class="text-muted"><?= e($product['category_name'] ?? '—') ?></div>
                </div>
                <?php if (Auth::canAdjustStoreStock() || Auth::canWriteManagementData()): ?>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if (Auth::canAdjustStoreStock()): ?>
                            <button class="btn btn-success" data-bs-toggle="modal" data-bs-target="#stockInModal"><i class="bi bi-plus-lg me-1"></i>Stok girişi</button>
                            <button class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#stockOutModal"><i class="bi bi-dash-lg me-1"></i>Stok çıkışı</button>
                        <?php endif; ?>
                        <?php if (Auth::canWriteManagementData()): ?>
                            <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editProductModal"><i class="bi bi-pencil me-1"></i>Düzenle</button>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if (!empty($flashSuccess)): ?><div class="alert alert-success"><?= e($flashSuccess) ?></div><?php endif; ?>
            <?php if (!empty($flashError)): ?><div class="alert alert-danger"><?= e($flashError) ?></div><?php endif; ?>

            <div class="row g-3 mb-4">
                <div class="col-lg-5">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-body">
                            <?php if (!empty($product['image_url'])): ?>
                                <img src="<?= e($product['image_url']) ?>" alt="<?= e($product['name']) ?>" class="img-fluid rounded mb-3" style="max-height: 240px; width: 100%; object-fit: contain;">
                            <?php endif; ?>
                            <h5 class="fw-bold"><?= e($product['name']) ?></h5>
                            <p class="text-muted mb-0"><?= e($product['description'] ?: 'Açıklama girilmemiş.') ?></p>
                        </div>
                    </div>
                </div>
                <div class="col-lg-7">
                    <div class="row g-3 h-100">
                        <div class="col-sm-6">
                            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                                <div class="small text-muted">Mevcut stok</div>
                                <div class="fs-2 fw-bold <?= (float)$product['current_stock'] <= 0 ? 'text-danger' : '' ?>"><?= number_format((float)$product['current_stock'], 0, ',', '.') ?></div>
                            </div></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                                <div class="small text-muted">Satış fiyatı</div>
                                <div class="fs-2 fw-bold"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> ₺</div>
                            </div></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                                <div class="small text-muted">Tahmini stok satış değeri</div>
                                <div class="fs-4 fw-bold text-primary"><?= number_format((float)$product['current_stock'] * (float)$product['sale_price'], 2, ',', '.') ?> ₺</div>
                            </div></div>
                        </div>
                        <div class="col-sm-6">
                            <div class="card border-0 shadow-sm h-100"><div class="card-body">
                                <div class="small text-muted">Kategori</div>
                                <div class="fs-5 fw-semibold"><?= e($product['category_name'] ?? '—') ?></div>
                            </div></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-header bg-white"><h5 class="mb-0 fw-bold">Stok hareketleri</h5></div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light"><tr><th>Tarih</th><th>Yön / hareket</th><th class="text-end">Miktar</th><th>Açıklama</th></tr></thead>
                            <tbody>
                                <?php foreach ($movements as $movement): ?>
                                    <?php
                                        $movementQuantity = (float)($movement['quantity'] ?? 0);
                                        $movementIsIncome = $movementQuantity >= 0;
                                    ?>
                                    <tr>
                                        <td><?= e($movement['created_at'] ?? '—') ?></td>
                                        <td>
                                            <span class="badge <?= $movementIsIncome ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>"><?= $movementIsIncome ? 'Giriş' : 'Çıkış' ?></span>
                                            <div class="small text-muted mt-1"><?= e($movement['movement_type'] ?? $movement['hareket_tipi'] ?? '') ?></div>
                                        </td>
                                        <td class="text-end"><?= number_format(abs($movementQuantity), 0, ',', '.') ?></td>
                                        <td><?= e($movement['notes'] ?? $movement['aciklama'] ?? '') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($movements)): ?><tr><td colspan="4" class="text-center text-muted py-4">Stok hareketi bulunamadı.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php if (Auth::canAdjustStoreStock()): ?>
<?php foreach (['stockInModal' => ['title' => 'Stok girişi', 'action' => 'products/stock-in', 'button' => 'Girişi kaydet', 'color' => 'success'], 'stockOutModal' => ['title' => 'Stok çıkışı', 'action' => 'products/stock-out', 'button' => 'Çıkışı kaydet', 'color' => 'danger']] as $modalId => $modal): ?>
<div class="modal fade" id="<?= e($modalId) ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form action="<?= base_url($modal['action']) ?>" method="POST">
            <?= \App\Helpers\Csrf::field() ?>
            <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
            <input type="hidden" name="store_id" value="<?= (int)$selectedStoreId ?>">
            <div class="modal-header"><h5 class="modal-title"><?= e($modal['title']) ?></h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button></div>
            <div class="modal-body">
                <p class="text-muted"><?= e($product['name']) ?> · Mevcut stok: <?= number_format((float)$product['current_stock'], 0, ',', '.') ?></p>
                <label class="form-label">Miktar</label><input type="number" name="quantity" class="form-control mb-3" min="1" step="1" required>
                <label class="form-label">Açıklama</label><textarea name="notes" class="form-control" rows="2"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">İptal</button><button type="submit" class="btn btn-<?= e($modal['color']) ?>"><?= e($modal['button']) ?></button></div>
        </form>
    </div></div>
</div>
<?php endforeach; ?>
<?php endif; ?>

<?php if (Auth::canWriteManagementData()): ?>
<div class="modal fade" id="editProductModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
        <form action="<?= base_url('products/update') ?>" method="POST">
            <?= \App\Helpers\Csrf::field() ?>
            <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
            <div class="modal-header"><h5 class="modal-title">Ürün bilgilerini düzenle</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button></div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label">Ürün adı</label><input name="name" class="form-control" value="<?= e($product['name']) ?>" required maxlength="200"></div>
                    <div class="col-md-6"><label class="form-label">Kategori</label>
                        <select name="category_id" class="form-select" required>
                            <?php foreach ($categories as $category): ?><option value="<?= (int)$category['id'] ?>" <?= (int)$product['category_id'] === (int)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6"><label class="form-label">Fiyat (₺)</label><input name="sale_price" type="number" class="form-control" min="0" step="0.01" value="<?= e((string)$product['sale_price']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label">Görsel URL</label><input name="image_url" type="url" class="form-control" maxlength="2048" value="<?= e($product['image_url'] ?? '') ?>"></div>
                    <div class="col-12"><label class="form-label">Açıklama</label><textarea name="description" class="form-control" rows="3"><?= e($product['description'] ?? '') ?></textarea></div>
                </div>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">İptal</button><button type="submit" class="btn btn-primary">Kaydet</button></div>
        </form>
    </div></div>
</div>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
