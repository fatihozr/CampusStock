<?php
/**
 * Karşılama bölümü ve mağaza avantajları.
 *
 * @var array|null $selectedStore
 * @var list<array> $stores
 * @var array $currentUser
 */
?>
<section class="shop-hero mb-3" aria-labelledby="shop-hero-title">
    <div class="shop-hero-copy">
        <span class="shop-eyebrow"><i class="bi bi-stars" aria-hidden="true"></i> Kampüs hayatına hazır</span>
        <h1 id="shop-hero-title">Fikirlerin için<br><span>iyi bir başlangıç.</span></h1>
        <p>Notlarını, kalemlerini ve dönem boyunca işine yarayacakları kampüsündeki kırtasiyede bul.</p>
        <div class="shop-hero-cta">
            <?php if (empty($currentUser['universite_id'])): ?>
                <a class="btn btn-primary" href="<?= base_url('account/university') ?>">Üniversiteni seç</a>
            <?php elseif ($stores): ?>
                <a class="btn btn-primary" href="<?= $selectedStore ? '#products' : '#store-select-heading' ?>">
                    <?= $selectedStore ? 'Ürünlere göz at' : 'Kırtasiyeni seç' ?> <i class="bi bi-arrow-down-right ms-1" aria-hidden="true"></i>
                </a>
            <?php endif; ?>
            <a class="btn btn-outline-dark" href="<?= base_url('account/orders') ?>">Siparişlerim</a>
        </div>
    </div>
    <div class="shop-hero-art" aria-hidden="true">
        <span class="shop-art-star"><i class="bi bi-stars"></i></span>
        <div class="shop-notebook"><span class="shop-notebook-label">CAMPUS NOTES</span></div>
        <span class="shop-pencil"></span>
    </div>
</section>

<section class="shop-benefits" aria-label="CampusStock alışveriş özellikleri">
    <div class="shop-benefit"><i class="bi bi-geo-alt" aria-hidden="true"></i><span>Kampüsündeki kırtasiyeden seç</span></div>
    <div class="shop-benefit"><i class="bi bi-box-seam" aria-hidden="true"></i><span>Stok durumunu anlık takip et</span></div>
    <div class="shop-benefit"><i class="bi bi-bag-check" aria-hidden="true"></i><span>Gel-Al veya kargoyla teslim al</span></div>
</section>
