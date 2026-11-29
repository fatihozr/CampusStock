/**
 * Ödeme sayfası: teslimat adresi (profilden, düzenlenebilir), ödeme yöntemi, kart formu ve özet.
 *
 * - Kart numarası 4'lü gruplara ayrılır, son kullanma "AA/YY" olur; doğrulama Luhn ve tarih kontrolüyle
 *   istemcide de yapılır, asıl kontrol sunucudadır (FR-44).
 * - İstek sürerken düğme "Sipariş oluşturuluyor…" ve devre dışıdır; çift sipariş oluşmaz.
 * - 402 (ödeme onaylanmadı) ve 409 (stok yetersiz) formun üstünde açıklanır, sepet korunur;
 *   hatalı gönderimde yalnızca kart numarası ve CVV temizlenir (UI 9.2).
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { paraYaz } from "../ui.js";
import { formDogrulayici, telefonBicimle, telefonNormalize } from "../validate.js";
import { durumKutusu } from "./bicim.js";
import { profil, profilGuncelle, sepet, siparisOlustur } from "./veri.js";

const $ = (id) => document.getElementById(id);
const form = $("odeme-formu");
const ozetKutusu = $("form-ozet");
const onayDugmesi = $("siparisi-onayla");
const adresAlanlari = $("adres-alanlari");
const duzenleDugmesi = $("adres-duzenle");

const ADRES = ["phone", "city", "district", "neighborhood", "street", "zipcode"];
const KART = ["kart_no", "kart_sahip", "kart_skt", "kart_cvv"];

const dogrulayici = formDogrulayici(form, {
    phone:        { kurallar: "required|phone", etiket: "Telefon" },
    city:         { kurallar: "required|max:50", etiket: "İl" },
    district:     { kurallar: "required|max:50", etiket: "İlçe" },
    neighborhood: { kurallar: "required|max:100", etiket: "Mahalle" },
    street:       { kurallar: "required|max:200", etiket: "Açık adres" },
    zipcode:      { kurallar: "required|zipcode", etiket: "Posta kodu" },
    kart_no:      { kurallar: "required|kartno", etiket: "Kart numarası" },
    kart_sahip:   { kurallar: "required|max:60", etiket: "Kart üzerindeki ad" },
    kart_skt:     { kurallar: "required|skt", etiket: "Son kullanma tarihi" },
    kart_cvv:     { kurallar: "required|cvv", etiket: "CVV" },
}, ozetKutusu);

let kullanici = {};

/* ---------- Teslimat adresi ---------- */

function adresiOku() {
    const f = form.elements;
    return {
        adSoyad: `${kullanici.ad ?? ""} ${kullanici.soyad ?? ""}`.trim(),
        telefon: telefonNormalize(f.phone.value) ?? f.phone.value.trim(),
        il: f.city.value.trim(),
        ilce: f.district.value.trim(),
        adres: `${f.neighborhood.value.trim()}, ${f.street.value.trim()}`,
        postaKodu: f.zipcode.value.trim(),
    };
}

function adresOzetiniYaz() {
    const a = adresiOku();
    const satirlar = [
        a.adSoyad,
        a.adres,
        `${a.ilce} / ${a.il} ${a.postaKodu}`.trim(),
        a.telefon ? `Tel: ${telefonBicimle(a.telefon)}` : "",
    ].filter((s) => s && s !== "/" && s !== ", ");
    $("adres-ozeti").replaceChildren(...satirlar.flatMap((s, i) => (i ? [document.createElement("br"), s] : [s])));
}

function adresDuzenlemeAc(acik, { odak = true } = {}) {
    adresAlanlari.hidden = !acik;
    duzenleDugmesi.setAttribute("aria-expanded", String(acik));
    duzenleDugmesi.textContent = acik ? "Tamam" : "Düzenle";
    $("adres-ozeti").hidden = acik;
    if (!acik) {
        adresOzetiniYaz();
    }
    if (odak) {
        (acik ? form.elements.phone : duzenleDugmesi).focus();
    }
}

duzenleDugmesi.addEventListener("click", () => {
    if (!adresAlanlari.hidden && !dogrulayici.dogrula(ADRES)) {
        return; // hatalı adresle kapatılmaz
    }
    adresDuzenlemeAc(adresAlanlari.hidden);
});

/* ---------- Ödeme yöntemi ---------- */

const yontem = () => form.elements.odeme_yontemi.value;

for (const r of form.elements.odeme_yontemi) {
    r.addEventListener("change", () => {
        const kart = yontem() === "Kredi Kartı";
        $("kart-alanlari").hidden = !kart;
        $("kapida-notu").hidden = kart;
    });
}

/* ---------- Kart alanı biçimleme (maxlength yok: yapıştırılan değer kesilmeden temizlenir) ---------- */

const kartNo = form.elements.kart_no;
kartNo.addEventListener("input", () => {
    const r = kartNo.value.replace(/\D+/g, "").slice(0, 16);
    kartNo.value = r.replace(/(\d{4})(?=\d)/g, "$1 ");
});

const skt = form.elements.kart_skt;
skt.addEventListener("input", (olay) => {
    let r = skt.value.replace(/\D+/g, "").slice(0, 4);
    if (r.length === 1 && Number(r) > 1) r = "0" + r; // "5" → "05"
    const silme = olay.inputType?.startsWith("delete");
    skt.value = r.length > 2 || (r.length === 2 && !silme) ? `${r.slice(0, 2)}/${r.slice(2)}` : r;
});

const cvv = form.elements.kart_cvv;
cvv.addEventListener("input", () => { cvv.value = cvv.value.replace(/\D+/g, "").slice(0, 3); });

const telefon = form.elements.phone;
telefon.addEventListener("input", () => { telefon.value = telefonBicimle(telefon.value); });
const postaKodu = form.elements.zipcode;
postaKodu.addEventListener("input", () => { postaKodu.value = postaKodu.value.replace(/\D+/g, "").slice(0, 5); });

/* ---------- Gönderim ---------- */

function gonderiliyor(durum) {
    onayDugmesi.disabled = durum;
    onayDugmesi.setAttribute("aria-busy", String(durum));
    onayDugmesi.querySelector("[data-dugme-metin]").textContent = durum ? "Sipariş oluşturuluyor…" : "Siparişi Onayla";
}

function kartHassasAlanlariniTemizle() {
    kartNo.value = "";
    cvv.value = "";
}

form.addEventListener("submit", async (olay) => {
    olay.preventDefault();
    if (onayDugmesi.disabled) return;

    const kartla = yontem() === "Kredi Kartı";
    const adlar = [...ADRES, ...(kartla ? KART : [])];
    if (!dogrulayici.dogrula(adlar)) {
        // Hatalı adres alanı kapalı bölümdeyse bölüm açılır ki hata görünsün ve odak alabilsin
        if (ADRES.some((ad) => form.elements[ad].getAttribute("aria-invalid") === "true") && adresAlanlari.hidden) {
            adresDuzenlemeAc(true, { odak: false });
            dogrulayici.dogrula(adlar);
        }
        return;
    }

    gonderiliyor(true);
    try {
        const teslimat = adresiOku();
        if (!adresAlanlari.hidden && $("profile-kaydet").checked) {
            await profilGuncelle({
                telefon: teslimat.telefon, il: teslimat.il, ilce: teslimat.ilce,
                mahalle: form.elements.neighborhood.value.trim(), sokak: form.elements.street.value.trim(), postaKodu: teslimat.postaKodu,
            });
        }
        const sonuc = await siparisOlustur({
            odemeYontemi: yontem(),
            kart: kartla ? { no: kartNo.value, sahip: form.elements.kart_sahip.value, skt: skt.value, cvv: cvv.value } : {},
            teslimat,
        });
        kartHassasAlanlariniTemizle();
        location.assign(adres(`siparis/${sonuc.siparisId}/tamamlandi`));
    } catch (e) {
        gonderiliyor(false);
        if (kartla) kartHassasAlanlariniTemizle();
        if (e instanceof ApiHatasi && e.alanlar) {
            dogrulayici.hatalariGoster(e.alanlar, e.message);
        } else {
            dogrulayici.genelHata(e instanceof ApiHatasi ? e.message : MESAJLAR.genel);
        }
    }
});

/* ---------- Başlangıç ---------- */

function ozetiCiz(s) {
    $("ozet-kirtasiye").textContent = `${s.kirtasiye.ad} · ${s.adet} ürün`;
    $("ozet-kalemleri").replaceChildren(...s.kalemler.map((k) => {
        const li = document.createElement("li");
        const ad = document.createElement("span");
        ad.textContent = `${k.ad} × ${k.adet}`;
        const tutar = document.createElement("span");
        tutar.textContent = paraYaz(k.araToplam);
        li.append(ad, tutar);
        return li;
    }));
    $("ozet-ara-toplam").textContent = paraYaz(s.araToplam);
    $("ozet-kargo").textContent = s.kargoUcreti === 0 ? "Ücretsiz" : paraYaz(s.kargoUcreti);
    $("ozet-toplam").textContent = paraYaz(s.toplam);
}

(async () => {
    try {
        const [s, p] = await Promise.all([sepet(), profil()]);
        if (s.kalemler.length === 0) {
            $("odeme-durum").replaceChildren(durumKutusu({
                simge: "bi-bag", baslik: "Sepetiniz boş.",
                metin: "Ödeme adımına geçmek için önce sepetinize ürün ekleyin.",
                eylem: { metin: "Alışverişe Başla", href: adres("kirtasiyeler") },
            }));
            return;
        }
        kullanici = p;
        const f = form.elements;
        f.phone.value = p.telefon ? telefonBicimle(p.telefon) : "";
        f.city.value = p.il ?? "";
        f.district.value = p.ilce ?? "";
        f.neighborhood.value = p.mahalle ?? "";
        f.street.value = p.sokak ?? "";
        f.zipcode.value = p.postaKodu ?? "";
        f.kart_sahip.value = `${p.ad ?? ""} ${p.soyad ?? ""}`.trim().toLocaleUpperCase("tr-TR");
        ozetiCiz(s);
        form.hidden = false;
        // Profilde adres eksikse düzenleme açık başlar
        adresDuzenlemeAc(ADRES.some((ad) => !f[ad].value.trim()), { odak: false });
    } catch (e) {
        $("odeme-durum").replaceChildren(durumKutusu({
            simge: "bi-wifi-off", baslik: "Ödeme sayfası yüklenemedi",
            metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel,
            eylem: { metin: "Tekrar Dene", tikla: () => location.reload() },
        }));
    }
})();
