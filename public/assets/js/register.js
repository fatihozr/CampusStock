/**
 * Kayıt sayfası (FR-01): üniversite listesini yükler, alanları doğrular ve formu
 * POST /api/v1/auth/register ucuna gönderir. Başarılı olunca giriş sayfasına geçer;
 * "Hesabınız oluşturuldu" mesajını giriş sayfası gösterir.
 */

import { api, adres, ApiHatasi, MESAJLAR } from "./api.js";
import { formDogrulayici, telefonBicimle } from "./validate.js";

const form = document.getElementById("kayit-formu");
const ozet = document.getElementById("form-ozet");
const gonder = document.getElementById("kayit-gonder");
const universite = document.getElementById("university_id");
const universiteTekrar = document.getElementById("universite-tekrar");

const dogrulayici = formDogrulayici(form, {
    first_name:            { kurallar: "required|max:50", etiket: "Ad" },
    last_name:             { kurallar: "required|max:50", etiket: "Soyad" },
    email:                 { kurallar: "required|email|max:254", etiket: "E-posta" },
    phone:                 { kurallar: "required|phone", etiket: "Telefon" },
    university_id:         { kurallar: "required|int", etiket: "Üniversite" },
    password:              { kurallar: "required|password|min:8|max:72", etiket: "Parola" },
    password_confirmation: { kurallar: "required|same:password", etiket: "Parola tekrarı" },
    city:                  { kurallar: "required|max:50", etiket: "İl" },
    district:              { kurallar: "required|max:50", etiket: "İlçe" },
    neighborhood:          { kurallar: "required|max:100", etiket: "Mahalle" },
    zipcode:               { kurallar: "required|zipcode", etiket: "Posta kodu" },
    street:                { kurallar: "required|max:200", etiket: "Açık adres" },
    privacy_consent:       { kurallar: "required", etiket: "Aydınlatma metni onayı" },
}, ozet);

/* ---------- Üniversite listesi (GET /api/v1/universities) ---------- */

function secenek(deger, metin) {
    const o = document.createElement("option");
    o.value = deger;
    o.textContent = metin; // sunucudan gelen ad textContent ile yazılır (XSS)
    return o;
}

async function universiteleriYukle() {
    const hata = document.getElementById("university_id-hata");
    universite.disabled = true;
    universiteTekrar.hidden = true;
    hata.hidden = true;
    universite.replaceChildren(secenek("", "Üniversiteler yükleniyor…"));

    try {
        const yanit = await api("api/v1/universities");
        const liste = Array.isArray(yanit?.data) ? yanit.data : [];
        universite.replaceChildren(
            secenek("", liste.length ? "Üniversitenizi seçin" : "Kayıtlı üniversite bulunamadı"),
            ...liste.map((u) => secenek(String(u.id), u.city ? `${u.name} (${u.city})` : u.name)),
        );
        universite.disabled = liste.length === 0;
    } catch (e) {
        // Liste etkin kalır: gönderimde odak bu alana gidebilsin (devre dışı alan odak alamaz)
        universite.replaceChildren(secenek("", "Üniversiteler yüklenemedi"));
        universite.disabled = false;
        hata.textContent = e instanceof ApiHatasi && e.durum === 0
            ? MESAJLAR.baglanti
            : "Üniversite listesi şu anda alınamıyor. Lütfen tekrar deneyin.";
        hata.hidden = false;
        universiteTekrar.hidden = false;
    }
}

universiteTekrar.addEventListener("click", universiteleriYukle);

/* ---------- Alan yardımcıları ---------- */

// Telefon yazılırken "05XX XXX XX XX" biçimine girer
const telefon = form.elements.phone;
telefon.addEventListener("input", () => {
    const sondaMi = telefon.selectionStart === telefon.value.length;
    telefon.value = telefonBicimle(telefon.value);
    if (sondaMi) {
        telefon.setSelectionRange(telefon.value.length, telefon.value.length);
    }
});

// Posta kodu yalnızca rakam
const postaKodu = form.elements.zipcode;
postaKodu.addEventListener("input", () => {
    postaKodu.value = postaKodu.value.replace(/\D+/g, "").slice(0, 5);
});

// Parola göster/gizle: düğme durumunu hem görsel hem ekran okuyucu için bildirir
for (const dugme of document.querySelectorAll("[data-parola-goster]")) {
    const alan = document.getElementById(dugme.dataset.parolaGoster);
    const simge = dugme.querySelector("i");
    dugme.addEventListener("click", () => {
        const gorunur = alan.type === "password";
        alan.type = gorunur ? "text" : "password";
        dugme.setAttribute("aria-pressed", String(gorunur));
        dugme.setAttribute("aria-label", gorunur ? "Parolayı gizle" : "Parolayı göster");
        simge.className = gorunur ? "icon icon-eye-slash" : "icon icon-eye";
    });
}

// Parola değişince tekrar alanı daha önce doldurulduysa yeniden denetlenir
form.elements.password.addEventListener("change", () => {
    const tekrar = form.elements.password_confirmation;
    if (tekrar.value !== "") {
        tekrar.dispatchEvent(new Event("blur"));
    }
});

/* ---------- Gönderim ---------- */

const dugmeMetni = gonder.querySelector("[data-dugme-metin]");

function gonderiliyor(durum) {
    gonder.disabled = durum; // çift tıklamada ikinci istek gitmez
    gonder.setAttribute("aria-busy", String(durum));
    dugmeMetni.textContent = durum ? "Hesap oluşturuluyor…" : "Hesap Oluştur";
}

form.addEventListener("submit", async (olay) => {
    olay.preventDefault();
    if (gonder.disabled || !dogrulayici.dogrula()) {
        return;
    }

    const veri = Object.fromEntries(new FormData(form));
    veri.university_id = Number(veri.university_id);

    gonderiliyor(true);
    try {
        await api("api/v1/auth/register", { metot: "POST", govde: veri });
        location.assign(adres("login"));
    } catch (e) {
        gonderiliyor(false);
        if (e instanceof ApiHatasi && e.alanlar) {
            dogrulayici.hatalariGoster(e.alanlar, e.message);   // 422 ve 409: ilgili alanın altına
        } else {
            dogrulayici.genelHata(e instanceof ApiHatasi ? e.message : MESAJLAR.genel);
        }
    }
});

universiteleriYukle();
