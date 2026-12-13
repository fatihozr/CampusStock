/**
 * Öğrenci mağazası (/shop) ve ürün detayı (/shop/products/{id}).
 *
 * - Sepete ekleme: kartta ve satıcı satırında önce adet seçilir (− adet +, yalnızca seçim), sonra
 *   "Sepete ekle" o adedi /api/v1/cart/items'a gönderir. Sayfa yenilenmez.
 * - Sepet şeridindeki − / + ve çıkarma: sayı ve tutarlar anında değişir, istek kısa bir bekleme
 *   (debounce) sonunda arkada gider; art arda basışlar tek istek olur. Şerit yeniden kurulmaz, yalnızca
 *   değişen yazılar güncellenir. İstek hata verirse satır sunucunun son onayladığı değere döner.
 *   Ekranda anında görünen tutar yalnızca göstermeliktir; kesin tutarı sunucu hesaplar ve yanıtla gelir.
 * - Sepet istekleri tek sırada (kuyruk) gider; yanıtlar sırayla gelir, eski yanıt yenisini ezmez.
 *   Bekleyen veya süren bir sepet isteği varken sipariş verilemez.
 * - JS çalışmazsa formlar /shop/cart/* rotalarına normal şekilde gider.
 * - Sepet anahtarı "ürün:kırtasiye"dir; aynı ürün iki kırtasiyeden sepette olabilir.
 * - Ürün arama ve kategori süzme (yalnızca görünüm).
 * - Mağaza sayfasında kartların fiyatı, kırtasiyesi ve stoğu 15 saniyede bir sunucudan yenilenir.
 * - Sesli Oku (K6): data-sesli işaretli ürün bilgilerini okur.
 *
 * Kart numarası ve güvenlik kodu sunucuya gönderilmez: bu alanların name özelliği yoktur. Demo kartta
 * yalnızca kart üzerindeki ad ve numaranın son 4 hanesi (gizli card_last4 alanı) gönderilir.
 */

import { api, ApiHatasi, MESAJLAR } from "./api.js";
import { sesliOkuKur } from "./sesli-oku.js";

const STOK_YENILEME_MS = 15000;
const BILDIRIM_MS = 3000;
const SEPET_BEKLEME_MS = 400;
const DEMO_KART = "online_card_demo";
const para = new Intl.NumberFormat("tr-TR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const tl = (tutar) => para.format(Number(tutar) || 0) + " ₺";
const kurus = (tutar) => Math.round(Number(tutar) * 100) / 100;
const anahtar = (urunId, magazaId) => Number(urunId) + ":" + Number(magazaId);

const metinNormalle = (deger) => String(deger || "").toLocaleLowerCase("tr-TR").trim();

/** Sepetin durumu: sunucunun son onayladığı sepet ve henüz onaylanmamış adet değişiklikleri. */
const durum = {
    sepet: null,
    /** @type {Map<string, {adet: number, zamanlayici: number}>} anahtar => bekleyen adet */
    bekleyen: new Map(),
    kuyruk: Promise.resolve(),
    surenIstek: 0,
};

const sepetMesgul = () => durum.bekleyen.size > 0 || durum.surenIstek > 0;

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

/* ---------- Adet seçici (sepete eklemeden önce) ---------- */

/** Seçilen adedi 1 ile kutunun en çoğu arasında tutar, − ve + düğmelerini buna göre açar/kapatır. */
function secimiAyarla(girdi, deger) {
    const enCok = Math.max(1, Number(girdi.max) || 1);
    const adet = Math.min(enCok, Math.max(1, Math.floor(Number(deger)) || 1));
    girdi.value = String(adet);
    const kutu = girdi.closest(".shop-qty-picker");
    const kapali = girdi.disabled;
    kutu?.querySelector('[data-picker="decrease"]')?.toggleAttribute("disabled", kapali || adet <= 1);
    kutu?.querySelector('[data-picker="increase"]')?.toggleAttribute("disabled", kapali || adet >= enCok);
}

function adetSeciciKur() {
    document.addEventListener("click", (olay) => {
        const dugme = olay.target instanceof Element ? olay.target.closest("[data-picker]") : null;
        const girdi = dugme?.closest(".shop-qty-picker")?.querySelector('[data-field="pick-quantity"]');
        if (!girdi) return;
        secimiAyarla(girdi, Number(girdi.value) + (dugme.dataset.picker === "increase" ? 1 : -1));
    });
    document.addEventListener("change", (olay) => {
        if (olay.target instanceof HTMLInputElement && olay.target.dataset.field === "pick-quantity") {
            secimiAyarla(olay.target, olay.target.value);
        }
    });
}

/* ---------- Sepet istekleri: tek sıra ---------- */

/** İşi sıraya ekler; sıradaki iş bitmeden başlamaz. Süren iş varken sipariş kilitlidir. */
function siraylaCalistir(is) {
    durum.surenIstek++;
    siparisKilidiniAyarla();
    durum.kuyruk = durum.kuyruk.then(is).finally(() => {
        durum.surenIstek--;
        siparisKilidiniAyarla();
    });
    return durum.kuyruk;
}

/** Sunucunun onayladığı sepeti alır; bekleyen değişiklikler üstüne yeniden uygulanır. */
function onaylananiUygula(sepet) {
    if (!sepet || !Array.isArray(sepet.groups)) return;
    durum.sepet = sepet;
    siparisTutarlariniCiz(sepet);
    gorunumuCiz();
}

function sepetiYenile() {
    return siraylaCalistir(async () => {
        try {
            const yanit = await api("api/v1/cart", { oturumYonlendir: false });
            onaylananiUygula(yanit.data);
        } catch (hata) {
            console.error("Sepet yenilenemedi:", hata);
        }
    });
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

/** Karttaki veya satıcı satırındaki "Sepete ekle": seçilen adet eklenir, seçim 1'e döner. */
async function sepeteEkle(form) {
    const girdi = form.querySelector('[data-field="pick-quantity"]');
    const govde = {
        store_id: Number(form.elements.store_id.value),
        product_id: Number(form.elements.product_id.value),
        quantity: Number(girdi?.value) || 1,
    };
    mesgulYap(form, true);
    await siraylaCalistir(async () => {
        try {
            const yanit = await api("api/v1/cart/items", { metot: "POST", govde });
            if (girdi) girdi.value = "1";
            onaylananiUygula(yanit.data);
            bildir(yanit.message || "Ürün sepete eklendi.");
        } catch (hata) {
            bildir(hata instanceof ApiHatasi ? hata.message : MESAJLAR.genel, true);
        }
    });
    mesgulYap(form, false);
    gorunumuCiz();
    form.querySelector(".js-stock-add:not(:disabled)")?.focus();
}

/* ---------- Sepet şeridi: anında görünen değişiklik, arkada giden istek ---------- */

function kalemBul(anahtarDegeri) {
    for (const grup of durum.sepet?.groups ?? []) {
        const kalem = grup.items.find((k) => anahtar(k.product_id, k.store_id) === anahtarDegeri);
        if (kalem) return kalem;
    }
    return null;
}

/** Şeritteki − / + / çıkar: yeni adet hemen gösterilir, istek bekleme süresi sonunda gider. */
function satirIslemi(satir, islem) {
    const anahtarDegeri = satir.dataset.cartItem;
    const kalem = kalemBul(anahtarDegeri);
    if (!kalem) return;
    const simdiki = durum.bekleyen.get(anahtarDegeri)?.adet ?? Number(kalem.quantity);
    let yeni = islem === "increase" ? simdiki + 1 : simdiki - 1;
    if (islem === "remove") yeni = 0;
    yeni = Math.max(0, Math.min(Number(kalem.stock), yeni));
    if (yeni === simdiki) return;
    adetiPlanla(kalem, yeni, islem === "remove" ? 0 : SEPET_BEKLEME_MS);
}

function adetiPlanla(kalem, adet, bekleme) {
    const anahtarDegeri = anahtar(kalem.product_id, kalem.store_id);
    const onceki = durum.bekleyen.get(anahtarDegeri);
    if (onceki) window.clearTimeout(onceki.zamanlayici);
    const kayit = { adet, zamanlayici: 0 };
    kayit.zamanlayici = window.setTimeout(() => adetiGonder(kalem, kayit), bekleme);
    durum.bekleyen.set(anahtarDegeri, kayit);
    gorunumuCiz();
}

function adetiGonder(kalem, kayit) {
    const anahtarDegeri = anahtar(kalem.product_id, kalem.store_id);
    const istek = kayit.adet === 0
        ? { yol: "api/v1/cart/items/" + kalem.product_id + "?store_id=" + kalem.store_id, metot: "DELETE" }
        : { yol: "api/v1/cart/items/" + kalem.product_id, metot: "PUT", govde: { store_id: kalem.store_id, quantity: kayit.adet } };
    siraylaCalistir(async () => {
        let yanit = null;
        try {
            yanit = await api(istek.yol, { metot: istek.metot, govde: istek.govde });
        } catch (hata) {
            bildir(hata instanceof ApiHatasi ? hata.message : MESAJLAR.genel, true);
        }
        // Bu sırada yeni bir basış olduysa onun bekleyen değeri kalır; yoksa satır onaylanana (ya da eskiye) döner.
        if (durum.bekleyen.get(anahtarDegeri) === kayit) durum.bekleyen.delete(anahtarDegeri);
        if (yanit) onaylananiUygula(yanit.data);
        else gorunumuCiz();
    });
}

/** Onaylanan sepet + bekleyen adetler: ekranda gösterilecek sepet. */
function gosterilecekSepet() {
    const sepet = durum.sepet;
    if (!sepet || durum.bekleyen.size === 0) return sepet;
    const gruplar = sepet.groups.map((grup) => {
        const kalemler = grup.items.map((k) => {
            const bekleyen = durum.bekleyen.get(anahtar(k.product_id, k.store_id));
            return bekleyen ? { ...k, quantity: bekleyen.adet, line_total: kurus(k.unit_price * bekleyen.adet) } : k;
        });
        return {
            ...grup,
            items: kalemler,
            quantity: kalemler.reduce((t, k) => t + Number(k.quantity), 0),
            total: kurus(kalemler.reduce((t, k) => t + Number(k.line_total), 0)),
        };
    });
    return {
        ...sepet,
        groups: gruplar,
        quantity: gruplar.reduce((t, g) => t + g.quantity, 0),
        total: kurus(gruplar.reduce((t, g) => t + g.total, 0)),
    };
}

function gorunumuCiz() {
    const sepet = gosterilecekSepet();
    if (!sepet) return;
    const odak = document.activeElement;
    const odakSepette = odak instanceof HTMLElement && odak.closest("#cart-groups") !== null;
    if (!seridiYerindeGuncelle(sepet)) sepetSeridiniKur(sepet);
    // Odaktaki satır gizlendi ya da silindiyse klavye odağı sepet başlığına geçer, sayfanın başına düşmez.
    if (odakSepette && (!odak.isConnected || odak.closest("[hidden]") !== null)) {
        document.getElementById("cart-heading")?.focus();
    }
    sepetOzetiniCiz(sepet);
    kartlariCiz(sepet);
}

/* ---------- Sepeti çizme ---------- */

function adetDugmeleriniAyarla(kapsam, adet, stok, ad) {
    const azalt = kapsam.querySelector('[data-field="decrease"]');
    const artir = kapsam.querySelector('[data-field="increase"]');
    const cikti = kapsam.querySelector('[data-field="quantity"]');
    if (azalt) azalt.value = String(Math.max(0, adet - 1));
    if (artir) {
        artir.value = String(adet + 1);
        // Odaktaki düğme kapanırsa klavye odağı kaybolmasın: odak azaltma düğmesine geçer.
        const odakta = document.activeElement === artir;
        artir.disabled = adet >= stok;
        if (odakta && artir.disabled) azalt?.focus();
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

/** Satırın yazılarını kalemle günceller (satır kurulurken de, yerinde güncellemede de). */
function satiriDoldur(satir, kalem) {
    const alan = (ad) => satir.querySelector('[data-field="' + ad + '"]');
    satir.hidden = Number(kalem.quantity) === 0;
    alan("unit-price").textContent = tl(kalem.unit_price);
    alan("line-total").textContent = tl(kalem.line_total);
    const uyari = kalemUyarisi(kalem);
    alan("warning").textContent = uyari;
    alan("warning").hidden = uyari === "";
    adetDugmeleriniAyarla(satir, Number(kalem.quantity), Number(kalem.stock), kalem.name ?? "Ürün");
}

function sepetSatiriOlustur(sablon, kalem) {
    const satir = sablon.content.firstElementChild.cloneNode(true);
    const alan = (ad) => satir.querySelector('[data-field="' + ad + '"]');
    satir.dataset.cartItem = anahtar(kalem.product_id, kalem.store_id);
    satir.querySelectorAll('[data-field="product-id"]').forEach((girdi) => { girdi.value = String(kalem.product_id); });
    satir.querySelectorAll('[data-field="store-id"]').forEach((girdi) => { girdi.value = String(kalem.store_id); });
    alan("name").textContent = kalem.name ?? "—";
    const gorsel = alan("image");
    gorsel.hidden = !kalem.image_url;
    alan("image-fallback").hidden = Boolean(kalem.image_url);
    if (kalem.image_url) gorsel.src = kalem.image_url;
    alan("remove").setAttribute("aria-label", (kalem.name ?? "Ürün") + " ürününü sepetten çıkar");
    satiriDoldur(satir, kalem);
    return satir;
}

function sepetGrubuOlustur(grupSablonu, kalemSablonu, grup) {
    const bolum = grupSablonu.content.firstElementChild.cloneNode(true);
    const baslikId = "cart-group-" + grup.store_id;
    bolum.dataset.cartGroup = String(grup.store_id);
    bolum.hidden = grup.quantity === 0;
    bolum.setAttribute("aria-labelledby", baslikId);
    bolum.querySelector('[data-field="store-name"]').id = baslikId;
    bolum.querySelector('[data-field="store-name-text"]').textContent = grup.store_name;
    bolum.querySelector('[data-field="group-total"]').textContent = tl(grup.total);
    const liste = bolum.querySelector('[data-field="items"]');
    liste.setAttribute("aria-label", grup.store_name + " kırtasiyesinden ürünler");
    liste.replaceChildren(...grup.items.map((kalem) => sepetSatiriOlustur(kalemSablonu, kalem)));
    return bolum;
}

/** Şeridi baştan kurar: yalnızca satır eklendiğinde veya silindiğinde (sunucu onayından sonra). */
function sepetSeridiniKur(sepet) {
    const kapsayici = document.getElementById("cart-groups");
    const grupSablonu = document.getElementById("cart-group-template");
    const kalemSablonu = document.getElementById("cart-item-template");
    if (!kapsayici || !grupSablonu || !kalemSablonu) return;
    kapsayici.replaceChildren(...sepet.groups.map((grup) => sepetGrubuOlustur(grupSablonu, kalemSablonu, grup)));
}

/** Satırlar aynıysa (yalnız adet değiştiyse) şerit yeniden kurulmaz; yazılar yerinde değişir. */
function seridiYerindeGuncelle(sepet) {
    const kapsayici = document.getElementById("cart-groups");
    if (!kapsayici) return true;
    const satirlar = new Map([...kapsayici.querySelectorAll("[data-cart-item]")].map((s) => [s.dataset.cartItem, s]));
    const kalemler = sepet.groups.flatMap((g) => g.items);
    if (kalemler.length !== satirlar.size || kalemler.some((k) => !satirlar.has(anahtar(k.product_id, k.store_id)))) {
        return false;
    }
    sepet.groups.forEach((grup) => {
        const bolum = kapsayici.querySelector('[data-cart-group="' + grup.store_id + '"]');
        if (!bolum) return;
        bolum.hidden = grup.quantity === 0;
        bolum.querySelector('[data-field="group-total"]').textContent = tl(grup.total);
        grup.items.forEach((k) => satiriDoldur(satirlar.get(anahtar(k.product_id, k.store_id)), k));
    });
    return true;
}

/** Toplam, ürün sayısı, telefon düğmesi ve kırtasiye sayısı. */
function sepetOzetiniCiz(sepet) {
    const doluGrup = sepet.groups.filter((g) => g.quantity > 0).length;
    const bos = sepet.quantity === 0;
    const magazaSayisi = document.getElementById("cart-store-count");
    if (magazaSayisi) {
        magazaSayisi.hidden = doluGrup < 2;
        magazaSayisi.textContent = doluGrup + " kırtasiye, her biri ayrı sipariş";
    }
    document.getElementById("cart-empty")?.toggleAttribute("hidden", !bos);
    const toplam = document.getElementById("cart-total");
    if (toplam) toplam.textContent = tl(sepet.total);
    const rozet = document.getElementById("cart-count-badge");
    if (rozet) rozet.textContent = sepet.quantity + " ürün";
    document.getElementById("cart-stock-warning")?.toggleAttribute("hidden", bos || Boolean(durum.sepet?.can_checkout));

    const fab = document.querySelector(".shop-cart-fab");
    const fabSayi = document.getElementById("cart-fab-count");
    if (fabSayi) {
        fabSayi.textContent = String(sepet.quantity);
        fabSayi.hidden = sepet.quantity === 0;
    }
    fab?.setAttribute("aria-label", "Sepeti aç, " + sepet.quantity + " ürün");
    siparisKilidiniAyarla();
}

/** Sipariş ancak sepet onaylıysa ve bekleyen/süren sepet isteği yoksa verilebilir. */
function siparisKilidiniAyarla() {
    const verilebilir = Boolean(durum.sepet?.can_checkout) && !sepetMesgul();
    const ac = document.getElementById("cart-checkout-open");
    const gonder = document.getElementById("checkout-submit");
    if (ac) ac.disabled = !verilebilir;
    if (gonder) gonder.disabled = !verilebilir;
    document.getElementById("cart")?.setAttribute("aria-busy", String(sepetMesgul()));
}

/** Kart ve satıcı satırları: seçilebilecek en çok adet = stok − sepetteki adet; sepetteyse not. */
function kartlariCiz(sepet) {
    const adetler = new Map();
    (sepet?.groups ?? []).forEach((grup) => {
        grup.items.forEach((k) => adetler.set(anahtar(k.product_id, k.store_id), Number(k.quantity)));
    });
    document.querySelectorAll("[data-card-cart]").forEach((kutu) => {
        if (kutu.querySelector("form")?.getAttribute("aria-busy") === "true") return;
        const adet = adetler.get(kutu.dataset.cardCart) ?? 0;
        const kalan = Math.max(0, (Number(kutu.dataset.stock) || 0) - adet);
        const girdi = kutu.querySelector('[data-field="pick-quantity"]');
        if (girdi) {
            girdi.max = String(Math.max(1, kalan));
            girdi.disabled = kalan <= 0;
            secimiAyarla(girdi, girdi.value);
        }
        const ekle = kutu.querySelector(".js-stock-add");
        if (ekle) ekle.disabled = kalan <= 0;
        const not = kutu.querySelector('[data-field="in-cart"]');
        if (not) not.hidden = adet === 0;
        const sayi = kutu.querySelector('[data-field="in-cart-count"]');
        if (sayi) sayi.textContent = String(adet);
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
}

function sepetFormlariniKur() {
    document.addEventListener("submit", (olay) => {
        const form = olay.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.cartAction) return;
        olay.preventDefault();
        const satir = form.closest("[data-cart-item]");
        if (satir) {
            satirIslemi(satir, form.dataset.cartAction === "remove" ? "remove" : olay.submitter?.dataset.field);
            return;
        }
        if (form.dataset.cartAction === "add" && form.getAttribute("aria-busy") !== "true") sepeteEkle(form);
    });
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
        saticilar.textContent = (Number(teklif.seller_count) || 0) + " kırtasiyede";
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
            // Sepetteki kalemlerin stoğu ve sipariş verilebilirlik sunucudan yeniden alınır (sırayla).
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
    form.addEventListener("submit", (olay) => {
        // Sepette onaylanmamış değişiklik varken sipariş gitmez; tutar sunucudakiyle aynı olmayabilir.
        if (sepetMesgul()) {
            olay.preventDefault();
            bildir("Sepet güncelleniyor; bir saniye sonra yeniden deneyin.", true);
            return;
        }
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
    adetSeciciKur();
    sepetFormlariniKur();
    siparisFormuKur();
    document.querySelectorAll('[data-field="pick-quantity"]').forEach((girdi) => secimiAyarla(girdi, girdi.value));
    if (document.getElementById("cart")) sepetiYenile();
    stokYenilemeKur();
    sesliOkuKur(document.getElementById("main-content"), document.querySelector("[data-sesli-oku]"));
}

if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", baslat);
} else {
    baslat();
}
