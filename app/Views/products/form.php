<?php

declare(strict_types=1);

/**
 * Ürün ekleme ve düzenleme formu (ProductController). Aynı görünüm iki iş için kullanılır:
 * $product null ise yeni ürün. $withListing true ise (KAdmin, yeni ürün) fiyat ve açılış stoğu istenir.
 */
$pageModules = ['js/product-form.js'];
include dirname(__DIR__) . '/partials/header.php';

$editing = $product !== null;
$storeQuery = $selectedStoreId !== null ? 'store_id=' . (int)$selectedStoreId : '';
$backUrl = $editing
    ? 'products/detail?id=' . (int)$product['id'] . ($storeQuery !== '' ? '&' . $storeQuery : '')
    : 'products' . ($storeQuery !== '' ? '?' . $storeQuery : '');
$value = fn (string $field, mixed $fallback = ''): string => (string)($old[$field] ?? $fallback);
$invalid = fn (string $field): string => isset($errors[$field]) ? ' is-invalid' : '';
$selectedCategory = $value('category_id', $product['category_id'] ?? '');
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid p-0 product-form-container">
            <a href="<?= base_url($backUrl) ?>" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-arrow-left me-1"></i>Geri dön</a>
            <h4 class="fw-bold mb-1"><?= e($pageTitle) ?></h4>
            <?php if (!$editing && $withListing): ?>
                <p class="text-muted">Eklemeden önce <a href="<?= base_url('products/catalog?' . $storeQuery) ?>">katalogda arayın</a>; ürün zaten varsa oradan ekleyin.</p>
            <?php elseif (!$editing): ?>
                <p class="text-muted">Ürün kataloğa eklenir. Fiyat ve stoğu her kırtasiye kendisi belirler.</p>
            <?php endif; ?>

            <?php if (!empty($flashSuccess)): ?><div class="alert alert-success"><?= e($flashSuccess) ?></div><?php endif; ?>
            <?php if (!empty($flashError)): ?><div class="alert alert-danger" role="alert"><?= e($flashError) ?></div><?php endif; ?>
            <div class="border border-danger rounded-3 text-danger p-3 mb-3" id="product-form-summary" role="alert" tabindex="-1" hidden></div>

            <div class="card border-0 shadow-sm">
                <div class="card-body">
                    <form id="product-form" method="POST" novalidate enctype="multipart/form-data" action="<?= base_url($editing ? 'products/update' : 'products/store') ?>" data-max-image-bytes="<?= (int)$maxImageBytes ?>">
                        <?= \App\Helpers\Csrf::field() ?>
                        <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$product['id'] ?>"><?php endif; ?>
                        <?php if ($selectedStoreId !== null): ?><input type="hidden" name="store_id" value="<?= (int)$selectedStoreId ?>"><?php endif; ?>

                        <div class="mb-3">
                            <label for="name" class="form-label fw-semibold">Ürün adı</label>
                            <input type="text" id="name" name="name" class="form-control<?= $invalid('name') ?>" maxlength="150" required value="<?= e($value('name', $product['name'] ?? '')) ?>">
                            <div class="invalid-feedback" id="name-hata"><?= e($errors['name'] ?? '') ?></div>
                        </div>
                        <div class="mb-3">
                            <label for="category_id" class="form-label fw-semibold">Kategori</label>
                            <select id="category_id" name="category_id" class="form-select no-autocomplete<?= $invalid('category_id') ?>" required>
                                <option value="">Kategori seçin</option>
                                <?php foreach ($categories as $category): ?>
                                    <option value="<?= (int)$category['id'] ?>" <?= $selectedCategory === (string)$category['id'] ? 'selected' : '' ?>><?= e($category['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback" id="category_id-hata"><?= e($errors['category_id'] ?? '') ?></div>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label fw-semibold">Açıklama <span class="text-muted fw-normal">(isteğe bağlı)</span></label>
                            <textarea id="description" name="description" class="form-control<?= $invalid('description') ?>" rows="3" maxlength="1000"><?= e($value('description', $product['description'] ?? '')) ?></textarea>
                            <div class="invalid-feedback" id="description-hata"><?= e($errors['description'] ?? '') ?></div>
                        </div>
                        <div class="mb-3">
                            <label for="image" class="form-label fw-semibold">Görsel <span class="text-muted fw-normal">(isteğe bağlı)</span></label>
                            <?php if ($editing && !empty($product['image_url'])): ?>
                                <div class="d-flex align-items-center gap-3 mb-2">
                                    <img src="<?= e($product['image_url']) ?>" alt="<?= e($product['name']) ?> görseli" width="72" height="72" class="rounded object-fit-cover">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" id="remove_image" name="remove_image" value="1">
                                        <label class="form-check-label" for="remove_image">Görseli kaldır</label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <input type="file" id="image" name="image" class="form-control<?= $invalid('image') ?>" accept="image/jpeg,image/png,image/webp" aria-describedby="image-help">
                            <div class="invalid-feedback" id="image-hata"><?= e($errors['image'] ?? '') ?></div>
                            <div class="form-text" id="image-help">JPEG, PNG veya WebP; en fazla 2 MB.</div>
                        </div>
                        <?php if ($withListing): ?>
                            <div class="row g-3 mb-3">
                                <div class="col-sm-6">
                                    <label for="price" class="form-label fw-semibold">Satış fiyatı (₺)</label>
                                    <input type="text" inputmode="decimal" id="price" name="price" class="form-control<?= $invalid('price') ?>" required value="<?= e($value('price')) ?>">
                                    <div class="invalid-feedback" id="price-hata"><?= e($errors['price'] ?? '') ?></div>
                                </div>
                                <div class="col-sm-6">
                                    <label for="quantity" class="form-label fw-semibold">Açılış stoğu</label>
                                    <input type="number" min="0" step="1" id="quantity" name="quantity" class="form-control<?= $invalid('quantity') ?>" required value="<?= e($value('quantity', '0')) ?>">
                                    <div class="invalid-feedback" id="quantity-hata"><?= e($errors['quantity'] ?? '') ?></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="d-flex justify-content-between flex-wrap gap-2">
                            <button type="submit" class="btn btn-primary">Kaydet</button>
                            <?php if ($canDelete): ?>
                                <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteProductModal"><i class="bi bi-trash me-1"></i>Ürünü sil</button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </main>
</div>

<?php if ($canDelete): ?>
<div class="modal fade" id="deleteProductModal" tabindex="-1" aria-labelledby="deleteProductTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
        <div class="modal-header">
            <h5 class="modal-title" id="deleteProductTitle">Ürünü sil</h5>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
        </div>
        <div class="modal-body">
            <p class="mb-0"><strong><?= e($product['name']) ?></strong> katalogdan ve tüm kırtasiyelerden silinecek. Bu işlem geri alınamaz. Satışı, sepeti veya stok hareketi olan ürün silinmez.</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Vazgeç</button>
            <form method="POST" action="<?= base_url('products/delete') ?>">
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="id" value="<?= (int)$product['id'] ?>">
                <button type="submit" class="btn btn-danger">Sil</button>
            </form>
        </div>
    </div></div>
</div>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
