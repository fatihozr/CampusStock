<?php
require_once dirname(__DIR__) . '/partials/header.php';
require_once dirname(__DIR__) . '/partials/sidebar.php';
?>

<div class="content-wrapper p-3" style="min-height: calc(100vh - 65px); background: #F1F5F9;">
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-white py-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h4 class="mb-1 fw-bold text-dark"><i class="bi bi-cart4 text-primary me-2"></i>Hızlı Satış</h4>
                            <small class="text-muted">Ürün adı, kategori, fiyat ve stok bilgileri</small>
                        </div>
                        <input type="search" id="searchProductInput" class="form-control" style="max-width: 260px;" placeholder="Ürün adı veya açıklama ara">
                    </div>
                    <div class="d-flex gap-2 overflow-auto pt-3" id="categoryFilters">
                        <button type="button" class="btn btn-sm btn-primary cat-filter-btn active" data-cat-id="">Tüm kategoriler</button>
                        <?php foreach ($categories as $category): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary cat-filter-btn text-nowrap" data-cat-id="<?= (int)$category['id'] ?>">
                                <?= e($category['name']) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="card-body overflow-auto" style="max-height: calc(100vh - 230px);">
                    <div class="row g-2" id="productListContainer">
                        <?php foreach ($featuredProducts as $product): ?>
                            <?php $productJson = json_encode($product, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG); ?>
                            <div class="col-md-4 col-sm-6 product-card-col"
                                 data-cat-id="<?= (int)$product['category_id'] ?>"
                                 data-name="<?= e(mb_strtolower($product['name'], 'UTF-8')) ?>"
                                 data-description="<?= e(mb_strtolower($product['description'] ?? '', 'UTF-8')) ?>">
                                <button type="button"
                                        class="card h-100 w-100 border p-2 text-start product-select-card"
                                        data-product="<?= e($productJson ?: '{}') ?>"
                                        <?= (float)$product['current_stock'] <= 0 ? 'disabled' : '' ?>>
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <span class="badge bg-light text-dark border"><?= e($product['category_name']) ?></span>
                                        <span class="badge <?= (float)$product['current_stock'] > 0 ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>">
                                            Stok: <?= (int)$product['current_stock'] ?>
                                        </span>
                                    </div>
                                    <span class="fw-bold text-dark mb-2"><?= e($product['name']) ?></span>
                                    <span class="small text-muted flex-grow-1"><?= e($product['description'] ?? '') ?></span>
                                    <span class="fw-bold fs-5 text-primary mt-2"><?= number_format((float)$product['sale_price'], 2, ',', '.') ?> ₺</span>
                                </button>
                            </div>
                        <?php endforeach; ?>
                        <?php if (empty($featuredProducts)): ?>
                            <div class="col-12 text-center text-muted py-5">Gösterilecek ürün bulunamadı.</div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100 d-flex flex-column">
                <div class="card-header bg-white py-3">
                    <label for="customerSelect" class="form-label small fw-bold text-muted mb-1">Müşteri (isteğe bağlı)</label>
                    <select id="customerSelect" class="form-select form-select-sm">
                        <option value="">Genel müşteri</option>
                        <?php foreach ($customers as $customer): ?>
                            <option value="<?= e((string)$customer['id']) ?>">
                                <?= e(trim(($customer['first_name'] ?? '') . ' ' . ($customer['last_name'] ?? ''))) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="card-body p-0 overflow-auto flex-grow-1" style="max-height: calc(100vh - 360px); min-height: 220px;">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light sticky-top small text-muted">
                            <tr>
                                <th>Ürün</th>
                                <th class="text-center" style="width: 100px;">Adet</th>
                                <th class="text-end" style="width: 100px;">Toplam</th>
                                <th style="width: 42px;"></th>
                            </tr>
                        </thead>
                        <tbody id="cartTableBody"></tbody>
                    </table>
                    <div id="cartEmptyMessage" class="text-center py-5 text-muted">
                        <i class="bi bi-basket3 display-4 opacity-50 mb-2"></i>
                        <p class="mb-0 fw-medium">Sepetiniz boş.</p>
                        <small>Soldan stokta bulunan bir ürün seçin.</small>
                    </div>
                </div>

                <div class="card-footer bg-light border-top p-3 mt-auto">
                    <div class="d-flex justify-content-between align-items-center py-2 px-3 bg-white rounded border mb-3">
                        <span class="fs-5 fw-bold text-dark">TOPLAM</span>
                        <span class="fs-4 fw-bolder text-primary" id="summaryGrandTotal">0,00 ₺</span>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <button type="button" class="btn btn-success w-100 py-2 fw-bold" data-payment-method="cash">
                                <i class="bi bi-cash-stack me-1"></i>Nakit
                            </button>
                        </div>
                        <div class="col-6">
                            <button type="button" class="btn btn-primary w-100 py-2 fw-bold" data-payment-method="credit_card">
                                <i class="bi bi-credit-card me-1"></i>Kart
                            </button>
                        </div>
                    </div>
                    <div id="checkoutError" class="alert alert-danger mt-3 mb-0 d-none" role="alert"></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="receiptModal" tabindex="-1" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content shadow-lg border-0">
            <div class="modal-header bg-success text-white py-2">
                <h6 class="modal-title fw-bold"><i class="bi bi-check-circle-fill me-2"></i>Satış Tamamlandı</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body p-3 font-monospace small" id="thermalReceiptContent" style="background: #FAFAFA;"></div>
            <div class="modal-footer p-2 bg-light d-flex justify-content-between">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Yeni satış</button>
                <button type="button" class="btn btn-primary btn-sm" id="printReceiptButton"><i class="bi bi-printer-fill me-1"></i>Fişi yazdır</button>
            </div>
        </div>
    </div>
</div>

<script>
let cart = [];
const formatCurrency = amount => `${Number(amount).toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ₺`;

document.querySelectorAll('.product-select-card').forEach(button => {
    button.addEventListener('click', () => addToCart(JSON.parse(button.dataset.product)));
});

document.querySelectorAll('.cat-filter-btn').forEach(button => {
    button.addEventListener('click', () => {
        document.querySelectorAll('.cat-filter-btn').forEach(filter => {
            filter.classList.toggle('btn-primary', filter === button);
            filter.classList.toggle('active', filter === button);
            filter.classList.toggle('btn-outline-secondary', filter !== button);
        });
        filterCatalog();
    });
});

document.getElementById('searchProductInput').addEventListener('input', filterCatalog);

function filterCatalog() {
    const categoryId = document.querySelector('.cat-filter-btn.active')?.dataset.catId || '';
    const search = document.getElementById('searchProductInput').value.trim().toLocaleLowerCase('tr-TR');
    document.querySelectorAll('.product-card-col').forEach(card => {
        const categoryMatches = !categoryId || card.dataset.catId === categoryId;
        const textMatches = !search || card.dataset.name.includes(search) || card.dataset.description.includes(search);
        card.classList.toggle('d-none', !(categoryMatches && textMatches));
    });
}

function addToCart(product) {
    const existing = cart.find(item => item.product_id === Number(product.id));
    if (existing) {
        if (existing.quantity >= existing.current_stock) {
            showCheckoutError(`Yetersiz stok: ${product.name}`);
            return;
        }
        existing.quantity += 1;
    } else {
        cart.push({
            product_id: Number(product.id),
            name: product.name,
            current_stock: Number(product.current_stock),
            quantity: 1,
            unit_price: Number(product.sale_price)
        });
    }
    renderCart();
}

function updateQuantity(productId, quantity) {
    const item = cart.find(row => row.product_id === Number(productId));
    if (!item) return;
    const nextQuantity = Number(quantity);
    if (!Number.isInteger(nextQuantity) || nextQuantity < 1 || nextQuantity > item.current_stock) {
        showCheckoutError(`Adet, 1 ile mevcut stok (${item.current_stock}) arasında olmalıdır.`);
        renderCart();
        return;
    }
    item.quantity = nextQuantity;
    renderCart();
}

function removeFromCart(productId) {
    cart = cart.filter(item => item.product_id !== Number(productId));
    renderCart();
}

function renderCart() {
    const body = document.getElementById('cartTableBody');
    const emptyMessage = document.getElementById('cartEmptyMessage');
    body.replaceChildren();
    emptyMessage.classList.toggle('d-none', cart.length > 0);

    let total = 0;
    cart.forEach(item => {
        const lineTotal = item.quantity * item.unit_price;
        total += lineTotal;
        const row = document.createElement('tr');
        row.innerHTML = `
            <td><div class="fw-semibold">${escapeHtml(item.name)}</div><small class="text-muted">${formatCurrency(item.unit_price)} / adet</small></td>
            <td><input type="number" class="form-control form-control-sm text-center" min="1" max="${item.current_stock}" value="${item.quantity}" aria-label="${escapeHtml(item.name)} adedi"></td>
            <td class="text-end fw-bold">${formatCurrency(lineTotal)}</td>
            <td><button type="button" class="btn btn-sm btn-outline-danger" aria-label="Ürünü kaldır"><i class="bi bi-x-lg"></i></button></td>`;
        row.querySelector('input').addEventListener('change', event => updateQuantity(item.product_id, event.target.value));
        row.querySelector('button').addEventListener('click', () => removeFromCart(item.product_id));
        body.appendChild(row);
    });

    document.getElementById('summaryGrandTotal').textContent = formatCurrency(total);
    document.querySelectorAll('[data-payment-method]').forEach(button => {
        button.disabled = cart.length === 0;
    });
}

function escapeHtml(value) {
    const node = document.createElement('span');
    node.textContent = value;
    return node.innerHTML;
}

function showCheckoutError(message) {
    const error = document.getElementById('checkoutError');
    error.textContent = message;
    error.classList.remove('d-none');
}

async function completeSale(paymentMethod) {
    const error = document.getElementById('checkoutError');
    error.classList.add('d-none');
    if (cart.length === 0) {
        showCheckoutError('Sepette ürün bulunmamaktadır.');
        return;
    }

    const completedItems = cart.map(item => ({ ...item }));
    document.querySelectorAll('[data-payment-method]').forEach(button => button.disabled = true);
    try {
        const response = await fetch('<?= base_url('api/v1/pos/checkout') ?>', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                customer_id: document.getElementById('customerSelect').value || null,
                store_id: <?= (int)$storeId ?>,
                payment_method: paymentMethod,
                items: cart.map(item => ({ product_id: item.product_id, quantity: item.quantity }))
            })
        });
        const payload = await response.json();
        if (!response.ok || !payload.success) {
            throw new Error(payload.message || 'Satış tamamlanamadı.');
        }
        showReceipt(payload.data, completedItems, paymentMethod);
        cart = [];
        renderCart();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('receiptModal')).show();
    } catch (exception) {
        showCheckoutError(exception.message || 'Satış tamamlanamadı.');
    } finally {
        document.querySelectorAll('[data-payment-method]').forEach(button => button.disabled = cart.length === 0);
    }
}

function showReceipt(result, items, paymentMethod) {
    const receiptNo = result.receipt_no || result.receipt?.receipt_no || `#${result.sale_id}`;
    const customer = document.getElementById('customerSelect').selectedOptions[0].textContent.trim();
    const rows = items.map(item => `
        <div class="d-flex justify-content-between gap-3">
            <span>${escapeHtml(item.name)} × ${item.quantity}</span>
            <span>${formatCurrency(item.quantity * item.unit_price)}</span>
        </div>`).join('');
    document.getElementById('thermalReceiptContent').innerHTML = `
        <div class="text-center border-bottom pb-2 mb-2">
            <strong>CAMPUSSTOCK</strong><br>
            <span>Fiş No: ${escapeHtml(String(receiptNo))}</span><br>
            <span>${new Date().toLocaleString('tr-TR')}</span><br>
            <span>${escapeHtml(customer)}</span>
        </div>
        <div class="border-bottom pb-2 mb-2">${rows}</div>
        <div class="d-flex justify-content-between fw-bold fs-6">
            <span>TOPLAM</span><span>${formatCurrency(result.grand_total)}</span>
        </div>
        <div class="d-flex justify-content-between mt-1">
            <span>Ödeme</span><span>${paymentMethod === 'cash' ? 'Nakit' : 'Kart'}</span>
        </div>`;
}

document.querySelectorAll('[data-payment-method]').forEach(button => {
    button.addEventListener('click', () => completeSale(button.dataset.paymentMethod));
});

document.getElementById('printReceiptButton').addEventListener('click', () => {
    const printWindow = window.open('', '_blank', 'width=380,height=600');
    if (!printWindow) {
        showCheckoutError('Fiş yazdırma penceresi açılamadı.');
        return;
    }
    printWindow.document.write('<html><head><title>Satış Fişi</title><style>body{font-family:monospace;font-size:12px;padding:10px}</style></head><body>');
    printWindow.document.write(document.getElementById('thermalReceiptContent').innerHTML);
    printWindow.document.write('</body></html>');
    printWindow.document.close();
    printWindow.focus();
    printWindow.print();
    printWindow.close();
});

renderCart();
</script>

<?php require_once dirname(__DIR__) . '/partials/footer.php'; ?>
