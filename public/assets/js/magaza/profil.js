/**
 * Profilim: iki ayrı form (kişisel bilgiler, teslimat adresi), her biri kendi doğrulaması ve
 * Kaydet düğmesiyle. Başarıda yeşil "Bilgileriniz güncellendi" bildirimi çıkar (FR-05, FR-06).
 */

import { ApiHatasi, MESAJLAR } from "../api.js";
import { toast } from "../ui.js";
import { formDogrulayici, telefonBicimle, telefonNormalize } from "../validate.js";
import { profil, profilGuncelle } from "./veri.js";

const $ = (id) => document.getElementById(id);
const kisisel = $("kisisel-formu");
const adresFormu = $("adres-formu");

const kisiselDogrulayici = formDogrulayici(kisisel, {
    first_name: { kurallar: "required|max:50", etiket: "Ad" },
    last_name:  { kurallar: "required|max:50", etiket: "Soyad" },
    phone:      { kurallar: "required|phone", etiket: "Telefon" },
}, $("kisisel-ozet"));

const adresDogrulayici = formDogrulayici(adresFormu, {
    city:         { kurallar: "required|max:50", etiket: "İl" },
    district:     { kurallar: "required|max:50", etiket: "İlçe" },
    neighborhood: { kurallar: "required|max:100", etiket: "Mahalle" },
    zipcode:      { kurallar: "required|zipcode", etiket: "Posta kodu" },
    street:       { kurallar: "required|max:200", etiket: "Açık adres" },
}, $("adres-ozet"));

const telefon = kisisel.elements.phone;
telefon.addEventListener("input", () => { telefon.value = telefonBicimle(telefon.value); });
const postaKodu = adresFormu.elements.zipcode;
postaKodu.addEventListener("input", () => { postaKodu.value = postaKodu.value.replace(/\D+/g, "").slice(0, 5); });

/** Kaydet akışı: doğrula → düğmeyi kilitle → kaydet → bildirim */
function kaydetBagla(form, dogrulayici, alanlariTopla) {
    const dugme = form.querySelector("button[type=submit]");
    const metin = dugme.querySelector("[data-dugme-metin]");
    const ilk = metin.textContent;
    form.addEventListener("submit", async (olay) => {
        olay.preventDefault();
        if (dugme.disabled || !dogrulayici.dogrula()) return;
        dugme.disabled = true;
        metin.textContent = "Kaydediliyor…";
        try {
            const p = await profilGuncelle(alanlariTopla());
            toast("Bilgileriniz güncellendi.");
            kullaniciAdiniGuncelle(p);
        } catch (e) {
            if (e instanceof ApiHatasi && e.alanlar) {
                dogrulayici.hatalariGoster(e.alanlar, e.message);
            } else {
                dogrulayici.genelHata(e instanceof ApiHatasi ? e.message : MESAJLAR.genel);
            }
        } finally {
            dugme.disabled = false;
            metin.textContent = ilk;
        }
    });
}

function kullaniciAdiniGuncelle(p) {
    const el = document.querySelector(".ana-menu__kullanici");
    if (el) {
        el.lastChild.textContent = `${p.ad} ${p.soyad}`;
    }
}

kaydetBagla(kisisel, kisiselDogrulayici, () => ({
    ad: kisisel.elements.first_name.value,
    soyad: kisisel.elements.last_name.value,
    telefon: telefonNormalize(telefon.value) ?? telefon.value,
}));

kaydetBagla(adresFormu, adresDogrulayici, () => ({
    il: adresFormu.elements.city.value,
    ilce: adresFormu.elements.district.value,
    mahalle: adresFormu.elements.neighborhood.value,
    postaKodu: postaKodu.value,
    sokak: adresFormu.elements.street.value,
}));

(async () => {
    const p = await profil();
    kisisel.elements.first_name.value = p.ad ?? "";
    kisisel.elements.last_name.value = p.soyad ?? "";
    telefon.value = p.telefon ? telefonBicimle(p.telefon) : "";
    adresFormu.elements.city.value = p.il ?? "";
    adresFormu.elements.district.value = p.ilce ?? "";
    adresFormu.elements.neighborhood.value = p.mahalle ?? "";
    postaKodu.value = p.postaKodu ?? "";
    adresFormu.elements.street.value = p.sokak ?? "";
})();
