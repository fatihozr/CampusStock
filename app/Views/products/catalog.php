<?php

declare(strict_types=1);

/** KAdmin: katalogda olup kırtasiyesinde henüz satılmayan ürünler; fiyat ve açılış stoğuyla eklenir. */
include dirname(__DIR__) . '/partials/header.php';

$storeQuery = 'store_id=' . (int)$selectedStoreId;
$oldFor = fn (int $id, string $field, string $fallback): string
    => (string)(($old['id'] ?? null) === (string)$id ? ($old[$field] ?? $fallback) : $fallback);
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>
    <main class="main-content">
        <div class="container-fluid p-0">
            <a href="<?= base_url('products?' . $storeQuery) ?>" class="btn btn-sm btn-outline-secondary mb-3"><i class="bi bi-arrow-left me-1"></i>Ürünlere dön</a>
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
                <div>
                    <h4 class="fw-bold mb-1">Katalogdan ürün ekle</h4>
                    <p class="text-muted mb-0">Kırtasiyenizde henüz satılmayan ürünler.</p>
                </div>
                <a href="<?= base_url('products/create?' . $storeQuery) ?>" class="btn btn-outline-primary"><i class="bi bi-plus-lg me-1"></i>Katalogda yok, yeni ürün</a>
            </div>

            <?php if (!empty($flashSuccess)): ?><div class="alert alert-success"><?= e($flashSuccess) ?></div><?php endif; ?>
            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger" role="alert"><?= e($flashError) ?> <?= e(implode(' ', array_unique($errors))) ?></div>
            <?php endif; ?>

            <form method="GET" action="<?= base_url('products/catalog') ?>" class="d-flex gap-2 mb-3" role="search">
                <input type="hidden" name="store_id" value="<?= (int)$selectedStoreId ?>">
                <label for="catalogSearch" class="visually-hidden">Katalogda ara</label>
                <input type="search" id="catalogSearch" name="search" class="form-control" value="<?= e($search) ?>" placeholder="Ürün adı, açıklama veya kategori">
                <button type="submit" class="btn btn-primary">Ara</button>
            </form>

            <?php if (empty($products)): ?>
                <div class="card border-0 shadow-sm"><div class="card-body text-center text-muted py-5">
                    <?= $search !== '' ? 'Bu aramayla eklenebilecek ürün bulunamadı.' : 'Katalogdaki tüm ürünler kırtasiyenizde satışta.' ?>
                </div></div>
            <?php endif; ?>

            <div class="row g-3">
                <?php foreach ($products as $product): ?>
                    <?php $productId = (int)$product['id']; ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="card border-0 shadow-sm h-100"><div class="card-body d-flex flex-column">
                            <div class="d-flex gap-3 mb-3">
                                <?php if ($product['image_url'] !== ''): ?>
                                    <img src="<?= e($product['image_url']) ?>" alt="<?= e($product['name']) ?>" width="64" height="64" class="rounded object-fit-cover flex-shrink-0">
                                <?php endif; ?>
                                <div>
                                    <h6 class="fw-bold mb-1"><?= e($product['name']) ?></h6>
                                    <div class="small text-muted"><?= e($product['category_name'] ?? '—') ?></div>
                                </div>
                            </div>
                            <form method="POST" action="<?= base_url('products/add-to-store') ?>" class="row g-2 mt-auto">
                                <?= \App\Helpers\Csrf::field() ?>
                                <input type="hidden" name="id" value="<?= $productId ?>">
                                <input type="hidden" name="store_id" value="<?= (int)$selectedStoreId ?>">
                                <div class="col-6">
                                    <label for="price-<?= $productId ?>" class="form-label small">Fiyat (₺)</label>
                                    <input type="text" inputmode="decimal" id="price-<?= $productId ?>" name="price" class="form-control form-control-sm" required pattern="\d{1,6}([.,]\d{1,2})?" title="Örnek: 12,50" value="<?= e($oldFor($productId, 'price', '')) ?>">
                                </div>
                                <div class="col-6">
                                    <label for="quantity-<?= $productId ?>" class="form-label small">Açılış stoğu</label>
                                    <input type="number" min="0" step="1" id="quantity-<?= $productId ?>" name="quantity" class="form-control form-control-sm" required value="<?= e($oldFor($productId, 'quantity', '0')) ?>">
                                </div>
                                <div class="col-12"><button type="submit" class="btn btn-sm btn-primary w-100">Kırtasiyeme ekle</button></div>
                            </form>
                        </div></div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
