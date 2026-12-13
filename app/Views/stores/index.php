<?php

declare(strict_types=1);

use App\Helpers\Auth;

$canManageCatalog = Auth::canManageCatalog();
$pageModules = $canManageCatalog ? ['js/catalog.js'] : [];
$recordJson = static fn(array $record): string => json_encode($record, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) ?: '{}';
include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content">
        <div class="container-fluid p-0">
            <div class="d-md-flex align-items-center justify-content-between mb-4">
                <div>
                    <h4 class="fw-bold mb-1 text-dark">Üniversiteler & Kırtasiye Şubeleri</h4>
                    <p class="text-muted mb-0 fs-7">CampusStock sistemine bağlı üniversiteler ve kampüs kırtasiyeleri</p>
                </div>
                <?php if ($canManageCatalog): ?>
                <div class="mt-3 mt-md-0 d-flex gap-2">
                    <button type="button" class="ds-btn ds-btn-outline" data-bs-toggle="modal" data-bs-target="#universityFormModal">
                        <i class="bi bi-building-add"></i> Üniversite Ekle
                    </button>
                    <button type="button" class="ds-btn ds-btn-primary" data-bs-toggle="modal" data-bs-target="#storeFormModal">
                        <i class="bi bi-shop"></i> Kırtasiye Şubesi Ekle
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <?php include dirname(__DIR__) . '/partials/flash.php'; ?>

            <div class="row g-4">
                <!-- Kırtasiye Şubeleri -->
                <div class="col-12 col-xl-7">
                    <div class="ds-card h-100">
                        <div class="ds-card-header">
                            <h5 class="ds-card-title mb-0"><i class="bi bi-shop me-2 text-primary"></i>Kampüs Kırtasiyeleri</h5>
                            <span class="ds-badge ds-badge-primary"><?= count($stores) ?> Şube</span>
                        </div>
                        <div class="ds-card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Kırtasiye Adı</th>
                                            <th>Üniversite</th>
                                            <th>Çalışma Saatleri</th>
                                            <th>Telefon / Vergi No</th>
                                            <?php if ($canManageCatalog): ?><th class="text-end"><span class="visually-hidden">İşlem</span></th><?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($stores as $st): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-bold text-dark"><?= e($st['name']) ?></div>
                                                    <small class="text-muted"><?= e($st['address'] ?? '—') ?></small>
                                                </td>
                                                <td><span class="badge bg-primary-subtle text-primary"><?= e($st['university_name'] ?? '—') ?></span></td>
                                                <td><i class="bi bi-clock me-1 text-muted"></i><?= e(isset($st['opens_at']) || isset($st['closes_at']) ? ($st['opens_at'] ?? '—') . ' - ' . ($st['closes_at'] ?? '—') : '—') ?></td>
                                                <td>
                                                    <div class="fs-7"><?= e($st['phone'] ?? '—') ?></div>
                                                    <small class="text-muted">VKN: <?= e($st['tax_number'] ?? '—') ?></small>
                                                </td>
                                                <?php if ($canManageCatalog): ?>
                                                    <td class="text-end text-nowrap">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#storeFormModal" data-record="<?= e($recordJson(['id' => (int)$st['id'], 'university_id' => $st['university_id'], 'name' => $st['name'], 'address' => $st['address'], 'phone' => $st['phone'], 'tax_number' => $st['tax_number'], 'opens_at' => $st['opens_at'], 'closes_at' => $st['closes_at']])) ?>" title="Düzenle" aria-label="<?= e($st['name']) ?> kırtasiyesini düzenle"><i class="bi bi-pencil"></i></button>
                                                        <form method="POST" action="<?= e(base_url('stores/delete')) ?>" class="d-inline" data-confirm="<?= e($st['name']) ?> silinsin mi? Stoğu, siparişi veya yöneticisi olan kırtasiye silinmez.">
                                                            <?= \App\Helpers\Csrf::field() ?>
                                                            <input type="hidden" name="id" value="<?= (int)$st['id'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Sil" aria-label="<?= e($st['name']) ?> kırtasiyesini sil"><i class="bi bi-trash"></i></button>
                                                        </form>
                                                    </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Üniversiteler -->
                <div class="col-12 col-xl-5">
                    <div class="ds-card h-100">
                        <div class="ds-card-header">
                            <h5 class="ds-card-title mb-0"><i class="bi bi-mortarboard me-2 text-success"></i>Kayıtlı Üniversiteler</h5>
                            <span class="ds-badge ds-badge-success"><?= count($universities) ?> Üniversite</span>
                        </div>
                        <div class="ds-card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover align-middle mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th>Üniversite</th>
                                            <th>İl</th>
                                            <th>İletişim</th>
                                            <?php if ($canManageCatalog): ?><th class="text-end"><span class="visually-hidden">İşlem</span></th><?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($universities as $u): ?>
                                            <tr>
                                                <td>
                                                    <div class="fw-bold text-dark"><?= e($u['name']) ?></div>
                                                    <small class="text-muted"><?= e($u['address'] ?? '—') ?></small>
                                                </td>
                                                <td><span class="badge bg-light text-dark border"><?= e($u['city'] !== '' ? $u['city'] : '—') ?></span></td>
                                                <td class="fs-7"><?= e($u['phone'] ?? '—') ?></td>
                                                <?php if ($canManageCatalog): ?>
                                                    <td class="text-end text-nowrap">
                                                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#universityFormModal" data-record="<?= e($recordJson(['id' => (int)$u['id'], 'name' => $u['name'], 'city' => $u['city'], 'address' => $u['address'], 'phone' => $u['phone']])) ?>" title="Düzenle" aria-label="<?= e($u['name']) ?> üniversitesini düzenle"><i class="bi bi-pencil"></i></button>
                                                        <form method="POST" action="<?= e(base_url('universities/delete')) ?>" class="d-inline" data-confirm="<?= e($u['name']) ?> silinsin mi? Kırtasiyesi veya öğrencisi olan üniversite silinmez.">
                                                            <?= \App\Helpers\Csrf::field() ?>
                                                            <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Sil" aria-label="<?= e($u['name']) ?> üniversitesini sil"><i class="bi bi-trash"></i></button>
                                                        </form>
                                                    </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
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

<?php if ($canManageCatalog): ?>
<?php include __DIR__ . '/partials/university-form-modal.php'; ?>
<?php include __DIR__ . '/partials/store-form-modal.php'; ?>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
