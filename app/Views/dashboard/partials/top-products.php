<?php

declare(strict_types=1);

/**
 * KAdmin panosu: seçilen ayın en çok satan ürünleri (adede göre, iptaller hariç).
 *
 * @var list<array{product_id: int, name: ?string, total_sold_qty: float, total_revenue: float}> $topProducts
 * @var array{month?: string} $monthlySummary
 */
?>
<section class="ds-card h-100" aria-labelledby="top-products-heading">
    <div class="ds-card-header">
        <h2 id="top-products-heading" class="ds-card-title">En çok satanlar (<?= e($monthlySummary['month'] ?? date('Y-m')) ?>)</h2>
    </div>
    <div class="ds-card-body">
        <?php if ($topProducts === []): ?>
            <?php
            $emptyTitle = 'Bu ay satış yok';
            $emptyText = 'İptal edilmemiş siparişlerdeki ürünler burada sıralanır.';
            $emptyIcon = 'bi-trophy';
            include dirname(__DIR__, 2) . '/partials/empty-state.php';
            ?>
        <?php else: ?>
            <ol class="list-group list-group-flush list-group-numbered">
                <?php foreach ($topProducts as $product): ?>
                    <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
                        <span class="ms-1 me-auto"><?= e($product['name'] ?? '—') ?></span>
                        <span class="text-end text-nowrap">
                            <span class="fw-semibold"><?= e(number_format($product['total_sold_qty'], 0, ',', '.')) ?> adet</span>
                            <span class="d-block small text-muted"><?= e(number_format($product['total_revenue'], 2, ',', '.')) ?> ₺</span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </div>
</section>
