<?php

declare(strict_types=1);

/**
 * Kampüsteki kırtasiyelerin seçimi. Kırtasiye seçilmemişse kartlar gösterilir; seçildiyse ürünler
 * hemen görünsün diye tek satırlık bir seçim kutusu kalır.
 *
 * @var list<array> $stores
 * @var array|null $selectedStore
 */
?>
<?php if ($selectedStore): ?>
    <form class="shop-store-switch" method="GET" action="<?= base_url('shop') ?>" aria-label="Kırtasiye değiştir">
        <label class="shop-store-switch-label" for="store-switch"><i class="bi bi-shop-window" aria-hidden="true"></i> Kırtasiye</label>
        <select id="store-switch" class="form-select" name="store_id">
            <?php foreach ($stores as $store): ?>
                <option value="<?= (int)$store['id'] ?>" <?= (int)$selectedStore['id'] === (int)$store['id'] ? 'selected' : '' ?>><?= e($store['name'] ?? '—') ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-outline-primary js-store-switch-submit" type="submit">Değiştir</button>
    </form>
<?php else: ?>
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
                    <a class="card shop-store-card h-100 text-decoration-none" href="<?= base_url('shop?store_id=' . (int)$store['id']) ?>">
                        <div class="card-body">
                            <span class="shop-store-icon"><i class="bi bi-shop-window" aria-hidden="true"></i></span>
                            <div>
                                <h3 class="mb-1"><?= e($store['name'] ?? '—') ?></h3>
                                <p class="text-muted small mb-2"><?= e($store['address'] ?? '—') ?></p>
                                <span class="small fw-semibold text-success">Mağazayı görüntüle</span>
                            </div>
                            <i class="bi bi-arrow-up-right shop-store-arrow" aria-hidden="true"></i>
                        </div>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>
