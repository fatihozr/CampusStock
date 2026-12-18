<?php

declare(strict_types=1);

$pageStyles = ['css/student.css'];
$defterTheme = true;
include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>
        <div class="container-fluid p-0">
            <?php include dirname(__DIR__) . '/partials/flash.php'; ?>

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
                                <form action="<?= e(base_url('account/university')) ?>" method="POST">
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
                                        <i class="icon icon-check2-circle me-1"></i> Üniversiteyi kaydet
                                    </button>
                                    <?php if (!empty($currentUser['university_id'])): ?>
                                        <a class="btn btn-outline-secondary ms-2" href="<?= e(base_url('shop')) ?>">Mağazaya dön</a>
                                    <?php endif; ?>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
<?php include dirname(__DIR__) . '/partials/page-end.php'; ?>
