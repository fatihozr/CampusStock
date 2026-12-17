<?php

declare(strict_types=1);

/**
 * Üyeler (CustomerController::index): sistemdeki bütün hesaplar rolleriyle. Salt okunur; arama ad,
 * e-posta, telefon, üniversite ve kırtasiyede yapılır, rol ayrıca filtrelenir (Customer::getAllAccounts).
 *
 * @var list<array<string, mixed>> $members
 * @var array<string, string> $roles rol değeri => görünen ad
 * @var array{search: ?string, role: ?string} $filters
 */
include dirname(__DIR__) . '/partials/header.php';

$dash = static fn (mixed $value): string => ($value === null || $value === '') ? '—' : e((string)$value);
$search = (string)($filters['search'] ?? '');
$hasFilter = $search !== '' || $filters['role'] !== null;
$roleBadges = ['uye' => 'bg-primary-subtle text-primary-emphasis', 'kadmin' => 'bg-warning-subtle text-warning-emphasis', 'admin' => 'bg-danger-subtle text-danger-emphasis'];
?>
<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>
        <div class="container-fluid p-0">
            <?php
            $heading = 'Üyeler';
            $lead = 'Sistemdeki bütün hesaplar: öğrenciler, kırtasiye yöneticileri ve Genel Admin.';
            include dirname(__DIR__) . '/partials/page-header.php';
            ?>

            <section class="card border-0 shadow-sm mb-4" aria-labelledby="member-filter-heading">
                <div class="card-body">
                    <h2 id="member-filter-heading" class="visually-hidden">Filtre</h2>
                    <form action="<?= e(base_url('customers')) ?>" method="GET" class="row g-2 align-items-end" role="search">
                        <div class="col-12 col-md-6 col-xl-5">
                            <label for="member-search" class="form-label small fw-semibold">Ara</label>
                            <input type="search" id="member-search" name="search" class="form-control form-control-sm" placeholder="Ad, e-posta, telefon, üniversite, kırtasiye" value="<?= e($search) ?>">
                        </div>
                        <div class="col-12 col-md-6 col-xl-3">
                            <label for="member-role" class="form-label small fw-semibold">Rol</label>
                            <select id="member-role" name="role" class="form-select form-select-sm no-autocomplete">
                                <option value="">Bütün roller</option>
                                <?php foreach ($roles as $value => $label): ?>
                                    <option value="<?= e($value) ?>" <?= $filters['role'] === $value ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-xl-auto d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filtrele</button>
                            <?php if ($hasFilter): ?>
                                <a href="<?= e(base_url('customers')) ?>" class="btn btn-outline-secondary btn-sm">Filtreyi temizle</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </section>

            <section class="card border-0 shadow-sm" aria-labelledby="member-list-heading">
                <div class="card-header d-flex align-items-center gap-2">
                    <h2 id="member-list-heading" class="h6 fw-bold mb-0">Hesaplar</h2>
                    <span class="badge bg-primary"><?= e((string)count($members)) ?></span>
                </div>
                <?php if ($members === []): ?>
                    <div class="card-body">
                        <?php
                        $emptyTitle = $hasFilter ? 'Filtreye uyan hesap yok' : 'Henüz kayıtlı hesap yok';
                        $emptyText = $hasFilter ? 'Başka bir ad, e-posta veya rol deneyin.' : 'Öğrenciler kayıt oldukça burada görünür.';
                        $emptyIcon = 'bi-people';
                        include dirname(__DIR__) . '/partials/empty-state.php';
                        ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light small">
                                <tr>
                                    <th scope="col">Ad Soyad</th>
                                    <th scope="col">Rol</th>
                                    <th scope="col">Üniversite</th>
                                    <th scope="col">Kırtasiye</th>
                                    <th scope="col">E-posta</th>
                                    <th scope="col">Telefon</th>
                                    <th scope="col">İl / İlçe</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $m): ?>
                                    <?php
                                    $fullName = trim(($m['first_name'] ?? '') . ' ' . ($m['last_name'] ?? ''));
                                    $location = implode(' / ', array_filter([$m['city'] ?? null, $m['district'] ?? null]));
                                    ?>
                                    <tr>
                                        <td class="fw-semibold"><?= $dash($fullName) ?></td>
                                        <td><span class="badge <?= e($roleBadges[$m['role']] ?? 'bg-secondary-subtle') ?>"><?= e($m['role_label']) ?></span></td>
                                        <td><?= $dash($m['university_name'] ?? null) ?></td>
                                        <td><?= $dash($m['store_names'] ?? null) ?></td>
                                        <td><?= $dash($m['email'] ?? null) ?></td>
                                        <td class="text-nowrap"><?= $dash($m['phone'] ?? null) ?></td>
                                        <td><?= $dash($location) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>
<?php include dirname(__DIR__) . '/partials/page-end.php'; ?>
