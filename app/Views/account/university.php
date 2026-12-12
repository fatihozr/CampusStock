<?php

declare(strict_types=1);

include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content">
        <div class="container-fluid p-0">
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success alert-dismissible fade show" role="status">
                    <?= e($flashSuccess) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <?= e($flashError) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>

            <div class="row justify-content-center">
                <div class="col-12 col-xl-7">
                    <div class="ds-card">
                        <div class="ds-card-header">
                            <h1 class="ds-card-title h5 mb-0">Üniversiteni seç</h1>
                        </div>
                        <div class="ds-card-body">
                            <p class="text-muted">
                                Seçtiğin üniversiteye bağlı kırtasiyeleri ve bu mağazalardaki stokları göreceksin.
                                Üniversite seçimini daha sonra bu sayfadan değiştirebilirsin.
                            </p>

                            <?php if (!$universities): ?>
                                <div class="alert alert-warning mb-0" role="status">
                                    Seçilebilecek aktif üniversite bulunamadı. Lütfen daha sonra tekrar deneyin.
                                </div>
                            <?php else: ?>
                                <form action="<?= base_url('account/university') ?>" method="POST">
                                    <?= \App\Helpers\Csrf::field() ?>

                                    <div class="mb-4">
                                        <label for="university_id" class="form-label fw-semibold">Üniversite</label>
                                        <select class="form-select" id="university_id" name="university_id" required>
                                            <option value="">Üniversite seçin</option>
                                            <?php foreach ($universities as $university): ?>
                                                <option
                                                    value="<?= (int)$university['id'] ?>"
                                                    <?= (int)($currentUser['university_id'] ?? 0) === (int)$university['id'] ? 'selected' : '' ?>
                                                >
                                                    <?= e($university['name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>

                                    <button type="submit" class="btn btn-primary">
                                        <i class="bi bi-check2-circle me-1"></i> Üniversiteyi kaydet
                                    </button>
                                    <?php if (!empty($currentUser['university_id'])): ?>
                                        <a class="btn btn-outline-secondary ms-2" href="<?= base_url('dashboard') ?>">Panele dön</a>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
