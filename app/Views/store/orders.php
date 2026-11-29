<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
</head>
<body class="bg-light">
    <nav class="navbar bg-white border-bottom shadow-sm">
        <div class="container py-2">
            <a class="navbar-brand fw-bold text-primary" href="<?= base_url($stationeryMode ? 'stationery-admin' : 'store') ?>">
                <i class="bi bi-book-half me-2"></i>CampusStock
            </a>
            <a class="btn btn-outline-secondary btn-sm" href="<?= base_url($stationeryMode ? 'stationery-admin' : 'store') ?>">Panele Dön</a>
        </div>
    </nav>

    <main class="container py-4">
        <h1 class="h3 fw-bold mb-3"><?= e($pageTitle) ?></h1>

        <?php if (!empty($_SESSION['flash_success'])): ?>
            <div class="alert alert-success"><?= e($_SESSION['flash_success']) ?></div>
            <?php unset($_SESSION['flash_success']); ?>
        <?php endif; ?>
        <?php if (!empty($_SESSION['flash_error'])): ?>
            <div class="alert alert-danger"><?= e($_SESSION['flash_error']) ?></div>
            <?php unset($_SESSION['flash_error']); ?>
        <?php endif; ?>

        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Sipariş</th>
                            <?php if ($stationeryMode): ?><th>Öğrenci</th><?php endif ?>
                            <th>Tutar</th>
                            <th>Gel-Al Kodu</th>
                            <th>Durum</th>
                            <?php if ($stationeryMode): ?><th></th><?php endif ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orders as $order): ?>
                            <?php
                                $statusLabels = [
                                    'received' => 'Alındı',
                                    'approved' => 'Onaylandı',
                                    'preparing' => 'Hazırlanıyor',
                                    'ready' => 'Hazır',
                                    'delivered' => 'Teslim Edildi',
                                    'cancelled' => 'İptal'
                                ];
                                $status = $order['order_status'] ?? 'received';
                            ?>
                            <tr>
                                <td><strong><?= e($order['order_no']) ?></strong></td>
                                <?php if ($stationeryMode): ?><td><?= e($order['student_full_name'] ?? '-') ?></td><?php endif ?>
                                <td><?= number_format((float)($order['final_amount'] ?? 0), 2, ',', '.') ?> ₺</td>
                                <td><code><?= e($order['pickup_code']) ?></code></td>
                                <td><span class="badge text-bg-primary"><?= e($statusLabels[$status] ?? $status) ?></span></td>
                                <?php if ($stationeryMode): ?>
                                    <td class="text-end">
                                        <?php if (!in_array($status, ['approved', 'ready', 'delivered', 'cancelled'], true)): ?>
                                            <form action="<?= base_url('stationery-orders/' . (int)$order['id'] . '/approve') ?>" method="POST">
                                                <button class="btn btn-success btn-sm" type="submit">Onayla</button>
                                            </form>
                                        <?php endif ?>
                                    </td>
                                <?php endif ?>
                            </tr>
                        <?php endforeach ?>
                        <?php if (empty($orders)): ?>
                            <tr><td colspan="<?= $stationeryMode ? 6 : 4 ?>" class="text-center text-muted py-4">Sipariş bulunmuyor.</td></tr>
                        <?php endif ?>
                    </tbody>
                </table>
            </div>
        </div>
    </main>
</body>
</html>
