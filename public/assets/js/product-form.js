/**
 * Ürün ekleme/düzenleme formu: gönderimden önce tarayıcıda doğrulama ve görsel boyutu/türü denetimi.
 * Asıl denetim sunucudadır (ProductCatalogService); form burada geçse de sunucu reddedebilir.
 */

import { formDogrulayici } from "./validate.js";

const form = document.getElementById("product-form");
const ozet = document.getElementById("product-form-summary");

const tanimlar = {
    name: { kurallar: "required|max:150", etiket: "Ürün adı" },
    category_id: { kurallar: "required|int", etiket: "Kategori" },
    description: { kurallar: "max:1000", etiket: "Açıklama" },
    price: { kurallar: "required|price", etiket: "Satış fiyatı" },
    quantity: { kurallar: "required|count", etiket: "Açılış stoğu" },
};

// Fiyat ve stok alanları yalnızca KAdmin'in yeni ürün formunda vardır.
const varOlanlar = Object.fromEntries(
    Object.entries(tanimlar).filter(([ad]) => form.elements[ad]),
);
const dogrulayici = formDogrulayici(form, varOlanlar, ozet);

const gorsel = form.elements.image;
const gorselHata = document.getElementById("image-hata");

function gorselDenetle() {
    const dosya = gorsel.files[0];
    let mesaj = "";
    if (dosya && !["image/jpeg", "image/png", "image/webp"].includes(dosya.type)) {
        mesaj = "Görsel JPEG, PNG veya WebP biçiminde olmalıdır.";
    } else if (dosya && dosya.size > Number(form.dataset.maxImageBytes)) {
        mesaj = "Görsel en fazla 2 MB olabilir.";
    }
    gorsel.classList.toggle("is-invalid", mesaj !== "");
    gorselHata.textContent = mesaj;
    return mesaj === "";
}

gorsel.addEventListener("change", gorselDenetle);

form.addEventListener("submit", (olay) => {
    const alanlarGecerli = dogrulayici.dogrula();
    const gorselGecerli = gorselDenetle();
    if (!alanlarGecerli || !gorselGecerli) {
        olay.preventDefault();
    }
});
