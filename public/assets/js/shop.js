/**
 * Öğrenci mağazası (/shop).
 *
 * - Sepet: kartlardaki "Sepete ekle" ve − adet + düğmeleri ile sepet şeridindeki düğmeler formdur;
 *   bu dosya gönderimi yakalar ve /api/v1/cart uçlarına gönderir. Sayfa yenilenmez, kaydırma yeri
 *   değişmez. Yanıttaki sepetle şerit, kartlar ve sipariş penceresindeki tutarlar yeniden çizilir.
 *   JS çalışmazsa formlar /shop/cart/* rotalarına normal şekilde gider.
 * - Ürün arama ve kategori süzme (yalnızca görünüm).
 * - Stok anlık görüntüsü 15 saniyede bir sunucudan yenilenir.
 * - Fiyat, stok, tutar ve kargo ücreti sunucudan gelir; burada hesaplanmaz.
 * - Sesli Oku (K6): data-sesli işaretli ürün bilgilerini okur.
 *
 * Kart numarası ve güvenlik kodu sunucuya gönderilmez: bu alanların name özelliği yoktur. Demo kartta
 * yalnızca kart üzerindeki ad ve numaranın son 4 hanesi (gizli card_last4 alanı) gönderilir.
 */

import { api, ApiHatasi, MESAJLAR } from "./api.js";
import { sesliOkuKur } from "./sesli-oku.js";

const STOK_YENILEME_MS = 15000;
const BILDIRIM_MS = 3000;
const DEMO_KART = "online_card_demo";
const para = new Intl.NumberFormat("tr-TR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const tl = (tutar) => para.format(Number(tutar) || 0) + " ₺";

const metinNormalle = (deger) => String(deger || "").toLocaleLowerCase("tr-TR").trim();

/** Sayfanın sepet durumu: son sunucu yanıtı ve bilinen stoklar. */
const durum = {
    magaza: null,
    sepet: null,
    stoklar: new Map(),
};

/* ---------- Bildirim ---------- */

let bildirimZamanlayici = 0;

function bildir(mesaj, hata = false) {
    const kutu = document.getElementById("shop-notice");
    if (!kutu) return;
    kutu.textContent = mesaj;
    kutu.classList.toggle("is-error", hata);
    kutu.hidden = false;
    window.clearTimeout(bildirimZamanlayici);
    bildirimZamanlayici = window.setTimeout(() => { kutu.hidden = true; }, BILDIRIM_MS);
}

/* ---------- Ürün arama ve süzme ---------- */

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

/* ---------- Sepet istekleri ---------- */

/** Form ve basılan düğmeden sepet isteğini (yol, metot, gövde) çıkarır. */
function sepetIstegi(form, dugme) {
    const urunId = Number(form.elements.product_id.value);
    const magaza = Number(form.elements.store_id.value);
    switch (form.dataset.cartAction) {
        case "add":
            return { yol: "api/v1/cart/items", metot: "POST", govde: { store_id: magaza, product_id: urunId, quantity: 1 } };
        case "update":
            return { yol: "api/v1/cart/items/" + urunId, metot: "PUT", govde: { store_id: magaza, quantity: Number(dugme?.value ?? 0) } };
        default:
            return { yol: "api/v1/cart/items/" + urunId + "?store_id=" + magaza, metot: "DELETE" };
    }
}

/** İstek sürerken formdaki düğmeler devre dışı (çift tıklama iki kez eklemesin). */
function mesgulYap(form, mesgul) {
    form.setAttribute("aria-busy", String(mesgul));
    form.querySelectorAll("button").forEach((d) => {
        if (mesgul) {
            d.dataset.oncekiDurum = d.disabled ? "1" : "0";
            d.disabled = true;
        } else {
            d.disabled = d.dataset.oncekiDurum === "1";
        }
    });
}

async function sepetFormuGonder(form, dugme) {
    const istek = sepetIstegi(form, dugme);
    const odakAnahtari = odakAnahtariAl(dugme);
    mesgulYap(form, true);
    try {
        const yanit = await api(istek.yol, { metot: istek.metot, govde: istek.govde });
        mesgulYap(form, false);
        sepetiUygula(yanit.data);
        bildir(yanit.message || "Sepet güncellendi.");
    } catch (hata) {
        mesgulYap(form, false);
        bildir(hata instanceof ApiHatasi ? hata.message : MESAJLAR.genel, true);
        // Stok başka bir siparişle değişmiş olabilir; sepetin son hâli yeniden alınır.
        await sepetiYenile();
    }
    odagiGeriVer(odakAnahtari);
}

async function sepetiYenile() {
    if (!durum.magaza) return;
    try {
        const yanit = await api("api/v1/cart?store_id=" + encodeURIComponent(durum.magaza), { oturumYonlendir: false });
        sepetiUygula(yanit.data);
    } catch (hata) {
        console.error("Sepet yenilenemedi:", hata);
    }
}

function sepetFormlariniKur() {
    document.addEventListener("submit", (olay) => {
        const form = olay.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.cartAction) return;
        olay.preventDefault();
        if (form.getAttribute("aria-busy") === "true") return;
        sepetFormuGonder(form, olay.submitter);
    });
}

/* ---------- Odak: yeniden çizimden sonra kullanıcı aynı düğmede kalır ---------- */

function odakAnahtariAl(dugme) {
    const kapsayici = dugme?.closest("[data-card-cart], [data-cart-item]");
    if (!kapsayici) return null;
    return {
        kart: kapsayici.dataset.cardCart ?? null,
        satir: kapsayici.dataset.cartItem ?? null,
        alan: dugme.dataset.field ?? "increase",
    };
}

function odagiGeriVer(anahtar) {
    if (!anahtar) return;
    if (anahtar.kart !== null) {
        const kart = document.querySelector('[data-card-cart="' + anahtar.kart + '"]');
        const stepper = kart?.querySelector('[data-cart-action="update"]');
        const hedef = stepper && !stepper.hidden
            ? stepper.querySelector('[data-field="' + anahtar.alan + '"]:not(:disabled)') ?? stepper.querySelector("button:not(:disabled)")
            : kart?.querySelector(".js-stock-add");
        hedef?.focus();
        return;
    }
    const satir = document.querySelector('[data-cart-item="' + anahtar.satir + '"]');
    const hedef = satir?.querySelector('[data-field="' + anahtar.alan + '"]:not(:disabled)') ?? satir?.querySelector("button:not(:disabled)");
    (hedef ?? document.getElementById("cart-heading"))?.focus();
}

/* ---------- Sepeti çizme ---------- */

/** Sunucudan gelen sepeti uygular; stoklar sepetteki son değerlerle güncellenir. */
function sepetiUygula(sepet) {
    if (!sepet || !Array.isArray(sepet.items)) return;
    durum.sepet = sepet;
    sepet.items.forEach((kalem) => durum.stoklar.set(Number(kalem.product_id), Number(kalem.stock)));
    sepetSeridiniCiz(sepet);
    kartlariCiz();
    siparisTutarlariniCiz(sepet);
}

function adetDugmeleriniAyarla(kapsam, adet, stok, ad) {
    const azalt = kapsam.querySelector('[data-field="decrease"]');
    const artir = kapsam.querySelector('[data-field="increase"]');
    const cikti = kapsam.querySelector('[data-field="quantity"]');
    if (azalt) azalt.value = String(Math.max(0, adet - 1));
    if (artir) {
        artir.value = String(adet + 1);
        artir.disabled = adet >= stok;
    }
    if (cikti) cikti.textContent = String(adet);
    if (ad) {
        azalt?.setAttribute("aria-label", ad + " adedini azalt");
        artir?.setAttribute("aria-label", ad + " adedini artır");
        cikti?.setAttribute("aria-label", ad + " adedi");
    }
}

function kalemUyarisi(kalem) {
    if (!kalem.available) return "Ürün artık satışta değil.";
    if (kalem.quantity > kalem.stock) return "Stok güncellendi (mevcut: " + kalem.stock + ").";
    return "";
}

function sepetSatiriOlustur(sablon, kalem) {
    const satir = sablon.content.firstElementChild.cloneNode(true);
    const alan = (ad) => satir.querySelector('[data-field="' + ad + '"]');
    satir.dataset.cartItem = String(kalem.product_id);
    satir.querySelectorAll('[data-field="product-id"]').forEach((girdi) => { girdi.value = String(kalem.product_id); });
    alan("name").textContent = kalem.name ?? "—";
    alan("unit-price").textContent = tl(kalem.unit_price);
    alan("line-total").textContent = tl(kalem.line_total);
    const gorsel = alan("image");
    gorsel.hidden = !kalem.image_url;
    alan("image-fallback").hidden = Boolean(kalem.image_url);
    if (kalem.image_url) gorsel.src = kalem.image_url;
    const uyari = kalemUyarisi(kalem);
    alan("warning").textContent = uyari;
    alan("warning").hidden = uyari === "";
    alan("remove").setAttribute("aria-label", (kalem.name ?? "Ürün") + " ürününü sepetten çıkar");
    adetDugmeleriniAyarla(satir, kalem.quantity, kalem.stock, kalem.name ?? "Ürün");
    return satir;
}

function sepetSeridiniCiz(sepet) {
    const liste = document.getElementById("cart-items");
    const sablon = document.getElementById("cart-item-template");
    if (!liste || !sablon) return;
    liste.replaceChildren(...sepet.items.map((kalem) => sepetSatiriOlustur(sablon, kalem)));

    const bos = sepet.items.length === 0;
    document.getElementById("cart-empty").hidden = !bos;
    document.getElementById("cart-total").textContent = tl(sepet.total);
    document.getElementById("cart-count-badge").textContent = sepet.quantity + " ürün";
    document.getElementById("cart-stock-warning").hidden = bos || sepet.can_checkout;
    document.getElementById("cart-checkout-open").disabled = !sepet.can_checkout;

    const fab = document.querySelector(".shop-cart-fab");
    const fabSayi = document.getElementById("cart-fab-count");
    if (fabSayi) {
        fabSayi.textContent = String(sepet.quantity);
        fabSayi.hidden = sepet.quantity === 0;
    }
    fab?.setAttribute("aria-label", "Sepeti aç, " + sepet.quantity + " ürün");
}

/** Kartlarda ürün sepette değilse "Sepete ekle", sepetteyse − adet + gösterilir. */
function kartlariCiz() {
    const adetler = new Map((durum.sepet?.items ?? []).map((k) => [Number(k.product_id), Number(k.quantity)]));
    document.querySelectorAll("[data-card-cart]").forEach((kutu) => {
        const id = Number(kutu.dataset.cardCart);
        const adet = adetler.get(id) ?? 0;
        const stok = durum.stoklar.get(id) ?? 0;
        const ekleFormu = kutu.querySelector('[data-cart-action="add"]');
        const adetFormu = kutu.querySelector('[data-cart-action="update"]');
        ekleFormu.hidden = adet > 0;
        adetFormu.hidden = adet === 0;
        ekleFormu.querySelector(".js-stock-add").disabled = stok <= 0;
        adetDugmeleriniAyarla(adetFormu, adet, stok, null);
    });
}

/** Sipariş penceresindeki teslimat tutarları sunucunun hesapladığı değerlerdir. */
function siparisTutarlariniCiz(sepet) {
    const form = document.getElementById("checkout-form");
    if (!form) return;
    (sepet.delivery_options ?? []).forEach((secenek) => {
        const radyo = form.querySelector('input[name="delivery_type"][value="' + secenek.type + '"]');
        if (radyo) radyo.dataset.checkoutTotal = tl(secenek.total);
        const not = form.querySelector('[data-delivery-fee="' + secenek.type + '"]');
        if (not) not.textContent = secenek.fee > 0 ? "Kargo ücreti " + tl(secenek.fee) + "." : "Bu siparişte kargo ücretsiz.";
    });
    const secili = form.querySelector('input[name="delivery_type"]:checked');
    const odenecek = document.getElementById("checkout-total");
    if (secili && odenecek) odenecek.textContent = secili.dataset.checkoutTotal;
    document.getElementById("checkout-submit").disabled = !sepet.can_checkout;
}

/* ---------- Stok yenileme ---------- */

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

function stokEtiketleriniCiz(kartlar) {
    kartlar.forEach((kart, id) => {
        const stok = durum.stoklar.get(id) ?? 0;
        const etiket = kart.querySelector(".js-product-stock");
        if (etiket) {
            etiket.textContent = "Stok: " + stok;
            etiket.dataset.sesliMetin = "Stok " + stok + " adet";
        }
    });
}

/** Sepetteki kalemlerin stoğu yeni değerlerle değişir; sipariş verilebilirlik yalnızca görünüm içindir, kararı sunucu verir. */
function sepetStoklariniGuncelle() {
    if (!durum.sepet) return;
    const items = durum.sepet.items.map((k) => ({ ...k, stock: durum.stoklar.get(Number(k.product_id)) ?? 0 }));
    const uygun = items.length > 0 && items.every((k) => k.available && k.quantity <= k.stock);
    sepetiUygula({ ...durum.sepet, items, can_checkout: uygun });
}

function stokDurumuYaz(alan, metin, hata = false) {
    if (!alan) return;
    if (alan.textContent !== metin) alan.textContent = metin;
    alan.classList.toggle("text-danger", hata);
    alan.classList.toggle("text-muted", !hata);
}

function stokYenilemeKur() {
    const bolum = document.getElementById("products");
    if (!bolum) return;
    const durumAlani = document.getElementById("stock-sync-status");
    const lastCheck = document.getElementById("stock-sync-time");
    const kartlar = new Map([...bolum.querySelectorAll("[data-stock-product]")].map((k) => [Number(k.dataset.stockProduct), k]));
    let calisiyor = false;

    async function yenile() {
        if (document.hidden || calisiyor) return;
        calisiyor = true;
        try {
            const anlik = await api("shop/stock-snapshot?store_id=" + encodeURIComponent(bolum.dataset.storeId), { oturumYonlendir: false });
            const stoklar = stokHaritasi(anlik);
            const yeniUrun = [...stoklar.entries()].some(([id, stok]) => stok > 0 && !kartlar.has(id));
            kartlar.forEach((_kart, id) => durum.stoklar.set(id, stoklar.get(id) ?? 0));
            stoklar.forEach((stok, id) => durum.stoklar.set(id, stok));
            stokEtiketleriniCiz(kartlar);
            sepetStoklariniGuncelle();
            kartlariCiz();
            // Rutin yenilemede metin değişmez; ekran okuyucu her 15 saniyede bir okumaz. Saat canlı bölgenin dışında.
            stokDurumuYaz(durumAlani, yeniUrun ? "Yeni ürünler geldi; görmek için sayfayı yenileyin." : "Stoklar güncel.");
            if (lastCheck) lastCheck.textContent = "Son kontrol: " + new Date(anlik.updated_at).toLocaleTimeString("tr-TR");
        } catch (hata) {
            console.error("Mağaza stok bilgileri yenilenemedi:", hata);
            stokDurumuYaz(durumAlani, "Stok yenilenemedi; gösterilen değerler son alınan bilgilerdir.", true);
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

/* ---------- Sipariş formu ---------- */

function siparisFormuKur() {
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
    form.addEventListener("submit", () => {
        demoOnay.value = demoSecili() ? "1" : "0";
        // Tam numara hiçbir zaman gönderilmez; yalnızca son 4 rakam.
        cardLast4.value = demoSecili() ? cardNumber.value.replace(/\D/g, "").slice(-4) : "";
    });
    odemeAlanlariniGuncelle();
}

/* ---------- Başlangıç ---------- */

function durumuHazirla() {
    durum.magaza = document.getElementById("products")?.dataset.storeId ?? null;
    document.querySelectorAll("[data-stock-product]").forEach((kart) => {
        durum.stoklar.set(Number(kart.dataset.stockProduct), Number(kart.dataset.stock) || 0);
    });
}

function baslat() {
    durumuHazirla();
    urunSuzmeKur();
    gorselYedegiKur();
    sepetFormlariniKur();
    siparisFormuKur();
    if (durum.magaza) sepetiYenile();
    stokYenilemeKur();
    sesliOkuKur(document.getElementById("main-content"), document.querySelector("[data-sesli-oku]"));
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", baslat);
} else {
    baslat();
}
