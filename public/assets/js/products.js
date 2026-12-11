/**
 * Ürünler ve stok sayfası: hızlı stok girişi/çıkışı ve ürün düzenleme pencerelerini doldurur.
 * Pencereler data-bs-toggle ile açılır; açan düğme event.relatedTarget'tır.
 */

const byId = (id) => document.getElementById(id);

function readProduct(button) {
    try {
        const product = JSON.parse(button?.getAttribute('data-product') || 'null');
        return product && typeof product === 'object' ? product : null;
    } catch {
        return null;
    }
}

byId('quickStockModal')?.addEventListener('show.bs.modal', (event) => {
    const trigger = event.relatedTarget;
    if (!trigger) return;
    const isIn = trigger.dataset.direction === 'in';
    const form = byId('quickStockForm');

    form.action = trigger.dataset.action;
    form.querySelector('[name="product_id"]').value = trigger.dataset.productId;
    form.querySelector('[name="store_id"]').value = trigger.dataset.storeId;
    byId('quickStockTitle').textContent = isIn ? 'Stok girişi' : 'Stok çıkışı';
    byId('quickStockProductName').textContent = trigger.dataset.productName;
    byId('quickStockCurrentAmount').textContent = trigger.dataset.currentStock;
    byId('quickStockNotes').value = '';
    byId('quickStockQuantity').value = '';

    const submit = byId('quickStockSubmit');
    submit.textContent = isIn ? 'Girişi kaydet' : 'Çıkışı kaydet';
    submit.className = isIn ? 'btn btn-success' : 'btn btn-danger';
});

byId('editProductModal')?.addEventListener('show.bs.modal', (event) => {
    const product = readProduct(event.relatedTarget);
    if (!product) return;
    byId('editProductId').value = product.id ?? '';
    byId('editProductName').value = product.name ?? '';
    byId('editProductCategory').value = product.category_id ?? '';
    byId('editProductPrice').value = product.sale_price ?? 0;
    byId('editProductImage').value = product.image_url ?? '';
    byId('editProductDescription').value = product.description ?? '';
});
