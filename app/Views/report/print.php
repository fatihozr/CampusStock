<?php declare(strict_types=1); ?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle ?? 'Stok ve Sipariş Raporu') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400..900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: #f7f8f6;
            color: #20302b;
            font-family: "Nunito Sans", "Trebuchet MS", system-ui, sans-serif;
        }
        .report-header { border-bottom: 2px solid #367f75; padding-bottom: 1rem; }
        .card { border-color: #e5e9e5; border-radius: 1rem; }
        .table-light { --bs-table-bg: #f2f6f2; }
        @media print {
            .no-print { display: none !important; }
            body { padding: 0 !important; background: #fff; }
            .card { border: 0 !important; }
        }
    </style>
</head>
<body class="p-4" onload="window.print()">
    <div class="no-print d-flex justify-content-between align-items-center bg-light p-3 rounded mb-4 border">
        <strong>Yazdırılabilir rapor</strong>
        <div>
            <button class="btn btn-primary btn-sm me-2" onclick="window.print()">Yazdır / PDF olarak kaydet</button>
            <button class="btn btn-outline-secondary btn-sm" onclick="window.close()">Kapat</button>
        </div>
    </div>

    <header class="report-header d-flex justify-content-between align-items-end mb-4">
        <div>
            <h1 class="h3 fw-bold mb-1">CampusStock</h1>
            <div class="text-secondary">Stok ve sipariş raporu</div>
        </div>
        <div class="text-end small">
            <div><strong>Oluşturulma:</strong> <?= date('d.m.Y H:i') ?></div>
            <div><strong>Kullanıcı:</strong> <?= e(trim(($currentUser['first_name'] ?? '') . ' ' . ($currentUser['last_name'] ?? ''))) ?></div>
        </div>
    </header>

    <section class="row g-3 mb-4">
        <div class="col-4"><div class="card"><div class="card-body"><div class="small text-muted">Bugünkü sipariş</div><strong><?= e((string)(int)($dailySummary['total_orders_count'] ?? 0)) ?></strong></div></div></div>
        <div class="col-4"><div class="card"><div class="card-body"><div class="small text-muted">Bugünkü sipariş tutarı</div><strong><?= e(number_format((float)($dailySummary['total_revenue'] ?? 0), 2, ',', '.')) ?> ₺</strong></div></div></div>
        <div class="col-4"><div class="card"><div class="card-body"><div class="small text-muted">Tahmini stok satış değeri</div><strong><?= number_format((float)$totalInventoryValue, 2, ',', '.') ?> ₺</strong></div></div></div>
    </section>

    <section class="mb-4">
        <h2 class="h5 fw-bold">Ürün ve stok durumu</h2>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light"><tr><th>Ürün</th><th>Açıklama</th><th>Kategori</th><th class="text-end">Stok</th><th class="text-end">Fiyat</th><th class="text-end">Tahmini değer</th></tr></thead>
                <tbody>
                    <?php foreach ($products as $product): ?>
                        <tr>
                            <td><?= e($product['name']) ?></td>
                            <td><?= e($product['description'] ?? '') ?></td>
                            <td><?= e($product['category_name'] ?? '—') ?></td>
                            <td class="text-end"><?= number_format((float)$product['current_stock'], 0, ',', '.') ?></td>
                            <td class="text-end"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> ₺</td>
                            <td class="text-end"><?= number_format((float)$product['current_stock'] * (float)$product['sale_price'], 2, ',', '.') ?> ₺</td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($products)): ?><tr><td colspan="6" class="text-center text-muted">Ürün bulunamadı.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section>
        <h2 class="h5 fw-bold">Son siparişler</h2>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light"><tr><th>Sipariş</th><th>Tarih</th><th>Öğrenci</th><th>Ödeme yöntemi</th><th>Durum</th><th class="text-end">Tutar</th></tr></thead>
                <tbody>
                    <?php foreach ($orders as $order): ?>
                        <tr>
                            <td><?= e($order['order_no']) ?></td>
                            <td><?= e($order['created_at'] ?? '—') ?></td>
                            <td><?= e($order['student_name'] ?? '—') ?></td>
                            <td><?= e($order['payment_method'] ?? '—') ?></td>
                            <td><?= e($order['order_status'] ?? '—') ?></td>
                            <td class="text-end"><?= e(number_format((float)$order['total_amount'], 2, ',', '.')) ?> ₺</td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($orders)): ?><tr><td colspan="6" class="text-center text-muted">Sipariş bulunamadı.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="mt-4">
        <h2 class="h5 fw-bold">İade kayıtları</h2>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle">
                <thead class="table-light"><tr><th>Sipariş</th><th>Ürün</th><th>Müşteri</th><th>Neden</th><th>Durum</th><th class="text-end">Tutar</th></tr></thead>
                <tbody>
                    <?php foreach ($returns as $return): ?>
                        <tr>
                            <td><?= e($return['order_no'] ?? '—') ?></td>
                            <td><?= e($return['product_name'] ?? '') ?></td>
                            <td><?= e($return['customer_name'] ?? '') ?></td>
                            <td><?= e($return['reason'] ?? '') ?></td>
                            <td><?= e($return['status'] ?? '') ?></td>
                            <td class="text-end"><?= number_format((float)($return['return_amount'] ?? 0), 2, ',', '.') ?> ₺</td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (empty($returns)): ?><tr><td colspan="6" class="text-center text-muted">İade kaydı bulunamadı.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</body>
</html>
