/**
 * Yazdırılabilir rapor: sayfa açılınca yazdırma penceresini açar; Yazdır ve Kapat düğmeleri.
 */

document.querySelector('[data-print]')?.addEventListener('click', () => window.print());
document.querySelector('[data-close-window]')?.addEventListener('click', () => window.close());

if (document.readyState === 'complete') {
    window.print();
} else {
    window.addEventListener('load', () => window.print(), { once: true });
}
