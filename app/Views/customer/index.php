<?php

declare(strict_types=1);

include dirname(__DIR__) . '/partials/header.php';
include dirname(__DIR__) . '/partials/sidebar.php';

/** @var list<array<string, mixed>> $members */
/** @var array{search: ?string} $filters */
$dash = static fn(mixed $value): string => ($value === null || $value === '') ? '—' : e((string)$value);
?>

<div class="content-wrapper p-4" style="min-height: calc(100vh - 65px); background: #F8FAFC;">
    <div class="mb-4">
        <h1 class="h4 fw-bold mb-1"><i class="bi bi-people-fill text-primary me-2" aria-hidden="true"></i>Üyeler</h1>
        <p class="text-muted small mb-0">Sisteme kayıtlı öğrenciler</p>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center flex-wrap gap-2">
            <h2 class="h6 fw-bold mb-0">Kayıtlı üyeler (<?= e((string)count($members)) ?>)</h2>
            <form action="<?= e(base_url('customers')) ?>" method="GET" class="d-flex gap-2" role="search">
                <label for="member-search" class="visually-hidden">Üye ara</label>
                <input type="search" id="member-search" name="search" class="form-control form-control-sm" placeholder="Ad, e-posta, telefon, üniversite..." value="<?= e((string)($filters['search'] ?? '')) ?>">
                <button type="submit" class="btn btn-sm btn-outline-secondary" aria-label="Ara"><i class="bi bi-search" aria-hidden="true"></i></button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light small text-muted">
                    <tr>
                        <th scope="col">Ad Soyad</th>
                        <th scope="col">Üniversite</th>
                        <th scope="col">E-posta</th>
                        <th scope="col">Telefon</th>
                        <th scope="col">İl / İlçe</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($members)): ?>
                        <tr><td colspan="5" class="text-center py-4 text-muted">Kayıtlı üye bulunamadı.</td></tr>
                    <?php else: ?>
                        <?php foreach ($members as $m): ?>
                            <?php
                            $fullName = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
                            $location = implode(' / ', array_filter([$m['city'] ?? null, $m['district'] ?? null]));
                            ?>
                            <tr>
                                <td class="fw-bold text-dark"><?= $dash($fullName) ?></td>
                                <td><?= $dash($m['university_name'] ?? null) ?></td>
                                <td><?= $dash($m['email'] ?? null) ?></td>
                                <td><?= $dash($m['phone'] ?? null) ?></td>
                                <td><?= $dash($location) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
