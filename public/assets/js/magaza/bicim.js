/**
 * Mağaza sayfalarının ortak gösterim yardımcıları: görsel adresi, stok/durum rozetleri,
 * yıldızlı puan, şablon kopyalama ve boş/hata durum kutusu.
 * Tüm metinler textContent ile yazılır; renk hiçbir rozette tek başına anlam taşımaz (UI 6).
 */

import { adres } from "../api.js";

/** <template id="..."> içeriğinin ilk öğesini kopyalar */
export function sablon(id) {
    return document.getElementById(id).content.firstElementChild.cloneNode(true);
}

/** Şablondaki data-alan="ad" öğesini bulur */
export const alan = (kok, ad) => kok.querySelector(`[data-alan="${ad}"]`);

export function gorselAdresi(ad) {
    return adres(`public/assets/img/urunler/${ad || "yer-tutucu"}.svg`);
}

/**
 * Ürün görseli; yüklenemezse yer tutucuya düşer (UI 18.1).
 * İlk satırdakiler hemen, diğerleri ekrana yaklaşınca yüklenir.
 */
export function gorselAyarla(img, gorsel, urunAdi, { tembel = true } = {}) {
    img.src = gorselAdresi(gorsel);
    img.alt = urunAdi;
    img.width = 400;
    img.height = 400;
    img.loading = tembel ? "lazy" : "eager";
    img.decoding = "async";
    img.addEventListener("error", () => { img.src = gorselAdresi(null); }, { once: true });
}

export function urunAdresi(urunId, kirtasiyeId) {
    return adres(`urun/${urunId}?kirtasiye=${kirtasiyeId}`);
}

/** 5 ve üzeri "Stokta", 1–4 "Son N ürün", 0 "Tükendi" (FR-18, UI 6) */
export function stokRozeti(miktar) {
    if (miktar <= 0) return { metin: "Tükendi", sinif: "rozet--gri", sesli: "Stokta yok, tükendi" };
    if (miktar < 5) return { metin: `Son ${miktar} ürün`, sinif: "rozet--uyari", sesli: `Stokta son ${miktar} ürün` };
    return { metin: "Stokta", sinif: "rozet--basari", sesli: "Stokta var" };
}

/** Sipariş durumu rozetleri: gri, mavi, turuncu, yeşil (UI 7.7) */
export function siparisDurumSinifi(durum) {
    return {
        "Hazırlanıyor": "rozet--gri",
        "Ödeme Onaylandı": "rozet--bilgi",
        "Kargoya Verildi": "rozet--uyari",
        "Teslim Edildi": "rozet--basari",
    }[durum] ?? "rozet--gri";
}

/** İade durumu rozetleri: İncelemede turuncu, Onaylandı yeşil, Reddedildi kırmızı */
export function iadeDurumSinifi(durum) {
    return { "İncelemede": "rozet--uyari", "Onaylandı": "rozet--basari", "Reddedildi": "rozet--hata" }[durum] ?? "rozet--gri";
}

export function rozet(metin, sinif) {
    const span = document.createElement("span");
    span.className = `rozet ${sinif}`;
    span.textContent = metin;
    return span;
}

export const puanYaz = (p) => Number(p).toLocaleString("tr-TR", { minimumFractionDigits: 1, maximumFractionDigits: 1 });

/** Yıldızlı puan: görsel yıldızlar ekran okuyucudan gizlidir, yerine "5 üzerinden 4,3" okunur */
export function yildizlar(puan) {
    const kap = document.createElement("span");
    kap.className = "yildizlar";
    const gorsel = document.createElement("span");
    gorsel.setAttribute("aria-hidden", "true");
    const tam = Math.round(puan);
    gorsel.textContent = "★".repeat(tam) + "☆".repeat(5 - tam);
    const metin = document.createElement("span");
    metin.className = "gorsel-gizli";
    metin.textContent = `5 üzerinden ${puanYaz(puan)} puan`;
    kap.append(gorsel, metin);
    return kap;
}

/**
 * Boş veya hata durum kutusu (yerleşimdeki #durum-sablonu).
 * @param {{simge: string, baslik: string, metin: string, eylem?: {metin: string, href?: string, tikla?: Function}}} s
 */
export function durumKutusu({ simge, baslik, metin, eylem = null }) {
    const kutu = sablon("durum-sablonu");
    alan(kutu, "simge").classList.add(simge);
    alan(kutu, "baslik").textContent = baslik;
    alan(kutu, "metin").textContent = metin;
    if (eylem) {
        const el = document.createElement(eylem.href ? "a" : "button");
        el.className = "btn btn-primary";
        el.textContent = eylem.metin;
        if (eylem.href) {
            el.href = eylem.href;
        } else {
            el.type = "button";
            el.addEventListener("click", eylem.tikla);
        }
        alan(kutu, "eylem").append(el);
    }
    return kutu;
}
