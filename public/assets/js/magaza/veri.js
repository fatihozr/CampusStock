/**
 * Mağaza veri katmanı: sayfalar kırtasiye, ürün, sepet, sipariş, iade, değerlendirme ve
 * profil verisine yalnızca bu modülün fonksiyonlarıyla erişir. Dönen yapılar, iş kuralları ve
 * hata kodları API sözleşmesiyle (docs/api.md) aynıdır; hatalar api.js'teki ApiHatasi ile
 * fırlatılır. Böylece veri kaynağı bu dosyada tek yerde değiştirilir, sayfa modülleri etkilenmez.
 *
 * Kaynak: geliştirme kataloğu (ornek-katalog.js). Sepet, sipariş, iade, değerlendirme ve
 * profil değişiklikleri tarayıcıda kullanıcıya özel anahtarlarla saklanır.
 */

import { ApiHatasi } from "../api.js";
import { kartNoHatasi, sktGecerli } from "../validate.js";
import { KIRTASIYELER, KATEGORILER, URUNLER, STOK, DEGERLENDIRMELER } from "./ornek-katalog.js";

const GECIKME = 250; // ağ gecikmesine yakın; yükleniyor durumları gerçekçi görünsün
const bekle = (ms = GECIKME) => new Promise((coz) => setTimeout(coz, ms));

export const SAYFA_BOYUTU = 12;
export const UCRETSIZ_KARGO_SINIRI = 300;
export const KARGO_UCRETI = 29.9;
export const DURUMLAR = ["Hazırlanıyor", "Ödeme Onaylandı", "Kargoya Verildi", "Teslim Edildi"];

/* ====================================================================
   Depolama: kullanıcıya özel anahtar; depolama kapalıysa bellekte tutulur
   ==================================================================== */

const bellek = new Map();
const onek = () => `campusstock.${document.body?.dataset.kullanici ?? "misafir"}.`;

function oku(ad, varsayilan) {
    try {
        const ham = localStorage.getItem(onek() + ad);
        return ham === null ? varsayilan : JSON.parse(ham);
    } catch {
        return bellek.has(ad) ? structuredClone(bellek.get(ad)) : varsayilan;
    }
}

function yaz(ad, deger) {
    try {
        localStorage.setItem(onek() + ad, JSON.stringify(deger));
    } catch {
        bellek.set(ad, structuredClone(deger));
    }
}

/** Oturumdaki kullanıcının sunucudan gelen profili (yerleşimdeki data-profil) */
function sunucuProfili() {
    try {
        return JSON.parse(document.body?.dataset.profil ?? "{}");
    } catch {
        return {};
    }
}

/* ====================================================================
   Katalog yardımcıları
   ==================================================================== */

const kategoriBul = (id) => KATEGORILER.find((k) => k.id === id);
const urunBul = (id) => URUNLER.find((u) => u.id === Number(id));
const kirtasiyeBul = (id) => KIRTASIYELER.find((k) => k.id === Number(id));
const yuvarla = (n) => Math.round(n * 100) / 100;

/** Katalog stoku eksi bu tarayıcıda verilen siparişler */
function stokBilgisi(kirtasiyeId, urunId) {
    const s = STOK[kirtasiyeId]?.[urunId];
    if (!s) {
        return null;
    }
    const satilan = oku("satilan", {})[`${kirtasiyeId}-${urunId}`] ?? 0;
    return { fiyat: s.fiyat, miktar: Math.max(0, s.miktar - satilan) };
}

function degerlendirmeleriGetir(urunId) {
    const katalog = DEGERLENDIRMELER[urunId] ?? [];
    const benim = Object.values(oku("degerlendirmeler", {}))
        .filter((d) => d.urunId === Number(urunId))
        .map((d) => ({ kullanici: d.kullanici, puan: d.puan, yorum: d.yorum, tarih: d.tarih, benim: true }));
    return [...benim, ...katalog].sort((a, b) => b.tarih.localeCompare(a.tarih));
}

function puanOzeti(urunId) {
    const liste = degerlendirmeleriGetir(urunId);
    const ortalama = liste.length ? liste.reduce((t, d) => t + d.puan, 0) / liste.length : null;
    return { ortalamaPuan: ortalama === null ? null : Math.round(ortalama * 10) / 10, degerlendirmeSayisi: liste.length };
}

function urunBicimle(u, kirtasiyeId) {
    const stok = stokBilgisi(kirtasiyeId, u.id);
    const kategori = kategoriBul(u.kategoriId);
    return {
        id: u.id,
        ad: u.ad,
        aciklama: u.aciklama,
        kategori: { id: kategori.id, ad: kategori.ad },
        gorsel: kategori.gorsel,
        fiyat: stok.fiyat,
        stok: stok.miktar,
        ...puanOzeti(u.id),
    };
}

function kirtasiyeBicimle(k) {
    const urunSayisi = Object.keys(STOK[k.id] ?? {}).filter((u) => (stokBilgisi(k.id, Number(u))?.miktar ?? 0) > 0).length;
    return { ...k, urunSayisi };
}

/** Türkçe büyük/küçük harf duyarsız arama için */
const kucult = (s) => String(s).toLocaleLowerCase("tr-TR");

/* ====================================================================
   Kırtasiye ve ürünler (FR-11 – FR-18)
   ==================================================================== */

/** Kullanıcının üniversitesindeki kırtasiyeler (GET /api/v1/stores) */
export async function kirtasiyeler() {
    await bekle();
    return KIRTASIYELER.map(kirtasiyeBicimle);
}

/** Tek kırtasiye; başka üniversitenin veya olmayan kırtasiye 404 (FR-12) */
export async function kirtasiye(id) {
    await bekle(60);
    const k = kirtasiyeBul(id);
    if (!k) {
        throw new ApiHatasi(404, "Aradığınız kırtasiye bulunamadı.");
    }
    return kirtasiyeBicimle(k);
}

/** Kategori listesi (GET /api/v1/categories) */
export async function kategoriler() {
    await bekle(60);
    return KATEGORILER.map(({ id, ad }) => ({ id, ad }));
}

/**
 * Kırtasiyenin ürünleri: arama, kategori filtresi ve sayfalama.
 * GET /api/v1/stationeries/{id}/products?kategori=3&q=kalem&sayfa=1
 * Tükenen ürünler listenin sonunda gösterilir.
 */
export async function urunler(kirtasiyeId, { q = "", kategoriId = null, sayfa = 1 } = {}) {
    await bekle();
    const k = kirtasiyeBul(kirtasiyeId);
    if (!k) {
        throw new ApiHatasi(404, "Aradığınız kırtasiye bulunamadı.");
    }
    const arama = kucult(String(q).trim().slice(0, 50));
    let liste = URUNLER
        .filter((u) => STOK[k.id]?.[u.id])
        .filter((u) => !kategoriId || u.kategoriId === Number(kategoriId))
        .filter((u) => arama.length < 2 || kucult(u.ad).includes(arama))
        .map((u) => urunBicimle(u, k.id));
    liste = [...liste.filter((u) => u.stok > 0), ...liste.filter((u) => u.stok === 0)];

    const sayfaSayisi = Math.max(1, Math.ceil(liste.length / SAYFA_BOYUTU));
    const gecerliSayfa = Math.min(Math.max(1, Number(sayfa) || 1), sayfaSayisi);
    return {
        urunler: liste.slice((gecerliSayfa - 1) * SAYFA_BOYUTU, gecerliSayfa * SAYFA_BOYUTU),
        toplam: liste.length,
        sayfa: gecerliSayfa,
        sayfaSayisi,
    };
}

/** Ürün detayı, seçili kırtasiyedeki stok, ortalama puan ve değerlendirmeler (GET /api/v1/products/{id}) */
export async function urun(urunId, kirtasiyeId) {
    await bekle();
    const u = urunBul(urunId);
    const k = kirtasiyeBul(kirtasiyeId);
    if (!u || !k || !STOK[k.id]?.[u.id]) {
        throw new ApiHatasi(404, "Aradığınız ürün bu kırtasiyede bulunamadı.");
    }
    return {
        ...urunBicimle(u, k.id),
        kirtasiye: { id: k.id, ad: k.ad },
        degerlendirmeler: degerlendirmeleriGetir(u.id),
    };
}

/* ====================================================================
   Sepet (FR-31 – FR-35)
   ==================================================================== */

const bosSepet = () => ({ kirtasiyeId: null, kalemler: [] });
const sepetiOku = () => oku("sepet", bosSepet());

function sepetiYaz(sepet) {
    if (sepet.kalemler.length === 0) {
        sepet.kirtasiyeId = null;
    }
    yaz("sepet", sepet);
    window.dispatchEvent(new CustomEvent("sepet-degisti"));
}

function adetDogrula(adet) {
    const n = Number(adet);
    if (!Number.isInteger(n) || n < 1 || n > 99) {
        throw new ApiHatasi(422, "Adet 1 ile 99 arasında bir sayı olmalı.", { adet: "Adet 1 ile 99 arasında bir sayı olmalı." });
    }
    return n;
}

/** Fiyatlar her zaman katalogdan (sunucudan) okunur; istemcideki hesap yalnızca gösterimdir */
function sepetOzeti(sepet) {
    const k = sepet.kirtasiyeId ? kirtasiyeBul(sepet.kirtasiyeId) : null;
    const kalemler = sepet.kalemler
        .map((kalem) => {
            const u = urunBul(kalem.urunId);
            const stok = k ? stokBilgisi(k.id, kalem.urunId) : null;
            if (!u || !stok) {
                return null;
            }
            const kategori = kategoriBul(u.kategoriId);
            return {
                urunId: u.id,
                ad: u.ad,
                gorsel: kategori.gorsel,
                kategori: kategori.ad,
                birimFiyat: stok.fiyat,
                adet: kalem.adet,
                stok: stok.miktar,
                araToplam: yuvarla(stok.fiyat * kalem.adet),
            };
        })
        .filter(Boolean);
    const araToplam = yuvarla(kalemler.reduce((t, x) => t + x.araToplam, 0));
    const kargoUcreti = araToplam === 0 || araToplam >= UCRETSIZ_KARGO_SINIRI ? 0 : KARGO_UCRETI;
    return {
        kirtasiye: k ? { id: k.id, ad: k.ad } : null,
        kalemler,
        adet: kalemler.reduce((t, x) => t + x.adet, 0),
        araToplam,
        kargoUcreti,
        toplam: yuvarla(araToplam + kargoUcreti),
    };
}

/** Sepetteki toplam ürün adedi (üst menü rozeti); beklemeden döner */
export function sepetAdedi() {
    return sepetiOku().kalemler.reduce((t, k) => t + (Number(k.adet) || 0), 0);
}

/** GET /api/v1/cart */
export async function sepet() {
    await bekle(150);
    return sepetOzeti(sepetiOku());
}

/**
 * POST /api/v1/cart/items — kurallar sırayla: adet, kırtasiye, tek kırtasiye (409), stok (422).
 * @throws {ApiHatasi} 404, 409 (kod: FARKLI_KIRTASIYE), 422
 */
export async function sepeteEkle(urunId, kirtasiyeId, adet = 1) {
    await bekle(200);
    const n = adetDogrula(adet);
    const k = kirtasiyeBul(kirtasiyeId);
    const u = urunBul(urunId);
    const stok = k && u ? stokBilgisi(k.id, u.id) : null;
    if (!stok) {
        throw new ApiHatasi(404, "Ürün bu kırtasiyede bulunamadı.");
    }

    const s = sepetiOku();
    if (s.kalemler.length > 0 && s.kirtasiyeId !== k.id) {
        const hata = new ApiHatasi(409, "Sepetinizde başka bir kırtasiyenin ürünleri var.");
        hata.kod = "FARKLI_KIRTASIYE";
        hata.mevcutKirtasiye = kirtasiyeBul(s.kirtasiyeId)?.ad ?? "";
        throw hata;
    }

    const mevcut = s.kalemler.find((x) => x.urunId === u.id);
    const sepettekiAdet = mevcut?.adet ?? 0;
    if (stok.miktar === 0) {
        throw new ApiHatasi(422, "Bu ürün tükendi.");
    }
    if (sepettekiAdet + n > stok.miktar) {
        const kalan = stok.miktar - sepettekiAdet;
        throw new ApiHatasi(422, kalan > 0
            ? `Bu üründen en fazla ${kalan} adet daha ekleyebilirsiniz.`
            : `Bu üründen sepetinizde zaten stoktaki ${stok.miktar} adedin tamamı var.`);
    }

    s.kirtasiyeId = k.id;
    if (mevcut) {
        mevcut.adet += n;
    } else {
        s.kalemler.push({ urunId: u.id, adet: n });
    }
    sepetiYaz(s);
    return sepetOzeti(s);
}

/** PUT /api/v1/cart/items/{urunId} */
export async function adetGuncelle(urunId, adet) {
    await bekle(200);
    const n = adetDogrula(adet);
    const s = sepetiOku();
    const kalem = s.kalemler.find((x) => x.urunId === Number(urunId));
    if (!kalem) {
        throw new ApiHatasi(404, "Ürün sepetinizde bulunamadı.");
    }
    const stok = stokBilgisi(s.kirtasiyeId, kalem.urunId);
    if (n > stok.miktar) {
        throw new ApiHatasi(422, `Bu kırtasiyede en fazla ${stok.miktar} adet var.`);
    }
    kalem.adet = n;
    sepetiYaz(s);
    return sepetOzeti(s);
}

/** DELETE /api/v1/cart/items/{urunId} */
export async function sepettenCikar(urunId) {
    await bekle(200);
    const s = sepetiOku();
    const once = s.kalemler.length;
    s.kalemler = s.kalemler.filter((x) => x.urunId !== Number(urunId));
    if (s.kalemler.length === once) {
        throw new ApiHatasi(404, "Ürün sepetinizde bulunamadı.");
    }
    sepetiYaz(s);
    return sepetOzeti(s);
}

/** DELETE /api/v1/cart */
export async function sepetiBosalt() {
    await bekle(150);
    sepetiYaz(bosSepet());
    return sepetOzeti(bosSepet());
}

/* ====================================================================
   Ödeme doğrulaması (validate.js ile aynı kurallar) ve siparişler (FR-36 – FR-49)
   ==================================================================== */

function kartHatalari(kart) {
    const hatalar = {};
    const noHatasi = kartNoHatasi(kart.no);
    if (noHatasi) hatalar.kart_no = noHatasi;
    if (!String(kart.sahip ?? "").trim()) hatalar.kart_sahip = "Kart üzerindeki adı yazın.";
    if (!sktGecerli(kart.skt)) hatalar.kart_skt = "Son kullanma tarihini AA/YY biçiminde ve geçmemiş olarak yazın.";
    if (!/^\d{3}$/.test(String(kart.cvv ?? ""))) hatalar.kart_cvv = "CVV kartın arkasındaki 3 hanedir.";
    return hatalar;
}

/** Örnek siparişler: dört durumun da görülebilmesi için ilk açılışta bir kez oluşturulur */
function ornekSiparisler() {
    const p = sunucuProfili();
    const teslimat = teslimatMetni(p);
    const gun = (n, saat = "14:30") => {
        const d = new Date();
        d.setDate(d.getDate() - n);
        const [h, dk] = saat.split(":");
        d.setHours(Number(h), Number(dk), 0, 0);
        return d.toISOString();
    };
    const tarihSadece = (n) => gun(n).slice(0, 10);
    const kalem = (k, id, adet) => {
        const u = urunBul(id);
        return { urunId: id, ad: u.ad, gorsel: kategoriBul(u.kategoriId).gorsel, adet, birimFiyat: STOK[k][id].fiyat };
    };
    const siparis = (id, k, kalemler, durum, gecmis, kargo, odeme) => {
        const araToplam = yuvarla(kalemler.reduce((t, x) => t + x.birimFiyat * x.adet, 0));
        const kargoUcreti = araToplam >= UCRETSIZ_KARGO_SINIRI ? 0 : KARGO_UCRETI;
        return {
            id, tarih: gecmis[0].tarih, kirtasiye: { id: k, ad: kirtasiyeBul(k).ad }, durum, kalemler,
            araToplam, kargoUcreti, toplam: yuvarla(araToplam + kargoUcreti),
            odeme, teslimat, kargo, durumGecmisi: gecmis,
        };
    };
    const kart = { yontem: "Kredi Kartı", kartSon4: "**** **** **** 4242", kartSahibi: `${p.ad ?? ""} ${p.soyad ?? ""}`.trim(), durum: "Başarılı" };

    return [
        siparis(1043, 101, [kalem(101, 6, 2), kalem(101, 1, 3)], "Hazırlanıyor",
            [{ durum: "Hazırlanıyor", tarih: gun(1, "10:12") }], null,
            { yontem: "Kapıda Ödeme", kartSon4: null, kartSahibi: null, durum: "Bekliyor" }),
        siparis(1041, 102, [kalem(102, 22, 1), kalem(102, 2, 1)], "Kargoya Verildi",
            [{ durum: "Hazırlanıyor", tarih: gun(3, "09:40") }, { durum: "Ödeme Onaylandı", tarih: gun(3, "09:41") },
             { durum: "Kargoya Verildi", tarih: gun(2, "16:05") }],
            { firma: "Yurtiçi Kargo", takipNo: "YK7350298461", tahminiTeslim: tarihSadece(-1), durum: "Yolda" }, kart),
        siparis(1038, 101, [kalem(101, 10, 1), kalem(101, 9, 2)], "Teslim Edildi",
            [{ durum: "Hazırlanıyor", tarih: gun(12, "13:20") }, { durum: "Ödeme Onaylandı", tarih: gun(12, "13:21") },
             { durum: "Kargoya Verildi", tarih: gun(11, "11:00") }, { durum: "Teslim Edildi", tarih: gun(9, "15:45") }],
            { firma: "Aras Kargo", takipNo: "AR5521093377", tahminiTeslim: tarihSadece(9), durum: "Teslim edildi" }, kart),
        siparis(1035, 103, [kalem(103, 15, 1), kalem(103, 17, 1)], "Teslim Edildi",
            [{ durum: "Hazırlanıyor", tarih: gun(25, "18:02") }, { durum: "Ödeme Onaylandı", tarih: gun(25, "18:03") },
             { durum: "Kargoya Verildi", tarih: gun(24, "10:30") }, { durum: "Teslim Edildi", tarih: gun(22, "12:15") }],
            { firma: "MNG Kargo", takipNo: "MN0048217755", tahminiTeslim: tarihSadece(22), durum: "Teslim edildi" }, kart),
    ];
}

function siparisleriOku() {
    let liste = oku("siparisler", null);
    if (liste === null) {
        liste = ornekSiparisler();
        yaz("siparisler", liste);
        const ilkIade = {
            id: 7, siparisId: 1035, tarih: new Date(Date.now() - 20 * 864e5).toISOString(), durum: "Onaylandı",
            neden: "Kuru boya kutusu açıldığında üç kalemin ucu kırıktı.",
            kalemler: [{ urunId: 15, ad: urunBul(15).ad, adet: 1, birimFiyat: STOK[103][15].fiyat }],
            tutar: STOK[103][15].fiyat,
        };
        yaz("iadeler", [ilkIade]);
    }
    return liste;
}

function teslimatMetni(p) {
    return {
        adSoyad: `${p.ad ?? ""} ${p.soyad ?? ""}`.trim(),
        telefon: p.telefon ?? "",
        adres: [p.mahalle, p.sokak].filter(Boolean).join(", "),
        ilce: p.ilce ?? "",
        il: p.il ?? "",
        postaKodu: p.postaKodu ?? "",
    };
}

/** GET /api/v1/orders — en yeni üstte */
export async function siparisler() {
    await bekle();
    const liste = siparisleriOku(); // ilk açılışta örnek iade de burada oluşur; iadelerden önce okunmalı
    const iadeler = oku("iadeler", []);
    return liste
        .map((s) => ({ ...s, iade: iadeler.find((i) => i.siparisId === s.id) ?? null }))
        .sort((a, b) => b.tarih.localeCompare(a.tarih));
}

/** GET /api/v1/orders/{id} — başkasının siparişi de olmayan sipariş de 404 (IDOR) */
export async function siparis(id) {
    await bekle();
    const s = siparisleriOku().find((x) => x.id === Number(id));
    if (!s) {
        throw new ApiHatasi(404, "Aradığınız sipariş bulunamadı.");
    }
    const degerlendirmeler = oku("degerlendirmeler", {});
    return {
        ...s,
        kalemler: s.kalemler.map((k) => ({ ...k, degerlendirme: degerlendirmeler[`${s.id}-${k.urunId}`] ?? null })),
        iade: oku("iadeler", []).find((i) => i.siparisId === s.id) ?? null,
    };
}

/**
 * POST /api/v1/orders — kart doğrulaması (422), simülasyon kuralı: 0000 ile biten kart reddedilir (402),
 * stok yetersizliği (409). Kart numarasının yalnızca son 4 hanesi saklanır; CVV hiç saklanmaz (FR-45).
 */
export async function siparisOlustur({ odemeYontemi, kart = {}, teslimat }) {
    await bekle(900);
    const s = sepetiOku();
    if (s.kalemler.length === 0) {
        throw new ApiHatasi(422, "Sepetiniz boş.");
    }

    const kartNo = String(kart.no ?? "").replace(/\D+/g, "");
    if (odemeYontemi === "Kredi Kartı") {
        const hatalar = kartHatalari({ ...kart, no: kartNo });
        if (Object.keys(hatalar).length) {
            throw new ApiHatasi(422, `${Object.keys(hatalar).length} alanı düzeltmeniz gerekiyor.`, hatalar);
        }
        if (kartNo.endsWith("0000")) {
            throw new ApiHatasi(402, "Ödeme onaylanmadı. Kart bilgilerinizi kontrol edip tekrar deneyin.");
        }
    } else if (odemeYontemi !== "Kapıda Ödeme") {
        throw new ApiHatasi(422, "Bir ödeme yöntemi seçin.", { odeme_yontemi: "Bir ödeme yöntemi seçin." });
    }

    for (const kalem of s.kalemler) {
        const stok = stokBilgisi(s.kirtasiyeId, kalem.urunId);
        if (!stok || stok.miktar < kalem.adet) {
            throw new ApiHatasi(409, `Sepetinizdeki ${urunBul(kalem.urunId).ad} için yeterli stok kalmadı. Sepetinizi güncelleyin.`);
        }
    }

    const ozet = sepetOzeti(s);
    const liste = siparisleriOku();
    const simdi = new Date().toISOString();
    const yeni = {
        id: Math.max(1043, ...liste.map((x) => x.id)) + 1,
        tarih: simdi,
        kirtasiye: ozet.kirtasiye,
        durum: odemeYontemi === "Kredi Kartı" ? "Ödeme Onaylandı" : "Hazırlanıyor",
        kalemler: ozet.kalemler.map(({ urunId, ad, gorsel, adet, birimFiyat }) => ({ urunId, ad, gorsel, adet, birimFiyat })),
        araToplam: ozet.araToplam,
        kargoUcreti: ozet.kargoUcreti,
        toplam: ozet.toplam,
        odeme: odemeYontemi === "Kredi Kartı"
            ? { yontem: "Kredi Kartı", kartSon4: `**** **** **** ${kartNo.slice(-4)}`, kartSahibi: String(kart.sahip).trim(), durum: "Başarılı" }
            : { yontem: "Kapıda Ödeme", kartSon4: null, kartSahibi: null, durum: "Bekliyor" },
        teslimat,
        kargo: null,
        durumGecmisi: odemeYontemi === "Kredi Kartı"
            ? [{ durum: "Hazırlanıyor", tarih: simdi }, { durum: "Ödeme Onaylandı", tarih: simdi }]
            : [{ durum: "Hazırlanıyor", tarih: simdi }],
    };

    // Stok düşümü (veritabanında sipariş fonksiyonu tek transaction'da yapar)
    const satilan = oku("satilan", {});
    for (const k of s.kalemler) {
        const anahtar = `${s.kirtasiyeId}-${k.urunId}`;
        satilan[anahtar] = (satilan[anahtar] ?? 0) + k.adet;
    }
    yaz("satilan", satilan);
    yaz("siparisler", [yeni, ...liste]);
    sepetiYaz(bosSepet());
    return { siparisId: yeni.id, toplam: yeni.toplam };
}

/* ====================================================================
   İade (FR-50 – FR-53) ve değerlendirme (FR-54 – FR-58)
   ==================================================================== */

/** GET /api/v1/returns */
export async function iadeler() {
    await bekle();
    siparisleriOku(); // örnek veriler ilk açılışta hazırlansın
    return [...oku("iadeler", [])].sort((a, b) => b.tarih.localeCompare(a.tarih));
}

/** POST /api/v1/orders/{id}/return — yalnızca teslim edilmiş siparişe, sipariş başına bir kez */
export async function iadeOlustur(siparisId, { neden, urunIdleri }) {
    await bekle(500);
    const s = siparisleriOku().find((x) => x.id === Number(siparisId));
    if (!s) {
        throw new ApiHatasi(404, "Aradığınız sipariş bulunamadı.");
    }
    if (s.durum !== "Teslim Edildi") {
        throw new ApiHatasi(409, "Yalnızca teslim edilmiş siparişler için iade talebi oluşturabilirsiniz.");
    }
    const liste = oku("iadeler", []);
    if (liste.some((i) => i.siparisId === s.id)) {
        throw new ApiHatasi(409, "Bu sipariş için zaten bir iade talebiniz var.");
    }
    const hatalar = {};
    const metin = String(neden ?? "").trim();
    if (metin.length < 10 || metin.length > 500) {
        hatalar.iade_neden = "İade nedeni 10 ile 500 karakter arasında olmalıdır.";
    }
    const secilen = s.kalemler.filter((k) => (urunIdleri ?? []).map(Number).includes(k.urunId));
    if (secilen.length === 0) {
        hatalar.iade_urunler = "İade edilecek en az bir ürün seçin.";
    }
    if (Object.keys(hatalar).length) {
        throw new ApiHatasi(422, `${Object.keys(hatalar).length} alanı düzeltmeniz gerekiyor.`, hatalar);
    }
    const iade = {
        id: Math.max(7, ...liste.map((i) => i.id)) + 1,
        siparisId: s.id,
        tarih: new Date().toISOString(),
        durum: "İncelemede",
        neden: metin,
        kalemler: secilen.map(({ urunId, ad, adet, birimFiyat }) => ({ urunId, ad, adet, birimFiyat })),
        tutar: yuvarla(secilen.reduce((t, k) => t + k.birimFiyat * k.adet, 0)),
    };
    yaz("iadeler", [iade, ...liste]);
    return iade;
}

/** POST /api/v1/order-items/{id}/review — teslim edilmiş siparişte, kalem başına bir kez */
export async function degerlendir(siparisId, urunId, { puan, yorum }) {
    await bekle(400);
    const s = siparisleriOku().find((x) => x.id === Number(siparisId));
    const kalem = s?.kalemler.find((k) => k.urunId === Number(urunId));
    if (!s || !kalem) {
        throw new ApiHatasi(404, "Sipariş kalemi bulunamadı.");
    }
    if (s.durum !== "Teslim Edildi") {
        throw new ApiHatasi(409, "Ürünü teslim aldıktan sonra değerlendirebilirsiniz.");
    }
    const tum = oku("degerlendirmeler", {});
    const anahtar = `${s.id}-${kalem.urunId}`;
    if (tum[anahtar]) {
        throw new ApiHatasi(409, "Bu ürünü bu sipariş için zaten değerlendirdiniz.");
    }
    const n = Number(puan);
    const metin = String(yorum ?? "").trim();
    const hatalar = {};
    if (!Number.isInteger(n) || n < 1 || n > 5) hatalar.puan = "1 ile 5 arasında bir puan seçin.";
    if (metin.length > 1000) hatalar.yorum = "Yorum en fazla 1000 karakter olabilir.";
    if (Object.keys(hatalar).length) {
        throw new ApiHatasi(422, `${Object.keys(hatalar).length} alanı düzeltmeniz gerekiyor.`, hatalar);
    }
    const p = sunucuProfili();
    tum[anahtar] = {
        urunId: kalem.urunId, puan: n, yorum: metin, tarih: new Date().toISOString(),
        kullanici: `${p.ad ?? ""} ${(p.soyad ?? "").charAt(0)}.`.trim(),
    };
    yaz("degerlendirmeler", tum);
    return tum[anahtar];
}

/** DELETE /api/v1/reviews/{id} — kullanıcı değerlendirmesini düzenleyemez, silebilir */
export async function degerlendirmeSil(siparisId, urunId) {
    await bekle(300);
    const tum = oku("degerlendirmeler", {});
    const anahtar = `${Number(siparisId)}-${Number(urunId)}`;
    if (!tum[anahtar]) {
        throw new ApiHatasi(404, "Değerlendirme bulunamadı.");
    }
    delete tum[anahtar];
    yaz("degerlendirmeler", tum);
    return null;
}

/* ====================================================================
   Profil (FR-05, FR-06)
   ==================================================================== */

/** GET /api/v1/profile — sunucudaki kayıt + bu tarayıcıda kaydedilen güncellemeler */
export async function profil() {
    await bekle(100);
    return { ...sunucuProfili(), ...oku("profil", {}) };
}

/** PUT /api/v1/profile — e-posta ve üniversite bu uçtan değiştirilemez (FR-03) */
export async function profilGuncelle(alanlar) {
    await bekle(400);
    const izinli = ["ad", "soyad", "telefon", "il", "ilce", "mahalle", "sokak", "postaKodu"];
    const guncel = { ...oku("profil", {}) };
    for (const ad of izinli) {
        if (ad in alanlar) {
            guncel[ad] = String(alanlar[ad]).trim();
        }
    }
    yaz("profil", guncel);
    return { ...sunucuProfili(), ...guncel };
}

/** Sipariş teslimat bilgisi için profilden adres */
export async function teslimatBilgisi() {
    return teslimatMetni(await profil());
}
