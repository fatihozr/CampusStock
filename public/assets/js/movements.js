/**
 * Stok hareketleri süzgeci (stock/movements.php): bitiş tarihi başlangıçtan önce seçilemez.
 * Tarayıcı date alanlarının min/max kısıtını kullanır; aynı kural sunucuda StockMovementService'te.
 */

const form = document.getElementById('movement-filter');
const from = form?.elements.namedItem('from');
const to = form?.elements.namedItem('to');

function syncRange() {
    to.min = from.value;
    from.max = to.value;
    const reversed = from.value !== '' && to.value !== '' && to.value < from.value;
    to.setCustomValidity(reversed ? 'Bitiş tarihi başlangıç tarihinden önce olamaz.' : '');
}

if (from instanceof HTMLInputElement && to instanceof HTMLInputElement) {
    from.addEventListener('change', syncRange);
    to.addEventListener('change', syncRange);
    syncRange();
}
