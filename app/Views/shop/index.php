<?php include dirname(__DIR__) . '/partials/header.php'; ?>

<style>
    .shop-product-image-frame {
        height: 220px;
    }

    .shop-cart-fab {
        position: fixed;
        right: 1.25rem;
        bottom: 1.25rem;
        z-index: 1030;
        width: 3.5rem;
        height: 3.5rem;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    .shop-cart-fab > i {
        font-size: 1.35rem;
    }

    .shop-cart-count {
        position: absolute;
        top: -0.25rem;
        right: -0.25rem;
        min-width: 1.35rem;
        height: 1.35rem;
        padding: 0 0.25rem;
        border: 2px solid #fff;
        border-radius: 999px;
        background: #dc3545;
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1;
    }
    .shop-shell {
        --shop-ink: #20302b;
        --shop-muted: #68756f;
        --shop-coral: #ed6a52;
        --shop-teal: #367f75;
        --shop-mint: #e2f1e9;
        --shop-cream: #fff3d8;
        --shop-lilac: #eae5ff;
        color: var(--shop-ink);
        font-family: "Nunito Sans", "Trebuchet MS", sans-serif;
    }

    .shop-topbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        padding: .5rem 0 1.15rem;
        margin-bottom: 1.5rem;
        border-bottom: 1px solid #e8ece8;
    }

    .shop-brand {
        display: inline-flex;
        align-items: center;
        gap: .7rem;
        color: var(--shop-ink);
        font-size: 1.1rem;
        font-weight: 800;
        letter-spacing: -.025em;
        text-decoration: none;
    }

    .shop-brand-mark {
        display: grid;
        width: 2.45rem;
        height: 2.45rem;
        place-items: center;
        border-radius: 12px;
        background: var(--shop-teal);
        color: white;
        font-size: 1.15rem;
    }

    .shop-nav-actions {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: flex-end;
        gap: .55rem;
    }

    .shop-nav-actions .btn {
        --bs-btn-border-radius: 999px;
        font-size: .88rem;
        font-weight: 650;
    }

    .shop-hero {
        display: grid;
        grid-template-columns: minmax(0, 1.1fr) minmax(300px, .9fr);
        align-items: center;
        gap: 2rem;
        min-height: 360px;
        padding: clamp(1.5rem, 4vw, 3.75rem);
        overflow: hidden;
        border-radius: 30px;
        background: var(--shop-cream);
    }

    .shop-hero-copy {
        position: relative;
        z-index: 1;
        max-width: 610px;
    }

    .shop-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        margin-bottom: 1rem;
        color: var(--shop-teal);
        font-size: .76rem;
        font-weight: 800;
        letter-spacing: .12em;
        text-transform: uppercase;
    }

    .shop-hero h1 {
        max-width: 590px;
        margin: 0 0 1rem;
        font-size: clamp(2.35rem, 5vw, 4.3rem);
        font-weight: 800;
        letter-spacing: -.045em;
        line-height: 1.02;
    }

    .shop-hero h1 span {
        color: var(--shop-coral);
    }

    .shop-hero-copy > p {
        max-width: 460px;
        margin: 0 0 1.4rem;
        color: #53625c;
        font-size: 1.05rem;
        line-height: 1.65;
    }

    .shop-hero-cta {
        display: flex;
        flex-wrap: wrap;
        gap: .65rem;
    }

    .shop-hero-cta .btn {
        padding: .75rem 1.2rem;
        border-radius: 999px;
        font-weight: 700;
    }

    .shop-hero-cta .btn-primary {
        --bs-btn-bg: var(--shop-teal);
        --bs-btn-border-color: var(--shop-teal);
        --bs-btn-hover-bg: #28675f;
        --bs-btn-hover-border-color: #28675f;
    }

    .shop-hero-art {
        position: relative;
        display: grid;
        min-height: 285px;
        place-items: center;
        overflow: hidden;
        border-radius: 44% 56% 42% 58% / 55% 40% 60% 45%;
        background: #d7eee3;
    }

    .shop-hero-art::before,
    .shop-hero-art::after {
        position: absolute;
        content: "";
        border-radius: 50%;
    }

    .shop-hero-art::before {
        top: 8%;
        right: 9%;
        width: 5.5rem;
        height: 5.5rem;
        background: #f3a58e;
    }

    .shop-hero-art::after {
        bottom: -3rem;
        left: -1rem;
        width: 10rem;
        height: 10rem;
        background: #b8a9e8;
        opacity: .8;
    }

    .shop-notebook {
        position: relative;
        z-index: 1;
        display: flex;
        width: 190px;
        height: 245px;
        align-items: flex-end;
        justify-content: center;
        padding: 1.3rem;
        transform: rotate(-8deg);
        border: 8px solid #fffdf5;
        border-radius: 18px 24px 24px 18px;
        background: repeating-linear-gradient(to bottom, #fffdf5 0 27px, #dce8df 28px 29px);
        box-shadow: 14px 18px 0 rgba(32, 48, 43, .12);
    }

    .shop-notebook::before {
        position: absolute;
        top: 0;
        bottom: 0;
        left: 1.1rem;
        width: 3px;
        content: "";
        background: #ed6a52;
        opacity: .7;
    }

    .shop-notebook-label {
        padding: .4rem .7rem;
        transform: rotate(4deg);
        border-radius: 9px;
        background: var(--shop-teal);
        color: white;
        font-size: .7rem;
        font-weight: 850;
        letter-spacing: .12em;
    }

    .shop-pencil {
        position: absolute;
        z-index: 2;
        right: 16%;
        bottom: 14%;
        width: 20px;
        height: 150px;
        transform: rotate(26deg);
        border: 3px solid #fff8e9;
        border-radius: 8px;
        background: #ed6a52;
        box-shadow: 5px 6px 0 rgba(32, 48, 43, .12);
    }

    .shop-pencil::before {
        position: absolute;
        top: -15px;
        left: -3px;
        width: 20px;
        height: 17px;
        content: "";
        clip-path: polygon(50% 0, 100% 100%, 0 100%);
        background: #d7a47a;
    }

    .shop-art-star {
        position: absolute;
        z-index: 2;
        top: 18%;
        left: 16%;
        color: #e5a323;
        font-size: 2.3rem;
    }

    .shop-benefits {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: .8rem;
        margin: 1.1rem 0 2.7rem;
    }

    .shop-benefit {
        display: flex;
        align-items: center;
        gap: .7rem;
        min-height: 67px;
        padding: .8rem 1rem;
        border: 1px solid #e9eee9;
        border-radius: 16px;
        background: #fff;
        color: var(--shop-muted);
        font-size: .88rem;
    }

    .shop-benefit i {
        display: grid;
        width: 2.2rem;
        height: 2.2rem;
        flex: 0 0 auto;
        place-items: center;
        border-radius: 11px;
        background: var(--shop-mint);
        color: var(--shop-teal);
        font-size: 1rem;
    }

    .shop-section-heading {
        display: flex;
        flex-wrap: wrap;
        align-items: end;
        justify-content: space-between;
        gap: 1rem;
        margin-bottom: 1rem;
    }

    .shop-section-heading h2 {
        margin: 0;
        font-size: clamp(1.45rem, 2.6vw, 2rem);
        font-weight: 800;
        letter-spacing: -.025em;
    }

    .shop-section-heading p {
        margin: .35rem 0 0;
        color: var(--shop-muted);
    }

    .shop-stores {
        margin-bottom: 2.7rem;
    }

    .shop-store-card {
        position: relative;
        min-height: 145px;
        overflow: hidden;
        border: 1px solid #e9eee9;
        border-radius: 19px;
        background: #fff;
        box-shadow: 0 8px 24px rgba(32, 48, 43, .045);
        transition: transform .18s ease, box-shadow .18s ease, border-color .18s ease;
    }

    .shop-store-card:hover,
    .shop-store-card:focus-visible {
        transform: translateY(-3px);
        border-color: #a9d2c3;
        box-shadow: 0 14px 30px rgba(32, 48, 43, .09);
    }

    .shop-store-card.is-selected {
        border: 2px solid var(--shop-teal);
        background: #f1f8f3;
    }

    .shop-store-card .card-body {
        display: flex;
        height: 100%;
        align-items: flex-start;
        gap: 1rem;
        padding: 1.2rem;
    }

    .shop-store-icon {
        display: grid;
        width: 3rem;
        height: 3rem;
        flex: 0 0 auto;
        place-items: center;
        border-radius: 15px;
        background: var(--shop-lilac);
        color: #62539b;
        font-size: 1.25rem;
    }

    .shop-store-card h3 {
        color: var(--shop-ink);
        font-size: 1rem;
        font-weight: 750;
    }

    .shop-store-arrow {
        position: absolute;
        right: 1rem;
        bottom: 1rem;
        color: var(--shop-teal);
    }

    .shop-cart-section {
        margin: 0 0 3rem;
        padding: 1.35rem;
        border: 1px solid #e7ece7;
        border-radius: 22px;
        background: #f9fbf8;
    }

    .shop-cart-section .card {
        border-radius: 16px;
    }

    .shop-cart-section .btn-primary,
    .shop-products .btn-primary {
        --bs-btn-bg: var(--shop-teal);
        --bs-btn-border-color: var(--shop-teal);
        --bs-btn-hover-bg: #28675f;
        --bs-btn-hover-border-color: #28675f;
    }

    .shop-products {
        scroll-margin-top: 1.5rem;
    }

    .shop-product-toolbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: .85rem;
        margin: 1rem 0 1.4rem;
    }

    .shop-filters {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
    }

    .shop-filter {
        padding: .48rem .85rem;
        border: 1px solid #dfe7df;
        border-radius: 999px;
        background: #fff;
        color: #52615b;
        font-size: .85rem;
        font-weight: 650;
    }

    .shop-filter[aria-pressed="true"] {
        border-color: var(--shop-ink);
        background: var(--shop-ink);
        color: #fff;
    }

    .shop-search {
        position: relative;
        width: min(100%, 270px);
    }

    .shop-search i {
        position: absolute;
        top: 50%;
        left: .85rem;
        transform: translateY(-50%);
        color: #77847c;
    }

    .shop-search input {
        min-height: 42px;
        padding-left: 2.4rem;
        border: 1px solid #dfe7df;
        border-radius: 999px;
    }

    .shop-product-image-frame {
        height: 235px;
        padding: 1rem;
        background: #f4f3ed;
    }

    .shop-product-col:nth-child(4n + 2) .shop-product-image-frame { background: #eef5eb; }
    .shop-product-col:nth-child(4n + 3) .shop-product-image-frame { background: #f7eee7; }
    .shop-product-col:nth-child(4n + 4) .shop-product-image-frame { background: #f0eef9; }

    .shop-product-card {
        overflow: hidden;
        border: 1px solid #e9eee9 !important;
        border-radius: 20px;
        box-shadow: 0 7px 22px rgba(32, 48, 43, .045) !important;
        transition: transform .18s ease, box-shadow .18s ease;
    }

    .shop-product-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 15px 34px rgba(32, 48, 43, .11) !important;
    }

    .shop-product-card .card-body {
        padding: 1.15rem;
    }

    .shop-product-card .shop-product-name {
        min-height: 2.7em;
        font-size: 1rem;
        font-weight: 750;
        line-height: 1.35;
    }

    .shop-product-price {
        color: var(--shop-teal);
        font-size: 1.15rem;
        font-weight: 800;
    }

    .shop-stock-status {
        border-radius: 999px;
        background: #e4f2e8 !important;
        color: #326b4b !important;
        font-weight: 700;
    }

    .shop-cart-fab {
        position: fixed;
        right: 1.25rem;
        bottom: 1.25rem;
        z-index: 1030;
        width: 3.5rem;
        height: 3.5rem;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-color: var(--shop-teal);
        background: var(--shop-teal);
        box-shadow: 0 8px 25px rgba(32, 48, 43, .22);
    }

    .shop-cart-fab > i {
        font-size: 1.35rem;
    }

    .shop-cart-count {
        position: absolute;
        top: -0.25rem;
        right: -0.25rem;
        min-width: 1.35rem;
        height: 1.35rem;
        padding: 0 0.25rem;
        border: 2px solid #fff;
        border-radius: 999px;
        background: var(--shop-coral);
        color: #fff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.75rem;
        font-weight: 700;
        line-height: 1;
    }

    @media (max-width: 767.98px) {
        .shop-topbar {
            align-items: flex-start;
        }

        .shop-nav-actions .btn {
            padding: .45rem .65rem;
            font-size: .78rem;
        }

        .shop-hero {
            grid-template-columns: 1fr;
            gap: 1.2rem;
            padding: 1.5rem;
            border-radius: 22px;
        }

        .shop-hero-art {
            min-height: 220px;
        }

        .shop-notebook {
            width: 145px;
            height: 185px;
        }

        .shop-pencil {
            height: 115px;
        }

        .shop-benefits {
            grid-template-columns: 1fr;
        }

        .shop-benefit {
            min-height: 55px;
        }

        .shop-search {
            width: 100%;
        }
    }
</style>

<main id="main-content" class="container py-4 shop-shell">
    <header class="shop-topbar">
        <a class="shop-brand" href="<?= base_url('shop') ?>" aria-label="CampusStock kampüs mağazası">
            <span class="shop-brand-mark"><i class="bi bi-journal-richtext" aria-hidden="true"></i></span>
            <span>CampusStock</span>
        </a>
        <nav class="shop-nav-actions" aria-label="Mağaza bağlantıları">
            <a class="btn btn-light border" href="<?= base_url('dashboard') ?>"><i class="bi bi-grid me-1"></i> Panel</a>
            <a class="btn btn-light border" href="<?= base_url('account/university') ?>"><i class="bi bi-mortarboard me-1"></i> Üniversite</a>
            <a class="btn btn-light border" href="<?= base_url('account/orders') ?>"><i class="bi bi-receipt me-1"></i> Siparişlerim</a>
            <?php $logoutButtonClass = 'btn btn-outline-secondary'; $logoutLabel = null; $logoutFormClass = 'd-inline'; include dirname(__DIR__) . '/partials/logout-form.php'; ?>
        </nav>
    </header>

    <section class="shop-hero mb-3" aria-labelledby="shop-hero-title">
        <div class="shop-hero-copy">
            <span class="shop-eyebrow"><i class="bi bi-stars" aria-hidden="true"></i> Kampüs hayatına hazır</span>
            <h1 id="shop-hero-title">Fikirlerin için<br><span>iyi bir başlangıç.</span></h1>
            <p>Notlarını, kalemlerini ve dönem boyunca işine yarayacakları kampüsündeki kırtasiyede bul.</p>
            <div class="shop-hero-cta">
                <a class="btn btn-primary" href="<?= $selectedStore ? '#products' : '#store-select-heading' ?>">
                    <?= $selectedStore ? 'Ürünlere göz at' : 'Kırtasiyeni seç' ?> <i class="bi bi-arrow-down-right ms-1" aria-hidden="true"></i>
                </a>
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
        <div class="shop-benefit"><i class="bi bi-bag-check" aria-hidden="true"></i><span>Siparişini gel-al olarak tamamla</span></div>
    </section>

    <?php if (!empty($shopFlash)): ?>
        <div class="alert alert-<?= e($shopFlash['type'] ?? 'info') ?> alert-dismissible fade show" role="status">
            <?= e($shopFlash['message'] ?? '') ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
        </div>
    <?php endif; ?>

    <?php if (empty($currentUser['universite_id'])): ?>
        <div class="alert alert-info" role="status">
            Sipariş verebilmek için hesabınıza üniversite bilgisi tanımlanmalıdır.
        </div>
    <?php elseif (!$stores): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body text-center py-5 text-muted">Üniversitenize bağlı aktif kırtasiye bulunamadı.</div>
        </div>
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
                        <a class="card shop-store-card h-100 text-decoration-none <?= $selectedStore && (int)$selectedStore['id'] === (int)$store['id'] ? 'is-selected' : '' ?>"
                           href="<?= base_url('shop?store_id=' . (int)$store['id']) ?>">
                            <div class="card-body">
                                <span class="shop-store-icon"><i class="bi bi-shop-window" aria-hidden="true"></i></span>
                                <div>
                                    <h3 class="mb-1"><?= e($store['name'] ?? 'Kampüs Kırtasiyesi') ?></h3>
                                    <p class="text-muted small mb-2"><?= e($store['address'] ?? 'Adres bilgisi bulunmuyor.') ?></p>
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

        <?php if ($selectedStore): ?>
            <?php
            $cartCanCheckout = !empty($cart['items']);
            foreach ($cart['items'] ?? [] as $cartItem) {
                if (
                    empty($cartItem['available']) ||
                    (int)$cartItem['quantity'] > (int)$cartItem['current_stock']
                ) {
                    $cartCanCheckout = false;
                }
            }
            $cartQuantity = (int)($cart['quantity'] ?? 0);
            ?>
            <section id="cart" class="shop-cart-section" aria-labelledby="cart-heading">
                <div class="shop-section-heading">
                    <div>
                        <h2 id="cart-heading">Sepetim</h2>
                        <p><?= e($selectedStore['name']) ?> · Siparişini gözden geçir</p>
                    </div>
                    <span class="badge rounded-pill text-bg-light border"><?= (int)($cart['quantity'] ?? 0) ?> ürün</span>
                </div>

                <?php if (!empty($cart['items'])): ?>
                    <div class="card border-0 shadow-sm mb-3">
                        <div class="card-body">
                            <?php foreach ($cart['items'] as $cartItem): ?>
                                <div class="d-flex flex-wrap align-items-center gap-3 py-3 border-bottom">
                                    <?php if (!empty($cartItem['image_url'])): ?>
                                        <img src="<?= e($cartItem['image_url']) ?>"
                                             alt="<?= e($cartItem['name']) ?>"
                                             width="64"
                                             height="64"
                                             class="rounded object-fit-contain bg-light p-1"
                                             loading="lazy"
                                             decoding="async">
                                    <?php else: ?>
                                        <div class="rounded bg-light d-flex align-items-center justify-content-center text-secondary"
                                             style="width: 64px; height: 64px;"
                                             aria-hidden="true">
                                            <i class="bi bi-image fs-4"></i>
                                        </div>
                                    <?php endif; ?>

                                    <div class="flex-grow-1">
                                        <div class="fw-semibold"><?= e($cartItem['name']) ?></div>
                                        <small class="text-muted">
                                            <?= number_format((float)$cartItem['sale_price'], 2, ',', '.') ?> ₺ ×
                                            <?= (int)$cartItem['quantity'] ?>
                                            <span class="js-cart-stock-warning <?= empty($cartItem['available']) || (int)$cartItem['quantity'] > (int)$cartItem['current_stock'] ? '' : 'd-none' ?>"
                                                  data-cart-stock-warning="<?= (int)$cartItem['id'] ?>">
                                                <?php if (empty($cartItem['available'])): ?>
                                                    · Ürün artık satışta değil
                                                <?php elseif ((int)$cartItem['quantity'] > (int)$cartItem['current_stock']): ?>
                                                    · Stok güncellendi (mevcut: <?= (int)$cartItem['current_stock'] ?>)
                                                <?php endif; ?>
                                            </span>
                                        </small>
                                    </div>

                                    <div class="fw-bold"><?= number_format((float)$cartItem['line_total'], 2, ',', '.') ?> ₺</div>

                                    <form action="<?= base_url('shop/cart/update') ?>" method="POST" class="d-flex gap-2 align-items-center">
                                        <?= \App\Helpers\Csrf::field() ?>
                                        <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
                                        <input type="hidden" name="product_id" value="<?= (int)$cartItem['id'] ?>">
                                        <label class="visually-hidden" for="cart-quantity-<?= (int)$cartItem['id'] ?>">Miktar: <?= e($cartItem['name']) ?></label>
                                        <input id="cart-quantity-<?= (int)$cartItem['id'] ?>"
                                               class="form-control form-control-sm text-end js-cart-quantity"
                                               type="number"
                                               name="quantity"
                                               min="0"
                                               max="<?= (int)$cartItem['current_stock'] ?>"
                                               value="<?= (int)$cartItem['quantity'] ?>"
                                               data-saved-quantity="<?= (int)$cartItem['quantity'] ?>"
                                               data-stock-product-id="<?= (int)$cartItem['id'] ?>"
                                               data-price="<?= e((string)$cartItem['sale_price']) ?>"
                                               style="width: 84px;">
                                        <button class="btn btn-outline-primary btn-sm" type="submit">Güncelle</button>
                                    </form>

                                    <form action="<?= base_url('shop/cart/remove') ?>" method="POST">
                                        <?= \App\Helpers\Csrf::field() ?>
                                        <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
                                        <input type="hidden" name="product_id" value="<?= (int)$cartItem['id'] ?>">
                                        <button class="btn btn-outline-danger btn-sm" type="submit" aria-label="<?= e($cartItem['name']) ?> ürününü sepetten çıkar">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            <?php endforeach; ?>

                            <div id="cart-unsaved-warning" class="alert alert-info mt-3 mb-0 d-none" role="status">
                                Miktar değişikliklerini sipariş vermeden önce Güncelle düğmesiyle kaydet.
                            </div>
                            <div class="d-flex justify-content-end pt-3">
                                <div class="fw-bold">Sepet toplamı: <span id="cart-total"><?= number_format((float)($cart['total'] ?? 0), 2, ',', '.') ?> ₺</span></div>
                            </div>
                        </div>
                    </div>

                    <div id="cart-stock-warning" class="alert alert-warning <?= $cartCanCheckout ? 'd-none' : '' ?>" role="status">
                        Sipariş vermeden önce stokta olmayan veya miktarı fazla olan ürünleri sepetten çıkarın ya da miktarını güncelleyin.
                    </div>

                    <form id="checkout-form" action="<?= base_url('shop/checkout') ?>" method="POST" class="card border-0 shadow-sm">
                        <?= \App\Helpers\Csrf::field() ?>
                        <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
                        <input type="hidden" name="demo_payment_confirmed" id="demo-payment-confirmed" value="0">
                        <div class="card-body">
                            <fieldset class="mb-4">
                                <legend class="h6 fw-bold mb-3">Teslimat</legend>
                                <div class="row g-3">
                                    <?php foreach ($deliveryOptions as $index => $option): ?>
                                        <div class="col-12 col-md-6">
                                            <label class="card h-100 p-3">
                                                <span class="d-flex gap-2 align-items-start">
                                                    <input class="form-check-input mt-1" type="radio" name="delivery_type"
                                                           value="<?= e($option['type']) ?>"
                                                           data-checkout-total="<?= e(number_format($option['total'], 2, ',', '.')) ?> ₺"
                                                           <?= $index === 0 ? 'checked' : '' ?> required>
                                                    <span>
                                                        <span class="fw-semibold d-block"><?= e($option['label']) ?></span>
                                                        <small class="text-muted">
                                                            <?php if ($option['type'] === \App\Enums\DeliveryType::Pickup->value): ?>
                                                                Siparişini kırtasiyeden Gel-Al koduyla teslim al. Ücretsiz.
                                                            <?php elseif ($option['fee'] > 0): ?>
                                                                Kargo ücreti <?= e(number_format($option['fee'], 2, ',', '.')) ?> ₺.
                                                                <?= e(number_format(\App\Enums\DeliveryType::FREE_SHIPPING_THRESHOLD, 2, ',', '.')) ?> ₺ ve üstü siparişlerde ücretsiz.
                                                            <?php else: ?>
                                                                Bu siparişte kargo ücretsiz.
                                                            <?php endif; ?>
                                                        </small>
                                                    </span>
                                                </span>
                                            </label>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </fieldset>

                            <h3 class="h6 fw-bold mb-3">Ödeme yöntemi</h3>
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label class="card h-100 p-3">
                                        <span class="d-flex gap-2 align-items-start">
                                            <input class="form-check-input mt-1" type="radio" name="payment_method" value="<?= e(\App\Enums\PaymentMethod::PayOnDelivery->value) ?>" checked required>
                                            <span>
                                                <span class="fw-semibold d-block">Teslimde öde</span>
                                                <small class="text-muted">Gel-Al'da kırtasiyede, kargoda kapıda ödersin.</small>
                                            </span>
                                        </span>
                                    </label>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="card h-100 p-3">
                                        <span class="d-flex gap-2 align-items-start">
                                            <input class="form-check-input mt-1" type="radio" name="payment_method" value="<?= e(\App\Enums\PaymentMethod::CardDemo->value) ?>" required>
                                            <span>
                                                <span class="fw-semibold d-block">Kartla ödeme (Demo)</span>
                                                <small class="text-muted">Gerçek tahsilat yapılmaz.</small>
                                            </span>
                                        </span>
                                    </label>
                                </div>
                            </div>

                            <div id="demo-card-fields" class="d-none mt-3">
                                <div class="alert alert-warning small" role="note">
                                    Demo ekranıdır: gerçek kart bilgisi girmeyin. Kart numarası ve güvenlik kodu sunucuya gönderilmez veya veritabanına kaydedilmez.
                                </div>
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="form-label" for="demo-cardholder">Kart üzerindeki ad</label>
                                        <input id="demo-cardholder" class="form-control" type="text" maxlength="100" autocomplete="off">
                                    </div>
                                    <div class="col-12 col-md-6">
                                        <label class="form-label" for="demo-card-number">Kart numarası</label>
                                        <input id="demo-card-number" class="form-control" type="text" inputmode="numeric" maxlength="23" autocomplete="off">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label" for="demo-card-expiry">Son kullanma</label>
                                        <input id="demo-card-expiry" class="form-control" type="text" inputmode="numeric" maxlength="5" placeholder="AA/YY" autocomplete="off">
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label" for="demo-card-cvc">Güvenlik kodu</label>
                                        <input id="demo-card-cvc" class="form-control" type="password" inputmode="numeric" maxlength="4" autocomplete="off">
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mt-4">
                                <div class="fw-bold">Ödenecek tutar: <span id="checkout-total" aria-live="polite"><?= e(number_format((float)($deliveryOptions[0]['total'] ?? 0), 2, ',', '.')) ?> ₺</span></div>
                                <button id="checkout-submit" class="btn btn-primary" type="submit" <?= $cartCanCheckout ? '' : 'disabled' ?>>
                                    <i class="bi bi-bag-check me-1"></i> Siparişi tamamla
                                </button>
                            </div>
                        </div>
                    </form>
                <?php else: ?>
                    <div class="card border-0 shadow-sm">
                        <div class="card-body text-center py-4 text-muted">Bu kırtasiye için sepetin boş. Ürün kartlarından sepete ekleyebilirsin.</div>
                    </div>
                <?php endif; ?>
            </section>

            <?php
            $productCategories = [];
            foreach ($products as $product) {
                $categoryName = trim((string)($product['category_name'] ?? ''));
                if ($categoryName !== '') {
                    $productCategories[$categoryName] = true;
                }
            }
            ?>
            <section id="products"
                     class="shop-products"
                     aria-labelledby="products-heading"
                     data-stock-snapshot-url="<?= e(base_url('shop/stock-snapshot?store_id=' . (int)$selectedStore['id'])) ?>">
                <div class="shop-section-heading">
                    <div>
                        <h2 id="products-heading"><?= e($selectedStore['name']) ?> ürünleri</h2>
                        <p>İhtiyacını seç, stoğu gör, kampüsten teslim al.</p>
                    </div>
                    <div class="text-end">
                        <span id="shop-product-count" class="badge rounded-pill text-bg-light border"><?= count($products) ?> ürün</span>
                        <div id="stock-sync-status" class="small text-muted mt-1" role="status" aria-live="polite">
                            Stoklar 15 saniyede bir yenilenir.
                        </div>
                    </div>
                </div>

                <?php if ($products): ?>
                    <div class="shop-product-toolbar">
                        <div class="shop-filters" role="group" aria-label="Ürün kategorileri">
                            <button class="shop-filter" type="button" data-shop-filter="*" aria-pressed="true">Tümü</button>
                            <?php foreach (array_keys($productCategories) as $categoryName): ?>
                                <button class="shop-filter" type="button" data-shop-filter="<?= e($categoryName) ?>" aria-pressed="false"><?= e($categoryName) ?></button>
                            <?php endforeach; ?>
                        </div>
                        <label class="shop-search">
                            <span class="visually-hidden">Ürün ara</span>
                            <i class="bi bi-search" aria-hidden="true"></i>
                            <input id="shop-search" class="form-control" type="search" placeholder="Ürünlerde ara">
                        </label>
                    </div>

                    <div class="row g-4" id="shop-products-grid">
                        <?php foreach ($products as $product): ?>
                            <?php
                            $stock = (int)floor((float)$product['current_stock']);
                            $imageUrl = trim((string)($product['image_url'] ?? ''));
                            $categoryName = trim((string)($product['category_name'] ?? ''));
                            ?>
                            <div class="col-12 col-sm-6 col-lg-4 shop-product-col"
                                 data-product-name="<?= e($product['name']) ?>"
                                 data-product-category="<?= e($categoryName) ?>">
                                <article class="card shop-product-card h-100" data-stock-product="<?= (int)$product['id'] ?>">
                                    <div class="shop-product-image-frame bg-light rounded-top overflow-hidden">
                                        <?php if ($imageUrl !== ''): ?>
                                            <img src="<?= e($imageUrl) ?>"
                                                 alt="<?= e($product['name']) ?>"
                                                 class="w-100 h-100 object-fit-contain p-3 js-product-image"
                                                 loading="lazy"
                                                 decoding="async">
                                            <div class="d-none w-100 h-100 align-items-center justify-content-center text-secondary js-product-image-fallback"
                                                 aria-hidden="true">
                                                <i class="bi bi-image fs-1"></i>
                                            </div>
                                        <?php else: ?>
                                            <div class="d-flex w-100 h-100 align-items-center justify-content-center text-secondary"
                                                 aria-hidden="true">
                                                <i class="bi bi-image fs-1"></i>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-body d-flex flex-column">
                                        <?php if ($categoryName !== ''): ?>
                                            <small class="text-uppercase fw-semibold text-muted mb-1"><?= e($categoryName) ?></small>
                                        <?php endif; ?>
                                        <h3 class="shop-product-name mb-2"><?= e($product['name']) ?></h3>
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <span class="shop-product-price"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> ₺</span>
                                            <span class="badge shop-stock-status js-product-stock">Stok: <?= $stock ?></span>
                                        </div>
                                        <form action="<?= base_url('shop/cart/add') ?>" method="POST" class="mt-auto">
                                            <?= \App\Helpers\Csrf::field() ?>
                                            <input type="hidden" name="store_id" value="<?= (int)$selectedStore['id'] ?>">
                                            <input type="hidden" name="product_id" value="<?= (int)$product['id'] ?>">
                                            <label class="form-label small mb-1" for="add-quantity-<?= (int)$product['id'] ?>">Miktar</label>
                                            <div class="input-group">
                                                <input id="add-quantity-<?= (int)$product['id'] ?>"
                                                       class="form-control text-end"
                                                       type="number"
                                                       name="quantity"
                                                       min="1"
                                                       max="<?= $stock ?>"
                                                       data-stock-product-id="<?= (int)$product['id'] ?>"
                                                       value="1"
                                                       required>
                                                <button class="btn btn-primary js-stock-add" type="submit" <?= $stock <= 0 ? 'disabled' : '' ?>>
                                                    <i class="bi bi-cart-plus me-1"></i> Sepete ekle
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </article>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div id="shop-filter-empty" class="alert alert-light border mt-3" role="status" hidden>
                        Aramanla eşleşen ürün bulunamadı. Başka bir kelime veya kategori deneyebilirsin.
                    </div>
                <?php else: ?>
                    <div class="card border-0 shadow-sm">
                        <div class="card-body text-center py-5 text-muted">Bu kırtasiyede şu anda stokta olan ürün bulunmuyor.</div>
                    </div>
                <?php endif; ?>
            </section>

            <a class="shop-cart-fab btn btn-primary shadow"
               href="#cart"
               aria-label="Sepete git, <?= $cartQuantity ?> ürün">
                <i class="bi bi-bag" aria-hidden="true"></i>
                <?php if ($cartQuantity > 0): ?>
                    <span class="shop-cart-count" aria-hidden="true"><?= $cartQuantity ?></span>
                <?php endif; ?>
            </a>
        <?php else: ?>
            <div class="alert alert-light border" role="status">Ürünleri görüntülemek için yukarıdan bir kırtasiye seçin.</div>
        <?php endif; ?>
    <?php endif; ?>
</main>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const quantityInputs = document.querySelectorAll('.js-cart-quantity');
        // Ödenecek tutar (kargo dahil) sunucudan gelir; kaydedilmemiş miktar değişikliğinde yalnızca sepet toplamı güncellenir.
        const totalElements = [
            document.getElementById('cart-total')
        ];
        const unsavedWarning = document.getElementById('cart-unsaved-warning');
        const currency = new Intl.NumberFormat('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const checkoutForm = document.getElementById('checkout-form');
        const checkoutSubmit = document.getElementById('checkout-submit');
        const cartStockWarning = document.getElementById('cart-stock-warning');
        const demoCardFields = document.getElementById('demo-card-fields');
        const demoPaymentConfirmed = document.getElementById('demo-payment-confirmed');
        const productsSection = document.getElementById('products');
        const stockSyncStatus = document.getElementById('stock-sync-status');
        const shopSearch = document.getElementById('shop-search');
        const shopProductColumns = Array.from(document.querySelectorAll('.shop-product-col'));
        const shopFilterButtons = Array.from(document.querySelectorAll('[data-shop-filter]'));
        const shopFilterEmpty = document.getElementById('shop-filter-empty');
        const shopProductCount = document.getElementById('shop-product-count');
        let selectedCategory = '*';

        function normalizeShopText(value) {
            return String(value || '').toLocaleLowerCase('tr-TR').trim();
        }

        function filterShopProducts() {
            const query = normalizeShopText(shopSearch ? shopSearch.value : '');
            let visibleCount = 0;
            shopProductColumns.forEach(function (column) {
                const matchesName = normalizeShopText(column.dataset.productName).includes(query);
                const matchesCategory = selectedCategory === '*' ||
                    normalizeShopText(column.dataset.productCategory) === normalizeShopText(selectedCategory);
                const visible = matchesName && matchesCategory;
                column.hidden = !visible;
                if (visible) visibleCount++;
            });
            if (shopProductCount) {
                shopProductCount.textContent = visibleCount + ' ürün';
            }
            if (shopFilterEmpty) {
                shopFilterEmpty.hidden = visibleCount > 0;
            }
        }

        shopFilterButtons.forEach(function (button) {
            button.addEventListener('click', function () {
                selectedCategory = button.dataset.shopFilter || '*';
                shopFilterButtons.forEach(function (filterButton) {
                    filterButton.setAttribute('aria-pressed', String(filterButton === button));
                });
                filterShopProducts();
            });
        });
        if (shopSearch) {
            shopSearch.addEventListener('input', filterShopProducts);
        }
        filterShopProducts();

        function showImageFallback(image) {
            image.classList.add('d-none');
            const fallback = image.parentElement.querySelector('.js-product-image-fallback');
            if (fallback) {
                fallback.classList.remove('d-none');
                fallback.classList.add('d-flex');
            }
        }

        document.querySelectorAll('.js-product-image').forEach(function (image) {
            image.addEventListener('error', function () {
                showImageFallback(image);
            }, { once: true });
            if (image.complete && image.naturalWidth === 0) {
                showImageFallback(image);
            }
        });

        function updateTotal() {
            let total = 0;
            let hasUnsavedChanges = false;
            quantityInputs.forEach(function (input) {
                total += Math.max(0, Number(input.value) || 0) * Number(input.dataset.price || 0);
                if (Number(input.value) !== Number(input.dataset.savedQuantity)) {
                    hasUnsavedChanges = true;
                }
            });
            totalElements.forEach(function (element) {
                if (element) element.textContent = currency.format(total) + ' ₺';
            });
            if (unsavedWarning) {
                unsavedWarning.classList.toggle('d-none', !hasUnsavedChanges);
            }
        }

        quantityInputs.forEach(function (input) {
            input.addEventListener('input', updateTotal);
        });

        async function refreshStockSnapshot() {
            if (!productsSection || document.hidden || refreshStockSnapshot.running) {
                return;
            }

            refreshStockSnapshot.running = true;
            try {
                const response = await fetch(productsSection.dataset.stockSnapshotUrl, {
                    method: 'GET',
                    cache: 'no-store',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' }
                });
                if (!response.ok) {
                    throw new Error('Stok servisi HTTP ' + response.status + ' yanıtı verdi.');
                }

                const snapshot = await response.json();
                if (!Array.isArray(snapshot.products)) {
                    throw new Error('Stok servisi beklenen veriyi döndürmedi.');
                }

                const stocks = new Map();
                snapshot.products.forEach(function (product) {
                    const productId = Number(product.id);
                    const stock = Number(product.stock);
                    if (Number.isInteger(productId) && productId > 0 && Number.isFinite(stock)) {
                        stocks.set(productId, Math.max(0, Math.floor(stock)));
                    }
                });

                const productCards = new Map();
                productsSection.querySelectorAll('[data-stock-product]').forEach(function (card) {
                    productCards.set(Number(card.dataset.stockProduct), card);
                });

                const newlyAvailableProduct = Array.from(stocks.entries()).some(function ([productId, stock]) {
                    return stock > 0 && !productCards.has(productId);
                });
                const hasUnsavedChanges = Array.from(quantityInputs).some(function (input) {
                    return Number(input.value) !== Number(input.dataset.savedQuantity);
                });
                if (newlyAvailableProduct && !hasUnsavedChanges) {
                    window.location.reload();
                    return;
                }

                productCards.forEach(function (card, productId) {
                    const stock = stocks.get(productId) || 0;
                    const stockLabel = card.querySelector('.js-product-stock');
                    const quantityInput = card.querySelector('[data-stock-product-id]');
                    const addButton = card.querySelector('.js-stock-add');

                    if (stockLabel) stockLabel.textContent = 'Stok: ' + stock;
                    if (quantityInput) {
                        quantityInput.max = String(stock);
                        quantityInput.disabled = stock <= 0;
                    }
                    if (addButton) addButton.disabled = stock <= 0;
                });

                let cartHasInvalidStock = false;
                quantityInputs.forEach(function (input) {
                    const productId = Number(input.dataset.stockProductId);
                    const stock = stocks.get(productId) || 0;
                    const savedQuantity = Number(input.dataset.savedQuantity);
                    const warning = document.querySelector('[data-cart-stock-warning="' + productId + '"]');

                    input.max = String(stock);
                    if (savedQuantity > stock) {
                        cartHasInvalidStock = true;
                        if (warning) {
                            warning.textContent = ' · Stok güncellendi (mevcut: ' + stock + ')';
                            warning.classList.remove('d-none');
                        }
                    } else if (warning) {
                        warning.textContent = '';
                        warning.classList.add('d-none');
                    }
                });

                if (checkoutSubmit) checkoutSubmit.disabled = cartHasInvalidStock;
                if (cartStockWarning) cartStockWarning.classList.toggle('d-none', !cartHasInvalidStock);
                if (stockSyncStatus) {
                    stockSyncStatus.textContent = 'Stok güncel: ' + new Date(snapshot.updated_at).toLocaleTimeString('tr-TR');
                    stockSyncStatus.classList.remove('text-danger');
                    stockSyncStatus.classList.add('text-muted');
                }

                if (newlyAvailableProduct && hasUnsavedChanges && stockSyncStatus) {
                    stockSyncStatus.textContent = 'Yeni stok bulundu; sepet değişikliklerinizi kaydedip sayfayı yenileyin.';
                }
            } catch (error) {
                console.error('Mağaza stok bilgileri yenilenemedi:', error);
                if (stockSyncStatus) {
                    stockSyncStatus.textContent = 'Stok yenilenemedi; gösterilen değerler son alınan bilgilerdir.';
                    stockSyncStatus.classList.remove('text-muted');
                    stockSyncStatus.classList.add('text-danger');
                }
            } finally {
                refreshStockSnapshot.running = false;
            }
        }

        if (productsSection) {
            refreshStockSnapshot();
            window.setInterval(refreshStockSnapshot, 15000);
            document.addEventListener('visibilitychange', function () {
                if (!document.hidden) refreshStockSnapshot();
            });
        }

        if (checkoutForm && demoCardFields && demoPaymentConfirmed) {
            const paymentChoices = checkoutForm.querySelectorAll('input[name="payment_method"]');
            const demoInputs = demoCardFields.querySelectorAll('input');

            checkoutForm.addEventListener('submit', function (event) {
                const hasUnsavedChanges = Array.from(quantityInputs).some(function (input) {
                    return Number(input.value) !== Number(input.dataset.savedQuantity);
                });
                if (hasUnsavedChanges) {
                    event.preventDefault();
                    if (unsavedWarning) unsavedWarning.classList.remove('d-none');
                    quantityInputs[0]?.focus();
                }
            });

            function updatePaymentFields() {
                const demoSelected = checkoutForm.querySelector('input[name="payment_method"]:checked')?.value === 'online_card_demo';
                demoCardFields.classList.toggle('d-none', !demoSelected);
                demoInputs.forEach(function (input) {
                    input.required = demoSelected;
                });
                demoPaymentConfirmed.value = '0';
            }

            paymentChoices.forEach(function (choice) {
                choice.addEventListener('change', updatePaymentFields);
            });

            const checkoutTotal = document.getElementById('checkout-total');
            checkoutForm.querySelectorAll('input[name="delivery_type"]').forEach(function (choice) {
                choice.addEventListener('change', function () {
                    if (checkoutTotal && choice.checked) checkoutTotal.textContent = choice.dataset.checkoutTotal;
                });
            });
            checkoutForm.addEventListener('submit', function () {
                const demoSelected = checkoutForm.querySelector('input[name="payment_method"]:checked')?.value === 'online_card_demo';
                demoPaymentConfirmed.value = demoSelected ? '1' : '0';
            });
            updatePaymentFields();
        }
    });
</script>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
