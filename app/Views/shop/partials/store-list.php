<?php

declare(strict_types=1);

/**
 * Kampüsteki kırtasiyelerin seçimi.
 *
 * @var list<array> $stores
 * @var array|null $selectedStore
 */
?>
<section class="shop-stores" aria-labelledby="store-select-heading">
    <div class="shop-section-heading">
        <div>
            <h2 id="store-select-heading">Kampüsündeki kırtasiyeler</h2>
            <p>Alışverişe başlamak için bir mağaza seç.</p>
        </div>
        <span class="text-muted small"><?= count($stores) ?> kampüs mağazası</span>
    </div>
    <div class="row g-3">
        <?php foreach ($stores as $store): ?>
            <div class="col-12 col-md-6 col-xl-4">
                <a class="card shop-store-card h-100 text-decoration-none <?= $selectedStore && (int)$selectedStore['id'] === (int)$store['id'] ? 'is-selected' : '' ?>"
                   href="<?= base_url('shop?store_id=' . (int)$store['id']) ?>"
                   <?= $selectedStore && (int)$selectedStore['id'] === (int)$store['id'] ? 'aria-current="true"' : '' ?>>
                    <div class="card-body">
                        <span class="shop-store-icon"><i class="bi bi-shop-window" aria-hidden="true"></i></span>
                        <div>
                            <h3 class="mb-1"><?= e($store['name'] ?? '—') ?></h3>
                            <p class="text-muted small mb-2"><?= e($store['address'] ?? '—') ?></p>
                            <span class="small fw-semibold text-success">
                                <?= $selectedStore && (int)$selectedStore['id'] === (int)$store['id'] ? 'Seçili kırtasiye' : 'Mağazayı görüntüle' ?>
                            </span>
                        </div>
                        <i class="bi bi-arrow-up-right shop-store-arrow" aria-hidden="true"></i>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>
</section>
