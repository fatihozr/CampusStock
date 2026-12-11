<?php

declare(strict_types=1);

/**
 * Mağaza üst çubuğu: marka ve hesap bağlantıları.
 */
?>
<header class="shop-topbar">
    <a class="shop-brand" href="<?= base_url('shop') ?>" aria-label="CampusStock kampüs mağazası">
        <span class="shop-brand-mark"><i class="bi bi-journal-richtext" aria-hidden="true"></i></span>
        <span>CampusStock</span>
    </a>
    <nav class="shop-nav-actions" aria-label="Mağaza bağlantıları">
        <a class="btn btn-light border" href="<?= base_url('dashboard') ?>"><i class="bi bi-grid me-1"></i> Panel</a>
        <a class="btn btn-light border" href="<?= base_url('account/university') ?>"><i class="bi bi-mortarboard me-1"></i> Üniversite</a>
        <a class="btn btn-light border" href="<?= base_url('account/orders') ?>"><i class="bi bi-receipt me-1"></i> Siparişlerim</a>
        <?php $logoutButtonClass = 'btn btn-outline-secondary'; $logoutLabel = null; $logoutFormClass = 'd-inline'; include dirname(__DIR__, 2) . '/partials/logout-form.php'; ?>
    </nav>
</header>
