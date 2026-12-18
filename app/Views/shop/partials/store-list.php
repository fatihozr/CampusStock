<?php

declare(strict_types=1);

/**
 * Kırtasiye süzgeci: varsayılan "Bütün kırtasiyeler" her ürünü kampüsteki en ucuz satıcısıyla gösterir;
 * bir kırtasiye seçilirse yalnızca onun stoktaki ürünleri, onun fiyatıyla listelenir.
 *
 * @var list<array> $stores
 * @var array|null $selectedStore
 */
$selectedStoreId = (int)($selectedStore['id'] ?? 0);
?>
<form class="shop-store-switch" method="GET" action="<?= e(base_url('shop')) ?>" aria-label="Kırtasiyeye göre filtrele">
    <label class="shop-store-switch-label" for="store-switch"><i class="icon icon-shop-window" aria-hidden="true"></i> Kırtasiye</label>
    <select id="store-switch" class="form-select" name="store_id">
        <option value="" <?= $selectedStoreId === 0 ? 'selected' : '' ?>>Bütün kırtasiyeler</option>
        <?php foreach ($stores as $store): ?>
            <option value="<?= (int)$store['id'] ?>" <?= $selectedStoreId === (int)$store['id'] ? 'selected' : '' ?>><?= e($store['name'] ?? '—') ?></option>
        <?php endforeach; ?>
    </select>
    <button class="btn btn-outline-primary js-store-switch-submit" type="submit">Göster</button>
</form>
