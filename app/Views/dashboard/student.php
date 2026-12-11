<?php include dirname(__DIR__) . '/partials/header.php'; ?>

<main id="main-content" class="container py-4">
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <div class="text-primary fw-bold small">CAMPUSSTOCK</div>
            <h1 class="h3 fw-bold mb-1">Merhaba, <?= e($currentUser['first_name'] ?? 'Öğrenci') ?> 👋</h1>
            <p class="text-muted mb-0">Kampüs kırtasiyelerini ve siparişlerini buradan takip edebilirsin.</p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a class="btn btn-outline-primary" href="<?= base_url('account/university') ?>">
                <i class="bi bi-mortarboard me-1"></i> Üniversite: <?= e($university['name'] ?? 'Seç') ?>
            </a>
            <a class="btn btn-primary" href="<?= base_url('shop') ?>">
                <i class="bi bi-bag me-1"></i> Ürünleri keşfet
            </a>
            <a class="btn btn-outline-primary" href="<?= base_url('account/orders') ?>">
                <i class="bi bi-receipt me-1"></i> Siparişlerim
            </a>
            <?php if (\App\Services\SupabaseClient::isEnabled()): ?>
                <a class="btn btn-outline-primary" href="<?= base_url('account/email') ?>">
                    <i class="bi bi-person-gear me-1"></i> Hesabım
                </a>
            <?php endif; ?>
            <?php $logoutButtonClass = 'btn btn-outline-secondary'; $logoutLabel = 'Çıkış'; $logoutFormClass = 'd-inline'; include dirname(__DIR__) . '/partials/logout-form.php'; ?>
        </div>
    </header>

    <?php if (empty($currentUser['universite_id'])): ?>
        <div class="alert alert-info" role="status">
            Üniversite hesabına henüz bağlanmamış. Kampüs kırtasiyelerini görebilmek için profilindeki üniversite bilgisinin tanımlanması gerekiyor.
        </div>
    <?php else: ?>
        <section class="mb-5" aria-labelledby="stores-heading">
            <div class="d-flex justify-content-between align-items-end mb-3">
                <div>
                    <h2 id="stores-heading" class="h5 fw-bold mb-1">Kampüs kırtasiyeleri</h2>
                    <p class="text-muted small mb-0">Yalnızca üniversitene bağlı mağazalar gösterilir.</p>
                </div>
                <span class="badge text-bg-primary"><?= count($stores) ?> mağaza</span>
            </div>

            <?php if ($stores): ?>
                <div class="row g-3">
                    <?php foreach ($stores as $store): ?>
                        <div class="col-12 col-md-6 col-xl-4">
                            <article class="card h-100 border-0 shadow-sm">
                                <div class="card-body">
                                    <div class="d-flex align-items-start gap-3">
                                        <div class="rounded-3 bg-primary-subtle text-primary p-3">
                                            <i class="bi bi-shop fs-4"></i>
                                        </div>
                                        <div>
                                            <h3 class="h6 fw-bold mb-1"><?= e($store['name'] ?? 'Kampüs Kırtasiyesi') ?></h3>
                                            <p class="text-muted small mb-0"><?= e($store['address'] ?? 'Adres bilgisi bulunmuyor.') ?></p>
                                        </div>
                                    </div>
                                    <a class="btn btn-outline-primary btn-sm mt-3"
                                       href="<?= base_url('shop?store_id=' . (int)$store['id']) ?>">
                                        Ürünleri gör <i class="bi bi-arrow-right ms-1"></i>
                                    </a>
                                </div>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="card border-0 shadow-sm">
                    <div class="card-body text-center py-4 text-muted">Üniversitene bağlı aktif kırtasiye bulunamadı.</div>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section aria-labelledby="orders-heading">
        <div class="d-flex justify-content-between align-items-end mb-3">
            <div>
                <h2 id="orders-heading" class="h5 fw-bold mb-1">Son siparişlerim</h2>
                <p class="text-muted small mb-0">Yalnızca kendi hesabınla oluşturduğun siparişler görünür.</p>
            </div>
            <a class="btn btn-outline-primary btn-sm" href="<?= base_url('account/orders') ?>">Tüm siparişlerim</a>
        </div>

        <div class="card border-0 shadow-sm">
            <?php if ($orders): ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Sipariş</th>
                                <th>Kırtasiye</th>
                                <th>Durum</th>
                                <th>Tarih</th>
                                <th class="text-end">Tutar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($orders as $order): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($order['order_no'] ?? ('#' . ($order['id'] ?? ''))) ?></td>
                                    <td><?= e($order['store_name'] ?? 'Kampüs Kırtasiyesi') ?></td>
                                    <td><span class="badge text-bg-secondary"><?= e($order['order_status'] ?? 'Durum bilinmiyor') ?></span></td>
                                    <td><?= !empty($order['created_at']) ? e(date('d.m.Y H:i', strtotime($order['created_at']))) : '—' ?></td>
                                    <td class="text-end"><?= number_format((float)($order['final_amount'] ?? $order['total_amount'] ?? 0), 2, ',', '.') ?> ₺</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="card-body text-center py-4 text-muted">Henüz siparişin bulunmuyor.</div>
            <?php endif; ?>
        </div>
    </section>
</main>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
