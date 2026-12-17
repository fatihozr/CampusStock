<?php

declare(strict_types=1);

/**
 * Genel Admin panosunda kırtasiye karşılaştırması (DashboardService::storeComparison).
 * Ay ve üniversite GET ile seçilir; grafik verisi canvas özniteliklerinde dashboard.js'e gider.
 *
 * @var array{month: string, university_id: ?int, rows: list<array<string, mixed>>} $comparison
 * @var array<string, string> $comparisonErrors
 * @var list<array<string, mixed>> $universities
 */
$comparisonRows = $comparison['rows'];
$money = static fn (float $amount): string => number_format($amount, 2, ',', '.') . ' ₺';
?>
<section class="ds-card mb-4 fade-up delay-2" aria-labelledby="store-comparison-heading">
    <div class="ds-card-header flex-wrap gap-2">
        <h2 id="store-comparison-heading" class="ds-card-title h6 mb-0"><i class="bi bi-bar-chart-line me-2 text-primary" aria-hidden="true"></i>Kırtasiye karşılaştırması</h2>
        <form method="GET" action="<?= e(base_url('dashboard')) ?>" class="d-flex flex-wrap align-items-end gap-2 ms-auto">
            <div>
                <label for="comparison-month" class="form-label small mb-1">Ay</label>
                <input type="month" id="comparison-month" name="month" value="<?= e($comparison['month']) ?>" class="form-control form-control-sm<?= isset($comparisonErrors['month']) ? ' is-invalid' : '' ?>">
            </div>
            <div>
                <label for="comparison-university" class="form-label small mb-1">Üniversite</label>
                <select id="comparison-university" name="university_id" class="form-select form-select-sm<?= isset($comparisonErrors['university_id']) ? ' is-invalid' : '' ?>">
                    <option value="">Tüm üniversiteler</option>
                    <?php foreach ($universities as $university): ?>
                        <option value="<?= e((string)(int)$university['id']) ?>" <?= $comparison['university_id'] === (int)$university['id'] ? 'selected' : '' ?>><?= e($university['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm">Göster</button>
        </form>
    </div>
    <div class="ds-card-body">
        <?php if ($comparisonErrors !== []): ?>
            <div class="alert alert-warning py-2" role="alert"><strong>Filtre uygulanmadı.</strong> <?= e(implode(' ', $comparisonErrors)) ?></div>
        <?php endif; ?>
        <?php if ($comparisonRows === []): ?>
            <?php
            $emptyTitle = 'Bu üniversitede kırtasiye yok';
            $emptyText = 'Kırtasiye eklemek için Üniversiteler & Şubeler sayfasını kullanın.';
            $emptyIcon = 'bi-shop';
            $emptyActionUrl = 'stores';
            $emptyActionLabel = 'Kırtasiyelere git';
            include dirname(__DIR__, 2) . '/partials/empty-state.php';
            ?>
        <?php else: ?>
            <div class="row g-4">
                <div class="col-12 col-xl-8">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <caption class="small text-muted"><?= e($comparison['month']) ?> ayı; ciro iptal edilen siparişler hariçtir, ciroya göre sıralıdır.</caption>
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Kırtasiye</th>
                                    <th scope="col" class="text-end">Ürün</th>
                                    <th scope="col" class="text-end">Kritik stok</th>
                                    <th scope="col" class="text-end">Sipariş</th>
                                    <th scope="col" class="text-end">Ciro</th>
                                    <th scope="col" class="text-end">Bekleyen iade</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($comparisonRows as $row): ?>
                                    <tr>
                                        <th scope="row" class="fw-semibold">
                                            <?= e($row['store_name']) ?>
                                            <div class="small text-muted fw-normal"><?= e($row['university_name'] ?? '—') ?></div>
                                        </th>
                                        <td class="text-end"><?= e((string)$row['product_count']) ?></td>
                                        <td class="text-end<?= $row['critical_stock'] > 0 ? ' text-danger fw-semibold' : '' ?>"><?= e((string)$row['critical_stock']) ?></td>
                                        <td class="text-end"><?= e((string)$row['order_count']) ?></td>
                                        <td class="text-end fw-semibold"><?= e($money((float)$row['revenue'])) ?></td>
                                        <td class="text-end<?= $row['pending_returns'] > 0 ? ' text-warning-emphasis fw-semibold' : '' ?>"><?= e((string)$row['pending_returns']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="col-12 col-xl-4">
                    <div class="comparison-chart">
                        <canvas id="comparisonChart" role="img" aria-label="Kırtasiyelerin aylık cirosu; değerler yandaki tabloda"
                            data-labels="<?= e((string)json_encode(array_column($comparisonRows, 'store_name'))) ?>"
                            data-values="<?= e((string)json_encode(array_column($comparisonRows, 'revenue'))) ?>"></canvas>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</section>
