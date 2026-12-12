<?php

declare(strict_types=1);

use App\Helpers\Auth;

$canManageCatalog = Auth::canManageCatalog();
$pageModules = $canManageCatalog ? ['js/catalog.js'] : [];
include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <!-- Sidebar Partial -->
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <!-- Main Content Area -->
    <main class="main-content">
        <div class="container-fluid p-3 p-md-4">

            <!-- Flash Messages -->
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 p-3 mb-4 border-0 rounded-3 shadow-sm" role="alert">
                    <i class="bi bi-check-circle-fill fs-4 text-success flex-shrink-0"></i>
                    <div><?= e($flashSuccess) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 p-3 mb-4 border-0 rounded-3 shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-4 text-danger flex-shrink-0"></i>
                    <div><?= e($flashError) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>

            <!-- Page Header -->
            <div class="d-md-flex align-items-center justify-content-between mb-4">
                <div>
                    <h4 class="fw-bold mb-1 text-dark d-flex align-items-center gap-2">
                        <i class="bi bi-tags-fill text-primary"></i> Kırtasiye Ürün Kategorileri
                    </h4>
                    <p class="text-muted mb-0 fs-7">Kırtasiye ürünlerini kategorilerine göre düzenleyin.</p>
                </div>
                <?php if ($canManageCatalog): ?>
                <div class="mt-3 mt-md-0">
                    <button type="button" class="btn btn-primary btn-sm rounded-2 d-flex align-items-center gap-1 shadow-sm px-3" data-bs-toggle="modal" data-bs-target="#categoryFormModal">
                        <i class="bi bi-plus-lg"></i> Yeni Kategori Ekle
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Categories Grid -->
            <div class="row g-3">
                <?php foreach ($categories as $cat): ?>
                    <div class="col-12 col-md-6 col-lg-4">
                        <div class="card border-0 shadow-sm rounded-3 h-100">
                            <div class="card-body p-4">
                                <div class="d-flex align-items-center justify-content-between mb-3">
                                    <div class="d-flex align-items-center gap-3">
                                        <div class="p-3 bg-primary-subtle text-primary rounded-3 fs-3">
                                            <i class="bi bi-tag"></i>
                                        </div>
                                        <div>
                                            <h6 class="fw-bold text-dark mb-0 fs-6"><?= e($cat['name']) ?></h6>
                                        </div>
                                    </div>
                                    <?php if ($canManageCatalog): ?>
                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#categoryFormModal" data-record="<?= e(json_encode(['id' => (int)$cat['id'], 'name' => (string)$cat['name']], JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?: '{}') ?>" title="Düzenle" aria-label="<?= e($cat['name']) ?> kategorisini düzenle"><i class="bi bi-pencil"></i></button>
                                    <?php endif; ?>
                                </div>
                                <p class="text-muted fs-7 mb-0"><?= e((string)(int)($cat['product_count'] ?? 0)) ?> ürün</p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

        </div>
    </main>
</div>

<!-- Kategori ekleme/düzenleme penceresi (catalog.js düzenlemede doldurur) -->
<?php if ($canManageCatalog): ?>
<div class="modal fade" id="categoryFormModal" tabindex="-1" aria-hidden="true" aria-labelledby="categoryFormTitle" data-catalog-modal>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-primary text-white py-3">
                <h5 class="modal-title fw-bold fs-6"><i class="bi bi-tag me-2"></i><span id="categoryFormTitle" data-modal-title data-create-title="Yeni Kırtasiye Kategorisi Ekle" data-edit-title="Kategoriyi Düzenle">Yeni Kırtasiye Kategorisi Ekle</span></h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <form action="<?= base_url('categories/store') ?>" method="POST" data-create-action="<?= e(base_url('categories/store')) ?>" data-update-action="<?= e(base_url('categories/update')) ?>">
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="id" data-field="id" value="">
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="categoryName" class="form-label fs-7 fw-semibold text-dark">Kategori Adı <span class="text-danger">*</span></label>
                        <input type="text" id="categoryName" name="name" data-field="name" class="form-control form-control-sm" placeholder="Örn: Kalem ve Yazı Gereçleri" maxlength="100" required>
                    </div>
                </div>
                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
