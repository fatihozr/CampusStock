<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= asset('css/style.css') ?>" rel="stylesheet">
    <style>
        :root { --store-orange: #f27a1a; --store-dark: #1f2937; }
        body { background: #f5f5f6; color: var(--store-dark); }
        .store-header { background: #fff; border-bottom: 1px solid #ececec; position: sticky; top: 0; z-index: 1000; }
        .store-logo { color: var(--store-orange); font-size: 1.5rem; font-weight: 800; letter-spacing: -.5px; }
        .store-search { position: relative; max-width: 680px; flex: 1; }
        .store-search input { height: 44px; border: 0; border-radius: 8px; background: #f1f1f2; padding-left: 18px; padding-right: 48px; }
        .store-search input:focus { background: #fff; box-shadow: 0 0 0 2px rgba(242,122,26,.25); }
        .store-search button { position: absolute; right: 5px; top: 5px; height: 34px; width: 40px; border: 0; background: transparent; color: var(--store-orange); }
        .store-action { color: #252525; text-decoration: none; text-align: center; min-width: 64px; font-size: .75rem; }
        .store-action i { display: block; font-size: 1.25rem; }
        .category-bar { background: #fff; border-bottom: 1px solid #ececec; }
        .category-link { border: 0; background: transparent; color: #404040; font-size: .88rem; font-weight: 600; padding: 12px 13px; white-space: nowrap; }
        .category-link:hover, .category-link.active { color: var(--store-orange); border-bottom: 3px solid var(--store-orange); }
        .hero-banner { min-height: 190px; border-radius: 12px; background: linear-gradient(120deg,#fff1e5 0%,#ffe0bc 55%,#f7b75f 100%); overflow: hidden; }
        .hero-banner h1 { font-size: 2rem; }
        .product-card { border: 1px solid #ededed; border-radius: 10px; background: #fff; transition: .18s ease; overflow: hidden; }
        .product-card:hover { box-shadow: 0 8px 24px rgba(0,0,0,.10); transform: translateY(-2px); }
        .product-image { height: 190px; display: flex; align-items: center; justify-content: center; background: #fafafa; }
        .product-image i { font-size: 4.5rem; color: #d8d8d8; }
        .product-card .badge { background: #fff4ec !important; color: #c95f0b !important; }
        .product-name { min-height: 44px; line-height: 1.35; font-size: .92rem; }
        .product-price { color: var(--store-orange); font-size: 1.05rem; font-weight: 800; }
        .stock-text { color: #6b7280; font-size: .78rem; }
        .buy-button { background: var(--store-orange); border: 1px solid var(--store-orange); color: #fff; font-weight: 700; }
        .buy-button:hover { background: #dc6810; border-color: #dc6810; color: #fff; }
    </style>
</head>
<body>
    <header class="store-header">
        <div class="container py-3">
            <div class="d-flex align-items-center gap-3">
                <a class="store-logo text-decoration-none" href="<?= base_url('store') ?>">
                    campus<strong>stock</strong>
                </a>
                <form class="store-search d-none d-md-flex" id="productSearchForm">
                    <input type="search" id="productSearch" class="form-control" placeholder="Ürün, kategori veya marka ara">
                    <button type="submit" aria-label="Ara"><i class="bi bi-search fs-5"></i></button>
                </form>
                <div class="ms-auto d-flex align-items-center gap-1">
                    <?php if (\App\Helpers\Auth::check()): ?>
                        <a class="store-action" href="<?= base_url('store/orders') ?>">
                            <i class="bi bi-person"></i>
                            <span><?= e($currentUser['first_name'] ?? 'Hesabım') ?></span>
                        </a>
                    <?php else: ?>
                        <a class="store-action" href="<?= base_url('login') ?>">
                            <i class="bi bi-person"></i>
                            <span>Giriş Yap</span>
                        </a>
                    <?php endif ?>
                    <a class="store-action" href="<?= base_url('store/orders') ?>">
                        <i class="bi bi-heart"></i>
                        <span>Favorilerim</span>
                    </a>
                    <a class="store-action" href="<?= base_url('store/orders') ?>">
                        <i class="bi bi-bag"></i>
                        <span>Sepetim</span>
                    </a>
                    <a class="store-action" href="<?= base_url('logout') ?>">
                        <i class="bi bi-box-arrow-right"></i>
                        <span>Çıkış</span>
                    </a>
                </div>
            </div>
        </div>
    </header>

    <nav class="category-bar">
        <div class="container overflow-auto">
            <div class="d-flex align-items-center" style="min-width:max-content">
                <button type="button" class="category-link active" data-category="all">Tüm Ürünler</button>
                <?php foreach ($categories as $category): ?>
                    <button type="button" class="category-link" data-category="<?= e($category['name']) ?>"><?= e($category['name']) ?></button>
                <?php endforeach ?>
            </div>
        </div>
    </nav>

    <main class="container py-4">
        <div class="hero-banner d-flex align-items-center px-4 px-md-5 mb-4">
            <div class="py-4">
                <span class="badge rounded-pill text-dark bg-white mb-2 px-3 py-2">KAMPÜS KIRTASİYESİ</span>
                <h1 class="fw-bold mb-2">Derslere hazır, markete gerek yok</h1>
                <p class="mb-0 text-secondary">Ürününü seç, sipariş ver ve kampüs kırtasiyesinden Gel-Al koduyla teslim al.</p>
            </div>
        </div>

        <?php if (!empty($_SESSION['flash_success'])): ?>
            <div class="alert alert-success"><?= e($_SESSION['flash_success']) ?></div>
            <?php unset($_SESSION['flash_success']); ?>
        <?php endif ?>
        <?php if (!empty($_SESSION['flash_error'])): ?>
            <div class="alert alert-danger"><?= e($_SESSION['flash_error']) ?></div>
            <?php unset($_SESSION['flash_error']); ?>
        <?php endif ?>

        <div class="d-flex align-items-center justify-content-between mb-3">
            <h2 class="h5 fw-bold mb-0">Öne Çıkan Ürünler</h2>
            <span class="text-muted small" id="productCount"><?= count($products) ?> ürün</span>
        </div>

        <div class="row g-3" id="productGrid">
            <?php foreach ($products as $product): ?>
                <div class="col-6 col-md-4 col-lg-3 product-item"
                     data-name="<?= e(mb_strtolower($product['name'] . ' ' . ($product['brand_name'] ?? '') . ' ' . ($product['category_name'] ?? ''), 'UTF-8')) ?>"
                     data-category="<?= e($product['category_name'] ?? '') ?>">
                    <article class="product-card h-100">
                        <div class="product-image">
                            <i class="bi bi-pencil-square"></i>
                        </div>
                        <div class="p-3">
                            <span class="badge mb-2"><?= e($product['category_name'] ?? 'Kırtasiye') ?></span>
                            <h3 class="product-name fw-semibold mb-2"><?= e($product['name']) ?></h3>
                            <div class="d-flex align-items-center justify-content-between mb-3">
                                <span class="product-price"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> TL</span>
                                <span class="stock-text"><?= (float)$product['current_stock'] ?> <?= e($product['unit']) ?> stokta</span>
                            </div>
                            <form action="<?= base_url('store/order') ?>" method="POST" class="d-flex gap-2">
                                <?= \App\Helpers\Csrf::field() ?>
                                <input type="hidden" name="product_id" value="<?= (int) $product['id'] ?>">
                                <input type="number" name="quantity" class="form-control" value="1" min="1" max="<?= (int) $product['current_stock'] ?>" aria-label="Adet">
                                <button class="btn buy-button flex-grow-1" type="submit" <?= (float)$product['current_stock'] <= 0 ? 'disabled' : '' ?>>
                                    <i class="bi bi-bag-plus me-1"></i>Sepete Ekle
                                </button>
                            </form>
                        </div>
                    </article>
                </div>
            <?php endforeach; ?>
        </div>
        <div id="noProducts" class="text-center text-muted py-5 d-none">
            <i class="bi bi-search fs-1 d-block mb-2"></i>
            Aradığınız ürüne ait sonuç bulunamadı.
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const searchInput = document.getElementById('productSearch');
        const productItems = Array.from(document.querySelectorAll('.product-item'));
        const categoryLinks = Array.from(document.querySelectorAll('.category-link'));
        let selectedCategory = 'all';

        function filterProducts() {
            const search = (searchInput?.value || '').toLocaleLowerCase('tr-TR').trim();
            let visible = 0;
            productItems.forEach(item => {
                const matchesSearch = !search || item.dataset.name.includes(search);
                const matchesCategory = selectedCategory === 'all' || item.dataset.category === selectedCategory;
                const show = matchesSearch && matchesCategory;
                item.classList.toggle('d-none', !show);
                if (show) visible++;
            });
            document.getElementById('productCount').textContent = visible + ' ürün';
            document.getElementById('noProducts').classList.toggle('d-none', visible !== 0);
        }

        searchInput?.addEventListener('input', filterProducts);
        document.getElementById('productSearchForm')?.addEventListener('submit', event => {
            event.preventDefault();
            filterProducts();
        });
        categoryLinks.forEach(link => link.addEventListener('click', () => {
            categoryLinks.forEach(item => item.classList.remove('active'));
            link.classList.add('active');
            selectedCategory = link.dataset.category;
            filterProducts();
        }));
    </script>
</body>
</html>
