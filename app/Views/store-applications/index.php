<?php

declare(strict_types=1);

/**
 * Genel Admin: kırtasiye başvuruları (StoreApplicationController::index). Bekleyenler önce gelir;
 * bekleyen başvuru onaylanır ya da gerekçe yazılarak reddedilir.
 */

use App\Enums\StoreApplicationStatus;

include dirname(__DIR__) . '/partials/header.php';

?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content">
        <div class="container-fluid p-0 store-application-container">
            <?php
            $heading = 'Kırtasiye başvuruları';
            $lead = 'Onaylanan başvuruda kırtasiye öğrencinin üniversitesinde açılır ve öğrenci o kırtasiyenin yöneticisi olur. '
                . 'Reddederken gerekçe yazın; öğrenci gerekçeyi kendi sayfasında görür.';
            include dirname(__DIR__) . '/partials/page-header.php';
            ?>

            <?php include dirname(__DIR__) . '/partials/flash.php'; ?>

            <?php if ($applications === []): ?>
                <?php
                $emptyTitle = 'Henüz başvuru yok';
                $emptyText = 'Öğrenciler kırtasiye başvurusu yaptığında başvurular burada listelenir.';
                include dirname(__DIR__) . '/partials/empty-state.php';
                ?>
            <?php else: ?>
                <ul class="list-unstyled store-application-list">
                    <?php foreach ($applications as $application): ?>
                        <?php $id = (int)$application['id']; ?>
                        <li class="card border-0 shadow-sm mb-3">
                            <div class="card-body">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div>
                                        <h2 class="h6 fw-bold mb-1"><?= e($application['store_name']) ?></h2>
                                        <div class="small text-muted">
                                            <?= e($application['applicant_name'] ?? '—') ?> · <?= e($application['applicant_email'] ?? '—') ?>
                                        </div>
                                        <div class="small text-muted">Başvuru: <?= e($application['created_at']) ?></div>
                                    </div>
                                    <?php $status = $application['status']; include dirname(__DIR__) . '/partials/status-badge.php'; ?>
                                </div>

                                <dl class="row small mt-3 mb-0">
                                    <dt class="col-5 col-md-3">Üniversite</dt><dd class="col-7 col-md-9"><?= e($application['university_name'] ?? '—') ?></dd>
                                    <dt class="col-5 col-md-3">Adres</dt><dd class="col-7 col-md-9"><?= e($application['address']) ?></dd>
                                    <dt class="col-5 col-md-3">Telefon</dt><dd class="col-7 col-md-9"><?= e($application['phone']) ?></dd>
                                    <dt class="col-5 col-md-3">Vergi no</dt><dd class="col-7 col-md-9"><?= e($application['tax_number']) ?></dd>
                                    <dt class="col-5 col-md-3">Çalışma saatleri</dt>
                                    <dd class="col-7 col-md-9"><?= e($application['opens_at'] ?? '—') ?> – <?= e($application['closes_at'] ?? '—') ?></dd>
                                    <?php if ($application['status'] === StoreApplicationStatus::Rejected->value): ?>
                                        <dt class="col-5 col-md-3">Ret gerekçesi</dt><dd class="col-7 col-md-9"><?= e($application['rejection_reason'] ?? '—') ?></dd>
                                    <?php endif; ?>
                                </dl>

                                <?php if ($application['status'] === StoreApplicationStatus::Pending->value): ?>
                                    <div class="d-flex flex-wrap gap-3 align-items-start mt-3">
                                        <form method="POST" action="<?= e(base_url('store-applications/approve')) ?>">
                                            <?= \App\Helpers\Csrf::field() ?>
                                            <input type="hidden" name="id" value="<?= $id ?>">
                                            <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle me-1"></i>Onayla</button>
                                        </form>
                                        <form method="POST" action="<?= e(base_url('store-applications/reject')) ?>" class="store-application-reject">
                                            <?= \App\Helpers\Csrf::field() ?>
                                            <input type="hidden" name="id" value="<?= $id ?>">
                                            <label for="reason-<?= $id ?>" class="form-label small fw-semibold">Ret gerekçesi</label>
                                            <textarea id="reason-<?= $id ?>" name="reason" class="form-control mb-2" rows="2" maxlength="500" required></textarea>
                                            <button type="submit" class="btn btn-outline-danger">Reddet</button>
                                        </form>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </main>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
