<?php

declare(strict_types=1);

/**
 * Öğrencinin kırtasiye başvurusu (StoreApplicationController::form). Bekleyen başvuru varsa form
 * yerine durumu ve geri çekme düğmesi gösterilir; geçmiş başvurular altta listelenir.
 */
use App\Enums\StoreApplicationStatus;

$pageModules = ['js/store-application.js'];
include dirname(__DIR__) . '/partials/header.php';

$value = fn (string $field): string => (string)($old[$field] ?? '');
$invalid = fn (string $field): string => isset($fieldErrors[$field]) ? ' is-invalid' : '';
$badgeClass = static fn (string $status): string => match ($status) {
    StoreApplicationStatus::Approved->value => 'ds-badge-success',
    StoreApplicationStatus::Rejected->value => 'ds-badge-danger',
    default                                 => 'ds-badge-warning',
};
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <main class="main-content">
        <div class="container-fluid p-0 store-application-container">
            <h1 class="h4 fw-bold mb-1">Kırtasiye başvurusu</h1>
            <p class="text-muted">
                Üniversitende bir kırtasiye işletiyorsan başvur. Genel Admin onaylarsa kırtasiyen sisteme eklenir ve
                aynı e-posta ve şifreyle kırtasiye paneline girersin. Onaydan sonra hesabın öğrenci hesabı olarak görünmez.
            </p>

            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div>
            <?php endif; ?>
            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger" role="alert"><?= e($flashError) ?></div>
            <?php endif; ?>

            <?php if ($hasPending): ?>
                <div class="alert alert-info" role="status">
                    Başvurun değerlendiriliyor. Sonuçlanınca bu sayfada göreceksin; bu sırada yeni başvuru yapılamaz.
                </div>
            <?php else: ?>
                <div class="border border-danger rounded-3 text-danger p-3 mb-3" id="store-application-summary" role="alert" tabindex="-1" hidden></div>

                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body">
                        <form id="store-application-form" method="POST" action="<?= base_url('store-application') ?>" novalidate>
                            <?= \App\Helpers\Csrf::field() ?>
                            <div class="row g-3">
                                <div class="col-12">
                                    <label for="store_name" class="form-label fw-semibold">Kırtasiye adı *</label>
                                    <input type="text" id="store_name" name="store_name" class="form-control<?= $invalid('store_name') ?>" maxlength="150" required value="<?= e($value('store_name')) ?>">
                                    <div class="invalid-feedback" id="store_name-hata"><?= e($fieldErrors['store_name'] ?? '') ?></div>
                                </div>
                                <div class="col-12">
                                    <label for="address" class="form-label fw-semibold">Adres *</label>
                                    <input type="text" id="address" name="address" class="form-control<?= $invalid('address') ?>" maxlength="255" required value="<?= e($value('address')) ?>">
                                    <div class="invalid-feedback" id="address-hata"><?= e($fieldErrors['address'] ?? '') ?></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="phone" class="form-label fw-semibold">Telefon *</label>
                                    <input type="tel" id="phone" name="phone" class="form-control<?= $invalid('phone') ?>" maxlength="30" required autocomplete="tel" value="<?= e($value('phone')) ?>">
                                    <div class="invalid-feedback" id="phone-hata"><?= e($fieldErrors['phone'] ?? '') ?></div>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="tax_number" class="form-label fw-semibold">Vergi no *</label>
                                    <input type="text" id="tax_number" name="tax_number" class="form-control<?= $invalid('tax_number') ?>" inputmode="numeric" pattern="\d{10,11}" maxlength="11" required aria-describedby="tax_number-yardim" value="<?= e($value('tax_number')) ?>">
                                    <div class="form-text" id="tax_number-yardim">10 haneli vergi numarası veya 11 haneli T.C. kimlik numarası.</div>
                                    <div class="invalid-feedback" id="tax_number-hata"><?= e($fieldErrors['tax_number'] ?? '') ?></div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="opens_at" class="form-label fw-semibold">Açılış saati</label>
                                    <input type="time" id="opens_at" name="opens_at" class="form-control<?= $invalid('opens_at') ?>" value="<?= e($value('opens_at')) ?>">
                                    <div class="invalid-feedback" id="opens_at-hata"><?= e($fieldErrors['opens_at'] ?? '') ?></div>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label for="closes_at" class="form-label fw-semibold">Kapanış saati</label>
                                    <input type="time" id="closes_at" name="closes_at" class="form-control<?= $invalid('closes_at') ?>" value="<?= e($value('closes_at')) ?>">
                                    <div class="invalid-feedback" id="closes_at-hata"><?= e($fieldErrors['closes_at'] ?? '') ?></div>
                                </div>
                            </div>
                            <p class="text-muted small mt-3 mb-3">Kırtasiye, kayıtlı olduğun üniversitede açılır. * işaretli alanlar zorunludur.</p>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1"></i>Başvur</button>
                        </form>
                    </div>
                </div>
            <?php endif; ?>

            <h2 class="h5 fw-bold mb-3">Başvurularım</h2>
            <?php if ($applications === []): ?>
                <p class="text-muted">Henüz başvurun yok.</p>
            <?php else: ?>
                <ul class="list-unstyled store-application-list">
                    <?php foreach ($applications as $application): ?>
                        <li class="card border-0 shadow-sm mb-3">
                            <div class="card-body">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div>
                                        <h3 class="h6 fw-bold mb-1"><?= e($application['store_name']) ?></h3>
                                        <div class="small text-muted"><?= e($application['university_name'] ?? '—') ?> · <?= e($application['address']) ?></div>
                                        <div class="small text-muted">Başvuru: <?= e($application['created_at']) ?></div>
                                    </div>
                                    <span class="ds-badge <?= $badgeClass($application['status']) ?>"><?= e($application['status']) ?></span>
                                </div>

                                <?php if ($application['status'] === StoreApplicationStatus::Rejected->value): ?>
                                    <p class="mb-0 mt-2"><strong>Ret gerekçesi:</strong> <?= e($application['rejection_reason'] ?? '—') ?></p>
                                <?php elseif ($application['status'] === StoreApplicationStatus::Approved->value): ?>
                                    <p class="mb-0 mt-2">Kırtasiyen açıldı. Kırtasiye paneline geçmek için çıkış yapıp aynı e-posta ve şifreyle yeniden giriş yap.</p>
                                <?php else: ?>
                                    <form method="POST" action="<?= base_url('store-application/withdraw') ?>" class="mt-2">
                                        <?= \App\Helpers\Csrf::field() ?>
                                        <input type="hidden" name="id" value="<?= (int)$application['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Başvuruyu geri çek</button>
                                    </form>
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
