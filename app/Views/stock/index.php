<?php

declare(strict_types=1);

use App\Helpers\Auth;

$pageModules = ['js/products.js'];
include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid p-0">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
                <div>
                    <h4 class="fw-bold mb-1 text-dark">Ürünler ve Stok</h4>
                    <p class="text-muted mb-0">Ürün kataloğu ve kırtasiye stokları</p>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <?php if ($selectedStoreId !== null): ?>
                        <a href="<?= e(base_url('products/catalog?store_id=' . (int)$selectedStoreId)) ?>" class="btn btn-primary"><i class="bi bi-journal-plus me-1"></i>Katalogdan ekle</a>
                        <a href="<?= e(base_url('products/create?store_id=' . (int)$selectedStoreId)) ?>" class="btn btn-outline-primary"><i class="bi bi-plus-lg me-1"></i>Yeni ürün</a>
                    <?php elseif (Auth::hasRole('admin')): ?>
                        <a href="<?= e(base_url('products/create')) ?>" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Yeni ürün</a>
                    <?php endif; ?>
                </div>
            </div>

            <?php include dirname(__DIR__) . '/partials/flash.php'; ?>

            <?php if (Auth::hasRole('kadmin') && count($assignedStores) > 1): ?>
                <form method="GET" action="<?= e(base_url('products')) ?>" class="mb-4 d-flex align-items-end gap-2">
                    <div class="flex-grow-1">
                        <label for="store_id" class="form-label fw-semibold">Yönettiğiniz kırtasiye</label>
                        <select class="form-select" id="store_id" name="store_id">
                            <?php foreach ($assignedStores as $assignedStore): ?>
                                <option value="<?= (int)$assignedStore['id'] ?>" <?= (int)$selectedStoreId === (int)$assignedStore['id'] ? 'selected' : '' ?>>
                                    <?= e($assignedStore['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary">Göster</button>
                </form>
            <?php endif; ?>

            <div class="row g-3 mb-4">
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body">
                        <div class="small text-muted">Ürün sayısı</div>
                        <div class="fs-3 fw-bold"><?= (int)$totalProductCount ?></div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body">
                        <div class="small text-muted">Toplam stok miktarı</div>
                        <div class="fs-3 fw-bold"><?= number_format((float)$totalQuantity, 0, ',', '.') ?></div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body">
                        <div class="small text-muted">Stokta olmayan</div>
                        <div class="fs-3 fw-bold text-danger"><?= (int)$outOfStockCount ?></div>
                    </div></div>
                </div>
                <div class="col-sm-6 col-xl-3">
                    <div class="card border-0 shadow-sm h-100"><div class="card-body">
                        <div class="small text-muted">Tahmini satış değeri</div>
                        <div class="fs-3 fw-bold text-primary"><?= number_format((float)$inventoryValue, 2, ',', '.') ?> ₺</div>
                    </div></div>
                </div>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <form method="GET" action="<?= e(base_url('products')) ?>" class="row g-2 align-items-center mb-3">
                        <?php if ($selectedStoreId !== null): ?><input type="hidden" name="store_id" value="<?= (int)$selectedStoreId ?>"><?php endif; ?>
                        <div class="col-md-5">
                            <label class="visually-hidden" for="stock-search">Ürün ara</label>
                            <input type="search" id="stock-search" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Ürün adı veya açıklama ara">
                        </div>
                        <div class="col-md-3">
                            <label class="visually-hidden" for="stock-category">Kategori</label>
                            <select id="stock-category" name="category" class="form-select">
                                <option value="">Tüm kategoriler</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int)$category['id'] ?>" <?= (string)$selectedCategory === (string)$category['id'] ? 'selected' : '' ?>>
                                        <?= e($category['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <?php if ($statusTab === 'critical'): ?>
                            <input type="hidden" name="tab" value="critical">
                        <?php else: ?>
                        <div class="col-md-2">
                            <label class="visually-hidden" for="stock-tab">Stok durumu</label>
                            <select id="stock-tab" name="tab" class="form-select">
                                <option value="all" <?= $statusTab === 'all' ? 'selected' : '' ?>>Tüm stoklar</option>
                                <option value="out_of_stock" <?= $statusTab === 'out_of_stock' ? 'selected' : '' ?>>Stokta olmayanlar</option>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-2 d-flex gap-2">
                            <button type="submit" class="btn btn-primary flex-grow-1">Filtrele</button>
                            <a href="<?= e(base_url('products' . ($selectedStoreId !== null ? '?store_id=' . (int)$selectedStoreId : ''))) ?>" class="btn btn-outline-secondary" aria-label="Filtreleri temizle"><i class="bi bi-x-lg"></i></a>
                        </div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle">
                            <thead class="table-light">
                                <tr>
                                    <th>Ürün</th>
                                    <th>Kategori</th>
                                    <th class="text-end">Fiyat</th>
                                    <th class="text-end">Stok</th>
                                    <th class="text-end">İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $product): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <?php if (!empty($product['image_url'])): ?>
                                                    <img src="<?= e($product['image_url']) ?>" alt="" width="44" height="44" class="rounded object-fit-cover">
                                                <?php else: ?>
                                                    <div class="rounded bg-light d-flex align-items-center justify-content-center product-thumb-placeholder"><i class="bi bi-box text-secondary"></i></div>
                                                <?php endif; ?>
                                                <div>
                                                    <a class="fw-semibold text-dark text-decoration-none" href="<?= e(base_url('products/detail?id=' . (int)$product['id'] . ($selectedStoreId !== null ? '&store_id=' . (int)$selectedStoreId : ''))) ?>"><?= e($product['name']) ?></a>
                                                    <?php if (!empty($product['description'])): ?><div class="small text-muted"><?= e($product['description']) ?></div><?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?= e($product['category_name'] ?? '—') ?></td>
                                        <td class="text-end"><?= $product['store_id'] === null ? '—' : number_format((float)$product['sale_price'], 2, ',', '.') . ' ₺' ?></td>
                                        <td class="text-end <?= $product['store_id'] !== null && (float)$product['current_stock'] <= 0 ? 'text-danger fw-bold' : '' ?>"><?= $product['store_id'] === null ? 'Satışta değil' : number_format((float)$product['current_stock'], 0, ',', '.') ?></td>
                                        <td class="text-end text-nowrap">
                                            <a href="<?= e(base_url('products/detail?id=' . (int)$product['id'] . ($selectedStoreId !== null ? '&store_id=' . (int)$selectedStoreId : ''))) ?>" class="btn btn-sm btn-outline-primary" title="Detay"><i class="bi bi-eye"></i></a>
                                            <?php if (Auth::canAdjustStoreStock()): ?>
                                                <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#quickStockModal" data-direction="in" data-action="<?= e(base_url('products/stock-in')) ?>" data-product-id="<?= (int)$product['id'] ?>" data-store-id="<?= (int)$product['store_id'] ?>" data-product-name="<?= e($product['name']) ?>" data-current-stock="<?= e((string)$product['current_stock']) ?>" title="Stok girişi" aria-label="<?= e($product['name']) ?> için stok girişi"><i class="bi bi-plus-lg"></i></button>
                                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#quickStockModal" data-direction="out" data-action="<?= e(base_url('products/stock-out')) ?>" data-product-id="<?= (int)$product['id'] ?>" data-store-id="<?= (int)$product['store_id'] ?>" data-product-name="<?= e($product['name']) ?>" data-current-stock="<?= e((string)$product['current_stock']) ?>" title="Stok çıkışı" aria-label="<?= e($product['name']) ?> için stok çıkışı"><i class="bi bi-dash-lg"></i></button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($products)): ?>
                                    <tr><td colspan="5" class="text-center text-muted py-4">Bu filtrelerle ürün bulunamadı.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php if (Auth::canAdjustStoreStock()): ?>
<div class="modal fade" id="quickStockModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <form id="quickStockForm" method="POST">
            <?= \App\Helpers\Csrf::field() ?>
            <input type="hidden" name="product_id">
            <input type="hidden" name="store_id">
            <div class="modal-header"><h5 class="modal-title" id="quickStockTitle">Stok işlemi</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button></div>
            <div class="modal-body">
                <p class="text-muted mb-3"><strong id="quickStockProductName"></strong> · Mevcut stok: <span id="quickStockCurrentAmount"></span></p>
                <label for="quickStockQuantity" class="form-label">Miktar</label>
                <input id="quickStockQuantity" type="number" name="quantity" class="form-control mb-3" min="1" step="1" required>
                <label for="quickStockNotes" class="form-label">Açıklama</label>
                <textarea id="quickStockNotes" name="notes" class="form-control" rows="2"></textarea>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">İptal</button><button type="submit" id="quickStockSubmit" class="btn btn-success">Kaydet</button></div>
        </form>
    </div></div>
</div>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
