/**
 * Kırtasiye başvuru formu: tarayıcıda erken doğrulama. Kurallar sunucudaki
 * StoreApplicationService ile aynıdır; asıl kontrol sunucudadır.
 */

import { formDogrulayici } from "./validate.js";

const form = document.getElementById("store-application-form");
const ozet = document.getElementById("store-application-summary");

// Bekleyen başvurusu olan öğrenciye form gösterilmez.
if (form && ozet) {
    const dogrulayici = formDogrulayici(form, {
        store_name: { kurallar: "required|max:150", etiket: "Kırtasiye adı" },
        address: { kurallar: "required|max:255", etiket: "Adres" },
        phone: { kurallar: "required|max:30", etiket: "Telefon" },
        tax_number: { kurallar: "required|taxno", etiket: "Vergi no" },
        opens_at: { kurallar: "time", etiket: "Açılış saati" },
        closes_at: { kurallar: "time", etiket: "Kapanış saati" },
    }, ozet);

    form.addEventListener("submit", (olay) => {
        if (!dogrulayici.dogrula()) {
            olay.preventDefault();
            return;
        }
        const acilis = form.elements.opens_at.value;
        const kapanis = form.elements.closes_at.value;
        if (acilis && kapanis && kapanis <= acilis) {
            olay.preventDefault();
            dogrulayici.hatalariGoster({ closes_at: "Kapanış saati açılış saatinden sonra olmalıdır." });
        }
    });
}
