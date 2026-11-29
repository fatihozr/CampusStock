/**
 * Ortak arayüz parçaları: bildirim (toast), onay penceresi (modal),
 * iskelet kartlar ve para/tarih biçimleyicileri.
 *
 * Tüm metinler textContent ile yazılır; kullanıcı verisi asla innerHTML'e girmez (XSS).
 * Sayfa betikleri bu dosyayı göreli yolla ("../ui.js") içe aktarır; aynı adres tek modül örneği demektir.
 */

const BASARI_SURESI = 4000; // ms; hata bildirimleri kullanıcı kapatana kadar kalır
const EN_FAZLA_BILDIRIM = 3;
const BEKLEYEN_ANAHTAR = "bekleyenMesaj";

/* ---------- Bildirim (toast) ---------- */

/**
 * Sayfanın altında bildirim gösterir. Kapsayıcı aria-live="polite" olduğu için
 * ekran okuyucu metni kullanıcının işini kesmeden okur (WCAG 4.1.3).
 *
 * @param {string} mesaj
 * @param {{tur?: "basari"|"hata"|"bilgi", eylem?: {metin: string, href?: string, tikla?: Function}}} [secenekler]
 * @returns {{kapat: Function, eleman: HTMLElement} | null}
 */
export function toast(mesaj, { tur = "basari", eylem = null } = {}) {
    const alan = document.getElementById("toast-alani");
    if (!alan) {
        return null;
    }

    const kutu = document.createElement("div");
    kutu.className = `bildirim bildirim--${tur}`;

    const metin = document.createElement("p");
    metin.className = "bildirim__metin";
    metin.textContent = mesaj;
    kutu.append(metin);

    let zamanlayici = null;
    const kapat = () => {
        clearTimeout(zamanlayici);
        kutu.remove();
        kutu.dispatchEvent(new CustomEvent("kapandi"));
    };

    if (eylem) {
        const eylemEl = document.createElement(eylem.href ? "a" : "button");
        eylemEl.className = "bildirim__eylem";
        eylemEl.textContent = eylem.metin;
        if (eylem.href) {
            eylemEl.href = eylem.href;
        } else {
            eylemEl.type = "button";
            eylemEl.addEventListener("click", () => {
                kapat();
                eylem.tikla?.();
            });
        }
        kutu.append(eylemEl);
    }

    const kapatDugmesi = document.createElement("button");
    kapatDugmesi.type = "button";
    kapatDugmesi.className = "bildirim__kapat";
    kapatDugmesi.setAttribute("aria-label", "Bildirimi kapat");
    kapatDugmesi.textContent = "×";
    kapatDugmesi.addEventListener("click", kapat);
    kutu.append(kapatDugmesi);

    // Başarı ve bilgi kendiliğinden kapanır; fare üstündeyken veya odak içerdeyken bekler (WCAG 2.2.1)
    if (tur !== "hata") {
        const baslat = () => {
            clearTimeout(zamanlayici);
            zamanlayici = setTimeout(kapat, BASARI_SURESI);
        };
        const durdur = () => clearTimeout(zamanlayici);
        kutu.addEventListener("mouseenter", durdur);
        kutu.addEventListener("focusin", durdur);
        kutu.addEventListener("mouseleave", baslat);
        kutu.addEventListener("focusout", baslat);
        baslat();
    }

    // Aynı metin zaten görünüyorsa eskisi kaldırılır; ekranda en fazla 3 bildirim kalır
    for (const eski of alan.querySelectorAll(".bildirim")) {
        if (eski.querySelector(".bildirim__metin")?.textContent === mesaj) {
            eski.querySelector(".bildirim__kapat")?.click();
        }
    }
    while (alan.querySelectorAll(".bildirim").length >= EN_FAZLA_BILDIRIM) {
        alan.querySelector(".bildirim .bildirim__kapat")?.click();
    }

    alan.append(kutu);
    return { kapat, eleman: kutu };
}

/**
 * Yönlendirmeden sonra gösterilecek mesajı saklar ("Hesabınız oluşturuldu" gibi).
 * sessionStorage kapalıysa mesaj sessizce düşer; sayfa yine çalışır.
 */
export function sonrakiSayfadaGoster(mesaj, tur = "basari") {
    try {
        sessionStorage.setItem(BEKLEYEN_ANAHTAR, JSON.stringify({ mesaj, tur }));
    } catch {
        // gizli pencere veya engellenmiş depolama
    }
}

/** Saklanmış mesaj varsa gösterir ve siler. main.js her sayfa açılışında çağırır. */
export function bekleyenMesajiGoster() {
    let kayit = null;
    try {
        kayit = JSON.parse(sessionStorage.getItem(BEKLEYEN_ANAHTAR) ?? "null");
        sessionStorage.removeItem(BEKLEYEN_ANAHTAR);
    } catch {
        return;
    }
    if (kayit && typeof kayit.mesaj === "string") {
        toast(kayit.mesaj, { tur: kayit.tur === "hata" ? "hata" : kayit.tur === "bilgi" ? "bilgi" : "basari" });
    }
}

/* ---------- Pencere (modal) ---------- */

let pencereSayaci = 0;

/** Pencere düğme türü → Bootstrap sınıfı; yıkıcı işlem kırmızı çerçeveli, dolu değil */
const DUGME_SINIFI = { birincil: "btn-primary", ikincil: "btn-outline-secondary", yikici: "btn-outline-danger" };

/**
 * Yerleşik <dialog> ile pencere açar. showModal() sayfanın geri kalanını etkisizleştirir,
 * böylece Tab odağı pencereden çıkamaz; Esc pencereyi kapatır; kapanınca odak açan öğeye döner.
 *
 * İçerikte form alanları varsa gonderimOncesi verilir: "iptal" dışındaki düğmeye basılınca çağrılır,
 * true dönerse pencere kapanır; false dönerse (ör. doğrulama hatası) açık kalır. Çalışırken düğmeler kilitlenir.
 *
 * @param {{baslik: string, icerik?: string|Node, dugmeler: Array<{metin: string, deger: string, tur?: string}>,
 *          ilkOdak?: string, odakOgesi?: HTMLElement, gonderimOncesi?: (deger: string) => Promise<boolean>|boolean}} secenekler
 * @returns {Promise<string>} basılan düğmenin değeri; Esc veya dışarı tıklama "" döner
 */
export function modalAc({ baslik, icerik = "", dugmeler, ilkOdak, odakOgesi = null, gonderimOncesi = null }) {
    return new Promise((coz) => {
        const acan = document.activeElement;
        const no = ++pencereSayaci;

        const pencere = document.createElement("dialog");
        pencere.className = "pencere";
        pencere.setAttribute("aria-labelledby", `modal-baslik-${no}`);

        const govde = document.createElement("form");
        govde.method = "dialog"; // düğmenin value'su dialog.returnValue olur
        govde.noValidate = true; // doğrulama mesajları tarayıcı balonu yerine alanların altında gösterilir
        govde.className = "pencere__govde";

        const h2 = document.createElement("h2");
        h2.id = `modal-baslik-${no}`;
        h2.className = "pencere__baslik";
        h2.textContent = baslik;
        govde.append(h2);

        if (typeof icerik === "string") {
            if (icerik !== "") {
                const p = document.createElement("p");
                p.id = `modal-aciklama-${no}`;
                p.textContent = icerik;
                pencere.setAttribute("aria-describedby", p.id);
                govde.append(p);
            }
        } else {
            govde.append(icerik);
        }

        const eylemler = document.createElement("div");
        eylemler.className = "pencere__eylemler";
        for (const d of dugmeler) {
            const dugme = document.createElement("button");
            dugme.className = `btn ${DUGME_SINIFI[d.tur ?? "ikincil"]}`;
            dugme.value = d.deger;
            dugme.textContent = d.metin;
            eylemler.append(dugme);
        }
        govde.append(eylemler);
        pencere.append(govde);

        if (gonderimOncesi) {
            govde.addEventListener("submit", async (olay) => {
                const deger = olay.submitter?.value ?? "";
                if (deger === "" || deger === "iptal") {
                    return; // vazgeçmek her zaman kapatır
                }
                olay.preventDefault();
                const tumu = eylemler.querySelectorAll("button");
                tumu.forEach((b) => { b.disabled = true; });
                let tamam = false;
                try {
                    tamam = await gonderimOncesi(deger);
                } finally {
                    tumu.forEach((b) => { b.disabled = false; });
                }
                if (tamam) {
                    pencere.close(deger);
                }
            });
        }

        // Karartılmış alana tıklamak vazgeçmek demektir (pencerenin kendi dolgusu 0, içerik formda)
        pencere.addEventListener("click", (olay) => {
            if (olay.target === pencere) {
                pencere.close("");
            }
        });

        pencere.addEventListener("close", () => {
            document.documentElement.classList.remove("modal-acik");
            pencere.remove();
            if (acan instanceof HTMLElement && acan.isConnected) {
                acan.focus();
            }
            coz(pencere.returnValue);
        });

        document.body.append(pencere);
        document.documentElement.classList.add("modal-acik");
        pencere.returnValue = "";
        pencere.showModal();

        const odak = odakOgesi ?? (ilkOdak ? eylemler.querySelector(`[value="${CSS.escape(ilkOdak)}"]`) : null);
        (odak ?? eylemler.querySelector("button"))?.focus();
    });
}

/**
 * Evet/Hayır onayı. Yıkıcı işlemlerde odak "Vazgeç"te başlar; yanlışlıkla Enter'a basmak bir şey silmez.
 *
 * @returns {Promise<boolean>}
 */
export async function onayIste({ baslik, mesaj, onay = "Onayla", iptal = "Vazgeç", yikici = false }) {
    const sonuc = await modalAc({
        baslik,
        icerik: mesaj,
        dugmeler: [
            { metin: iptal, deger: "iptal", tur: "ikincil" },
            { metin: onay, deger: "onay", tur: yikici ? "yikici" : "birincil" },
        ],
        ilkOdak: yikici ? "iptal" : "onay",
    });
    return sonuc === "onay";
}

/* ---------- İskelet kartlar ---------- */

/** Veri gelene kadar kapsayıcıya gri yer tutucu kartlar koyar; ekran okuyucuya "Yükleniyor" der. */
export function iskeletGoster(kapsayici, adet = 4) {
    kapsayici.setAttribute("aria-busy", "true");
    const parcalar = [];

    const durum = document.createElement("p");
    durum.className = "gorsel-gizli";
    durum.dataset.iskelet = "";
    durum.textContent = "Yükleniyor…";
    parcalar.push(durum);

    for (let i = 0; i < adet; i++) {
        const kart = document.createElement("div");
        kart.className = "iskelet-kart";
        kart.dataset.iskelet = "";
        kart.setAttribute("aria-hidden", "true");
        for (const sinif of ["iskelet--gorsel", "iskelet--satir", "iskelet--satir iskelet--kisa"]) {
            const blok = document.createElement("div");
            blok.className = `iskelet ${sinif}`;
            kart.append(blok);
        }
        parcalar.push(kart);
    }
    kapsayici.replaceChildren(...parcalar);
}

export function iskeletKaldir(kapsayici) {
    kapsayici.querySelectorAll("[data-iskelet]").forEach((el) => el.remove());
    kapsayici.removeAttribute("aria-busy");
}

/* ---------- Biçimleyiciler (tr-TR) ---------- */

const sayiBicimi = new Intl.NumberFormat("tr-TR", { minimumFractionDigits: 2, maximumFractionDigits: 2 });

/** paraYaz(1249.9) → "1.249,90 ₺" (sembolle sayı arasında bölünmeyen boşluk) */
export function paraYaz(deger) {
    const sayi = Number(deger);
    return Number.isFinite(sayi) ? `${sayiBicimi.format(sayi)} ₺` : "";
}

const tarihSaatBicimi = new Intl.DateTimeFormat("tr-TR", {
    day: "2-digit", month: "2-digit", year: "numeric",
    hour: "2-digit", minute: "2-digit",
    timeZone: "Europe/Istanbul",
});
const tarihBicimi = new Intl.DateTimeFormat("tr-TR", {
    day: "2-digit", month: "2-digit", year: "numeric",
    timeZone: "Europe/Istanbul",
});

/**
 * tarihYaz("2026-11-05T11:30:00Z") → "05.11.2026 14:30"
 * tarihYaz("2026-11-05")           → "05.11.2026" (yalnızca tarih olan sütunlar, örn. tahmini teslim)
 * Geçersiz değerde boş metin döner.
 */
export function tarihYaz(deger) {
    if (deger === null || deger === undefined || deger === "") {
        return "";
    }
    const yalnizTarih = typeof deger === "string" && /^\d{4}-\d{2}-\d{2}$/.test(deger);
    // "2026-11-05" UTC gece yarısı sayılır; İstanbul'da aynı gün olsun diye öğlene sabitlenir
    const tarih = new Date(yalnizTarih ? `${deger}T12:00:00Z` : deger);
    if (Number.isNaN(tarih.getTime())) {
        return "";
    }
    return (yalnizTarih ? tarihBicimi : tarihSaatBicimi).format(tarih).replace(",", "");
}
