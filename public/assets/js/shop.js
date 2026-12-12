/**
 * Öğrenci mağazası (/shop) ve ürün detayı (/shop/products/{id}).
 *
 * - Sepet: kartlardaki ve satıcı satırlarındaki "Sepete ekle" ve − adet + düğmeleri ile sepet
 *   şeridindeki düğmeler formdur; bu dosya gönderimi yakalar ve /api/v1/cart uçlarına gönderir.
 *   Sayfa yenilenmez, kaydırma yeri değişmez. Yanıttaki sepetle şerit (kırtasiyeye göre gruplar),
 *   kartlar ve sipariş penceresindeki tutarlar yeniden çizilir. JS çalışmazsa formlar
 *   /shop/cart/* rotalarına normal şekilde gider.
 * - Sepet düğmelerinin anahtarı "ürün:kırtasiye"dir; aynı ürün iki kırtasiyeden sepette olabilir.
 * - Ürün arama ve kategori süzme (yalnızca görünüm).
 * - Mağaza sayfasında kartların fiyatı, kırtasiyesi ve stoğu 15 saniyede bir sunucudan yenilenir.
 * - En düşük fiyat, stok, tutar ve kargo ücreti sunucudan gelir; burada hesaplanmaz.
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
const anahtar = (urunId, magazaId) => Number(urunId) + ":" + Number(magazaId);

const metinNormalle = (deger) => String(deger || "").toLocaleLowerCase("tr-TR").trim();

/** Sayfanın sepet durumu: son sunucu yanıtı. */
const durum = {
    sepet: null,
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
    if (sutunlar.length === 0) return;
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
    try {
        const yanit = await api("api/v1/cart", { oturumYonlendir: false });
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

function odagiGeriVer(anahtarlar) {
    if (!anahtarlar) return;
    if (anahtarlar.kart !== null) {
        const kart = document.querySelector('[data-card-cart="' + anahtarlar.kart + '"]');
        const stepper = kart?.querySelector('[data-cart-action="update"]');
        const hedef = stepper && !stepper.hidden
            ? stepper.querySelector('[data-field="' + anahtarlar.alan + '"]:not(:disabled)') ?? stepper.querySelector("button:not(:disabled)")
            : kart?.querySelector(".js-stock-add");
        hedef?.focus();
        return;
    }
    const satir = document.querySelector('[data-cart-item="' + anahtarlar.satir + '"]');
    const hedef = satir?.querySelector('[data-field="' + anahtarlar.alan + '"]:not(:disabled)') ?? satir?.querySelector("button:not(:disabled)");
    (hedef ?? document.getElementById("cart-heading"))?.focus();
}

/* ---------- Sepeti çizme ---------- */

/** Sunucudan gelen sepeti uygular. */
function sepetiUygula(sepet) {
    if (!sepet || !Array.isArray(sepet.groups)) return;
    durum.sepet = sepet;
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
    satir.dataset.cartItem = anahtar(kalem.product_id, kalem.store_id);
    satir.querySelectorAll('[data-field="product-id"]').forEach((girdi) => { girdi.value = String(kalem.product_id); });
    satir.querySelectorAll('[data-field="store-id"]').forEach((girdi) => { girdi.value = String(kalem.store_id); });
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

function sepetGrubuOlustur(grupSablonu, kalemSablonu, grup) {
    const bolum = grupSablonu.content.firstElementChild.cloneNode(true);
    const baslikId = "cart-group-" + grup.store_id;
    bolum.dataset.cartGroup = String(grup.store_id);
    bolum.setAttribute("aria-labelledby", baslikId);
    bolum.querySelector('[data-field="store-name"]').id = baslikId;
    bolum.querySelector('[data-field="store-name-text"]').textContent = grup.store_name;
    bolum.querySelector('[data-field="group-total"]').textContent = tl(grup.total);
    const liste = bolum.querySelector('[data-field="items"]');
    liste.setAttribute("aria-label", grup.store_name + " kırtasiyesinden ürünler");
    liste.replaceChildren(...grup.items.map((kalem) => sepetSatiriOlustur(kalemSablonu, kalem)));
    return bolum;
}

function sepetSeridiniCiz(sepet) {
    const kapsayici = document.getElementById("cart-groups");
    const grupSablonu = document.getElementById("cart-group-template");
    const kalemSablonu = document.getElementById("cart-item-template");
    if (!kapsayici || !grupSablonu || !kalemSablonu) return;
    kapsayici.replaceChildren(...sepet.groups.map((grup) => sepetGrubuOlustur(grupSablonu, kalemSablonu, grup)));

    const bos = sepet.groups.length === 0;
    const magazaSayisi = document.getElementById("cart-store-count");
    if (magazaSayisi) {
        magazaSayisi.hidden = sepet.groups.length < 2;
        magazaSayisi.textContent = sepet.groups.length + " kırtasiye, her biri ayrı sipariş";
    }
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

/** Kart ve satıcı satırlarında ürün sepette değilse "Sepete ekle", sepetteyse − adet + gösterilir. */
function kartlariCiz() {
    const adetler = new Map();
    (durum.sepet?.groups ?? []).forEach((grup) => {
        grup.items.forEach((k) => adetler.set(anahtar(k.product_id, k.store_id), Number(k.quantity)));
    });
    document.querySelectorAll("[data-card-cart]").forEach((kutu) => {
        const adet = adetler.get(kutu.dataset.cardCart) ?? 0;
        const stok = Number(kutu.dataset.stock) || 0;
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

/* ---------- Fiyat ve stok yenileme (mağaza sayfası) ---------- */

/** Sunucu yanıtındaki geçerli teklifleri ürün kimliği => teklif olarak döndürür. */
function teklifHaritasi(anlik) {
    if (!Array.isArray(anlik?.products)) {
        throw new Error("Stok servisi beklenen veriyi döndürmedi.");
    }
    const teklifler = new Map();
    anlik.products.forEach((urun) => {
        const id = Number(urun.id);
        if (Number.isInteger(id) && id > 0) teklifler.set(id, urun);
    });
    return teklifler;
}

/** Kartı sunucunun gösterdiği teklifle günceller; teklif yoksa ürün tükenmiştir. */
function kartiGuncelle(kart, teklif) {
    const stok = teklif ? Math.max(0, Math.floor(Number(teklif.stock) || 0)) : 0;
    const etiket = kart.querySelector(".js-product-stock");
    if (etiket) {
        etiket.textContent = stok > 0 ? "Stok: " + stok : "Tükendi";
        etiket.dataset.sesliMetin = stok > 0 ? "Stok " + stok + " adet" : "Tükendi";
    }
    const kutu = kart.querySelector("[data-card-cart]");
    if (kutu) kutu.dataset.stock = String(stok);
    if (!teklif) return;

    const fiyat = kart.querySelector(".js-product-price");
    if (fiyat) {
        fiyat.textContent = tl(teklif.price);
        fiyat.dataset.sesliMetin = para.format(Number(teklif.price) || 0) + " Türk lirası";
    }
    const magaza = kart.querySelector(".js-product-store");
    if (magaza) magaza.textContent = teklif.store_name;
    const saticilar = kart.querySelector(".js-product-sellers");
    if (saticilar) {
        saticilar.textContent = teklif.seller_count > 1
            ? teklif.seller_count + " kırtasiyede · fiyatları karşılaştır"
            : "Yalnızca bu kırtasiyede satılıyor";
    }
    // En ucuz kırtasiye değiştiyse "Sepete ekle" artık o kırtasiyeden ekler.
    if (kutu) {
        kutu.dataset.cardCart = anahtar(kart.dataset.stockProduct, teklif.store_id);
        kutu.querySelectorAll('[data-field="store-id"]').forEach((girdi) => { girdi.value = String(teklif.store_id); });
    }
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
    const suzgec = bolum.dataset.storeFilter ? "?store_id=" + encodeURIComponent(bolum.dataset.storeFilter) : "";
    let calisiyor = false;

    async function yenile() {
        if (document.hidden || calisiyor) return;
        calisiyor = true;
        try {
            const anlik = await api("shop/stock-snapshot" + suzgec, { oturumYonlendir: false });
            const teklifler = teklifHaritasi(anlik);
            const yeniUrun = [...teklifler.keys()].some((id) => !kartlar.has(id));
            kartlar.forEach((kart, id) => kartiGuncelle(kart, teklifler.get(id)));
            // Sepetteki kalemlerin stoğu ve sipariş verilebilirlik sunucudan yeniden alınır.
            await sepetiYenile();
            // Rutin yenilemede metin değişmez; ekran okuyucu her 15 saniyede bir okumaz. Saat canlı bölgenin dışında.
            stokDurumuYaz(durumAlani, yeniUrun ? "Yeni ürünler geldi; görmek için sayfayı yenileyin." : "Fiyat ve stoklar güncel.");
            if (lastCheck) lastCheck.textContent = "Son kontrol: " + new Date(anlik.updated_at).toLocaleTimeString("tr-TR");
        } catch (hata) {
            console.error("Mağaza fiyat ve stok bilgileri yenilenemedi:", hata);
            stokDurumuYaz(durumAlani, "Fiyat ve stok yenilenemedi; gösterilen değerler son alınan bilgilerdir.", true);
        } finally {
            calisiyor = false;
        }
    }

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

function baslat() {
    urunSuzmeKur();
    gorselYedegiKur();
    sepetFormlariniKur();
    siparisFormuKur();
    if (document.getElementById("cart")) sepetiYenile();
    stokYenilemeKur();
    sesliOkuKur(document.getElementById("main-content"), document.querySelector("[data-sesli-oku]"));
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", baslat);
} else {
    baslat();
}
