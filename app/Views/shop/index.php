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
</style>

<main id="main-content" class="container py-4">
    <header class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <a class="small text-decoration-none" href="<?= base_url('dashboard') ?>">
                <i class="bi bi-arrow-left me-1"></i> Öğrenci paneline dön
            </a>
            <h1 class="h3 fw-bold mt-2 mb-1">Kampüs mağazası</h1>
            <p class="text-muted mb-0">Ürünlerini seç, siparişini ver ve kırtasiyeden teslim al.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-primary" href="<?= base_url('account/university') ?>">
                <i class="bi bi-mortarboard me-1"></i> Üniversiteyi değiştir
            </a>
            <a class="btn btn-outline-primary" href="<?= base_url('account/orders') ?>">
                <i class="bi bi-receipt me-1"></i> Siparişlerim
            </a>
            <a class="btn btn-outline-secondary" href="<?= base_url('logout') ?>">
                <i class="bi bi-box-arrow-right me-1"></i> Çıkış
            </a>
        </div>
    </header>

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
        <section class="mb-4" aria-labelledby="store-select-heading">
            <h2 id="store-select-heading" class="h5 fw-bold mb-3">Üniversitenizdeki kırtasiyeler</h2>
            <div class="row g-3">
                <?php foreach ($stores as $store): ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <a class="card h-100 text-decoration-none border-<?= $selectedStore && (int)$selectedStore['id'] === (int)$store['id'] ? 'primary' : '0' ?> shadow-sm"
                           href="<?= base_url('shop?store_id=' . (int)$store['id']) ?>">
                            <div class="card-body">
                                <div class="d-flex align-items-start gap-3">
                                    <div class="rounded-3 bg-primary-subtle text-primary p-3">
                                        <i class="bi bi-shop fs-4"></i>
                                    </div>
                                    <div>
                                        <h3 class="h6 fw-bold text-dark mb-1"><?= e($store['name'] ?? 'Kampüs Kırtasiyesi') ?></h3>
                                        <p class="text-muted small mb-0"><?= e($store['address'] ?? 'Adres bilgisi bulunmuyor.') ?></p>
                                    </div>
                                </div>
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
            <section id="cart" class="mb-5" aria-labelledby="cart-heading">
                <div class="d-flex justify-content-between align-items-end mb-3">
                    <div>
                        <h2 id="cart-heading" class="h5 fw-bold mb-1">Sepetim</h2>
                        <p class="text-muted small mb-0"><?= e($selectedStore['name']) ?> için kayıtlı sepetin</p>
                    </div>
                    <span class="badge text-bg-primary"><?= (int)($cart['quantity'] ?? 0) ?> ürün</span>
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
                            <h3 class="h6 fw-bold mb-3">Ödeme yöntemi</h3>
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label class="card h-100 p-3">
                                        <span class="d-flex gap-2 align-items-start">
                                            <input class="form-check-input mt-1" type="radio" name="payment_method" value="cash_pickup" checked required>
                                            <span>
                                                <span class="fw-semibold d-block">Kırtasiyeden Gel-Al</span>
                                                <small class="text-muted">Ödemeyi siparişi teslim alırken yap.</small>
                                            </span>
                                        </span>
                                    </label>
                                </div>
                                <div class="col-12 col-md-6">
                                    <label class="card h-100 p-3">
                                        <span class="d-flex gap-2 align-items-start">
                                            <input class="form-check-input mt-1" type="radio" name="payment_method" value="online_card_demo" required>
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
                                <div class="fw-bold">Ödenecek tutar: <span id="checkout-total"><?= number_format((float)($cart['total'] ?? 0), 2, ',', '.') ?> ₺</span></div>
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

            <section id="products"
                     aria-labelledby="products-heading"
                     data-stock-snapshot-url="<?= e(base_url('shop/stock-snapshot?store_id=' . (int)$selectedStore['id'])) ?>">
                <div class="d-flex justify-content-between align-items-end mb-3">
                    <div>
                        <h2 id="products-heading" class="h5 fw-bold mb-1"><?= e($selectedStore['name']) ?> ürünleri</h2>
                        <p class="text-muted small mb-0">Fiyat ve stok bilgisi seçtiğiniz kırtasiyeye aittir.</p>
                    </div>
                    <div class="text-end">
                        <span class="badge text-bg-primary"><?= count($products) ?> ürün</span>
                        <div id="stock-sync-status" class="small text-muted mt-1" role="status" aria-live="polite">
                            Stoklar 5 saniyede bir yenilenir.
                        </div>
                    </div>
                </div>

                <?php if ($products): ?>
                    <div class="row g-3">
                        <?php foreach ($products as $product): ?>
                            <?php
                            $stock = (int)floor((float)$product['current_stock']);
                            $imageUrl = trim((string)($product['image_url'] ?? ''));
                            ?>
                            <div class="col-12 col-md-4">
                                <article class="card h-100 border shadow-sm" data-stock-product="<?= (int)$product['id'] ?>">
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
                                        <?php if (!empty($product['category_name'])): ?>
                                            <small class="text-muted mb-1"><?= e($product['category_name']) ?></small>
                                        <?php endif; ?>
                                        <h3 class="h6 fw-bold mb-2"><?= e($product['name']) ?></h3>
                                        <div class="d-flex justify-content-between align-items-center mb-3">
                                            <span class="fw-bold text-primary"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> ₺</span>
                                            <span class="badge text-bg-light js-product-stock">Stok: <?= $stock ?></span>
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
        const totalElements = [
            document.getElementById('cart-total'),
            document.getElementById('checkout-total')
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
            window.setInterval(refreshStockSnapshot, 5000);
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
            checkoutForm.addEventListener('submit', function () {
                const demoSelected = checkoutForm.querySelector('input[name="payment_method"]:checked')?.value === 'online_card_demo';
                demoPaymentConfirmed.value = demoSelected ? '1' : '0';
            });
            updatePaymentFields();
        }
    });
</script>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
