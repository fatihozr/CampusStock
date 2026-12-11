/**
 * Öğrenci mağazası (/shop). Önceden app/Views/shop/index.php içinde satır içi betikti (Aşama 6b).
 *
 * - Ürün arama ve kategori süzme (yalnızca görünüm).
 * - Kaydedilmemiş sepet miktarı uyarısı; sepet toplamı yalnızca bilgi için gösterilir.
 * - Stok anlık görüntüsü 15 saniyede bir sunucudan (api.js üzerinden) yenilenir.
 * - Ödeme ve teslimat seçimi: ödenecek tutar ve kargo ücreti sunucudan gelir, burada hesaplanmaz.
 * - Sesli Oku (K6): data-sesli işaretli ürün bilgilerini okur.
 *
 * Kart numarası ve güvenlik kodu sunucuya gönderilmez: bu alanların name özelliği yoktur. Demo kartta
 * yalnızca kart üzerindeki ad ve numaranın son 4 hanesi (gizli card_last4 alanı) gönderilir.
 */

import { api } from "./api.js";
import { sesliOkuKur } from "./sesli-oku.js";

const STOK_YENILEME_MS = 15000;
const DEMO_KART = "online_card_demo";
const para = new Intl.NumberFormat("tr-TR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

const metinNormalle = (deger) => String(deger || "").toLocaleLowerCase("tr-TR").trim();

/** Sepette kaydedilmemiş (Güncelle'ye basılmamış) miktar değişikliği var mı. */
function kaydedilmemisDegisiklikVar(miktarAlanlari) {
    return miktarAlanlari.some((alan) => Number(alan.value) !== Number(alan.dataset.savedQuantity));
}

function urunSuzmeKur() {
    const arama = document.getElementById("shop-search");
    const sutunlar = [...document.querySelectorAll(".shop-product-col")];
    const dugmeler = [...document.querySelectorAll("[data-shop-filter]")];
    const bosMesaj = document.getElementById("shop-filter-empty");
    const sayac = document.getElementById("shop-product-count");
    let seciliKategori = "*";

    function suz() {
        const sorgu = metinNormalle(arama ? arama.value : "");
        let gorunen = 0;
        sutunlar.forEach((sutun) => {
            const adUyar = metinNormalle(sutun.dataset.productName).includes(sorgu);
            const kategoriUyar = seciliKategori === "*" ||
                metinNormalle(sutun.dataset.productCategory) === metinNormalle(seciliKategori);
            sutun.hidden = !(adUyar && kategoriUyar);
            if (!sutun.hidden) gorunen++;
        });
        if (sayac) sayac.textContent = gorunen + " ürün";
        if (bosMesaj) bosMesaj.hidden = gorunen > 0;
    }

    dugmeler.forEach((dugme) => {
        dugme.addEventListener("click", () => {
            seciliKategori = dugme.dataset.shopFilter || "*";
            dugmeler.forEach((d) => d.setAttribute("aria-pressed", String(d === dugme)));
            suz();
        });
    });
    arama?.addEventListener("input", suz);
    suz();
}

function gorselYedegiKur() {
    const yedegeGec = (gorsel) => {
        gorsel.classList.add("d-none");
        const yedek = gorsel.parentElement.querySelector(".js-product-image-fallback");
        if (yedek) {
            yedek.classList.remove("d-none");
            yedek.classList.add("d-flex");
        }
    };
    document.querySelectorAll(".js-product-image").forEach((gorsel) => {
        gorsel.addEventListener("error", () => yedegeGec(gorsel), { once: true });
        if (gorsel.complete && gorsel.naturalWidth === 0) yedegeGec(gorsel);
    });
}

function sepetToplamiKur(miktarAlanlari) {
    const toplam = document.getElementById("cart-total");
    const uyari = document.getElementById("cart-unsaved-warning");
    // Ödenecek tutar (kargo dahil) sunucudan gelir; kaydedilmemiş değişiklikte yalnızca sepet toplamı güncellenir.
    const guncelle = () => {
        const tutar = miktarAlanlari.reduce(
            (t, alan) => t + Math.max(0, Number(alan.value) || 0) * Number(alan.dataset.price || 0),
            0
        );
        if (toplam) toplam.textContent = para.format(tutar) + " ₺";
        uyari?.classList.toggle("d-none", !kaydedilmemisDegisiklikVar(miktarAlanlari));
    };
    miktarAlanlari.forEach((alan) => alan.addEventListener("input", guncelle));
}

/** Sunucu yanıtındaki geçerli stokları ürün kimliği => stok olarak döndürür. */
function stokHaritasi(anlik) {
    if (!Array.isArray(anlik?.products)) {
        throw new Error("Stok servisi beklenen veriyi döndürmedi.");
    }
    const stoklar = new Map();
    anlik.products.forEach((urun) => {
        const id = Number(urun.id);
        const stok = Number(urun.stock);
        if (Number.isInteger(id) && id > 0 && Number.isFinite(stok)) {
            stoklar.set(id, Math.max(0, Math.floor(stok)));
        }
    });
    return stoklar;
}

function urunKartlariniGuncelle(kartlar, stoklar) {
    kartlar.forEach((kart, id) => {
        const stok = stoklar.get(id) || 0;
        const etiket = kart.querySelector(".js-product-stock");
        const miktar = kart.querySelector("[data-stock-product-id]");
        const ekle = kart.querySelector(".js-stock-add");
        if (etiket) {
            etiket.textContent = "Stok: " + stok;
            etiket.dataset.sesliMetin = "Stok " + stok + " adet";
        }
        if (miktar) {
            miktar.max = String(stok);
            miktar.disabled = stok <= 0;
        }
        if (ekle) ekle.disabled = stok <= 0;
    });
}

/** Sepet satırlarını yeni stoğa göre işaretler; kaydedilmiş miktarı stoğu aşan satır varsa true. */
function sepetStoklariniGuncelle(miktarAlanlari, stoklar) {
    let gecersiz = false;
    miktarAlanlari.forEach((alan) => {
        const id = Number(alan.dataset.stockProductId);
        const stok = stoklar.get(id) || 0;
        const uyari = document.querySelector('[data-cart-stock-warning="' + id + '"]');
        alan.max = String(stok);
        if (Number(alan.dataset.savedQuantity) > stok) {
            gecersiz = true;
            if (uyari) {
                uyari.textContent = " · Stok güncellendi (mevcut: " + stok + ")";
                uyari.classList.remove("d-none");
            }
        } else if (uyari) {
            uyari.textContent = "";
            uyari.classList.add("d-none");
        }
    });
    return gecersiz;
}

function stokDurumuYaz(durum, metin, hata = false) {
    if (!durum) return;
    if (durum.textContent !== metin) durum.textContent = metin;
    durum.classList.toggle("text-danger", hata);
    durum.classList.toggle("text-muted", !hata);
}

function stokYenilemeKur(miktarAlanlari) {
    const bolum = document.getElementById("products");
    if (!bolum) return;
    const durum = document.getElementById("stock-sync-status");
    const lastCheck = document.getElementById("stock-sync-time");
    const siparisDugmesi = document.getElementById("checkout-submit");
    const sepetUyarisi = document.getElementById("cart-stock-warning");
    let calisiyor = false;

    async function yenile() {
        if (document.hidden || calisiyor) return;
        calisiyor = true;
        try {
            const anlik = await api("shop/stock-snapshot?store_id=" + encodeURIComponent(bolum.dataset.storeId), { oturumYonlendir: false });
            const stoklar = stokHaritasi(anlik);
            const kartlar = new Map([...bolum.querySelectorAll("[data-stock-product]")].map((k) => [Number(k.dataset.stockProduct), k]));
            const yeniUrun = [...stoklar.entries()].some(([id, stok]) => stok > 0 && !kartlar.has(id));
            const kaydedilmemis = kaydedilmemisDegisiklikVar(miktarAlanlari);
            if (yeniUrun && !kaydedilmemis) {
                window.location.reload();
                return;
            }

            urunKartlariniGuncelle(kartlar, stoklar);
            const gecersiz = sepetStoklariniGuncelle(miktarAlanlari, stoklar);
            if (siparisDugmesi) siparisDugmesi.disabled = gecersiz;
            sepetUyarisi?.classList.toggle("d-none", !gecersiz);
            // Rutin yenilemede metin değişmez; ekran okuyucu her 15 saniyede bir okumaz. Saat canlı bölgenin dışında.
            stokDurumuYaz(durum, yeniUrun
                ? "Yeni stok bulundu; sepet değişikliklerinizi kaydedip sayfayı yenileyin."
                : "Stoklar güncel.");
            if (lastCheck) lastCheck.textContent = "Son kontrol: " + new Date(anlik.updated_at).toLocaleTimeString("tr-TR");
        } catch (hata) {
            console.error("Mağaza stok bilgileri yenilenemedi:", hata);
            stokDurumuYaz(durum, "Stok yenilenemedi; gösterilen değerler son alınan bilgilerdir.", true);
        } finally {
            calisiyor = false;
        }
    }

    yenile();
    window.setInterval(yenile, STOK_YENILEME_MS);
    document.addEventListener("visibilitychange", () => {
        if (!document.hidden) yenile();
    });
}

function siparisFormuKur(miktarAlanlari) {
    const form = document.getElementById("checkout-form");
    const demoAlanlari = document.getElementById("demo-card-fields");
    const demoOnay = document.getElementById("demo-payment-confirmed");
    const cardLast4 = document.getElementById("demo-card-last4");
    const cardNumber = document.getElementById("demo-card-number");
    if (!form || !demoAlanlari || !demoOnay || !cardLast4 || !cardNumber) return;

    const demoGirdileri = demoAlanlari.querySelectorAll("input");
    const odenecek = document.getElementById("checkout-total");
    const demoSecili = () => form.querySelector('input[name="payment_method"]:checked')?.value === DEMO_KART;

    function odemeAlanlariniGuncelle() {
        const secili = demoSecili();
        demoAlanlari.classList.toggle("d-none", !secili);
        // Seçili değilken devre dışı: gizli alan doğrulanmaz, formu engellemez ve gönderilmez.
        demoGirdileri.forEach((girdi) => { girdi.required = secili; girdi.disabled = !secili; });
        demoOnay.value = "0";
    }

    form.querySelectorAll('input[name="payment_method"]').forEach((secim) => secim.addEventListener("change", odemeAlanlariniGuncelle));
    form.querySelectorAll('input[name="delivery_type"]').forEach((secim) => {
        secim.addEventListener("change", () => {
            if (odenecek && secim.checked) odenecek.textContent = secim.dataset.checkoutTotal;
        });
    });
    form.addEventListener("submit", (olay) => {
        if (kaydedilmemisDegisiklikVar(miktarAlanlari)) {
            olay.preventDefault();
            document.getElementById("cart-unsaved-warning")?.classList.remove("d-none");
            miktarAlanlari[0]?.focus();
            return;
        }
        demoOnay.value = demoSecili() ? "1" : "0";
        // Tam numara hiçbir zaman gönderilmez; yalnızca son 4 rakam.
        cardLast4.value = demoSecili() ? cardNumber.value.replace(/\D/g, "").slice(-4) : "";
    });
    odemeAlanlariniGuncelle();
}

function baslat() {
    const miktarAlanlari = [...document.querySelectorAll(".js-cart-quantity")];
    urunSuzmeKur();
    gorselYedegiKur();
    sepetToplamiKur(miktarAlanlari);
    stokYenilemeKur(miktarAlanlari);
    siparisFormuKur(miktarAlanlari);
    sesliOkuKur(document.getElementById("main-content"), document.querySelector("[data-sesli-oku]"));
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", baslat);
} else {
    baslat();
}
