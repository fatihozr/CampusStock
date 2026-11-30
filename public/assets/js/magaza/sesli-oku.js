/**
 * Sesli Oku (UI 11.2): sayfadaki data-sesli işaretli öğeleri tarayıcının kendi Türkçe sesiyle okur.
 *
 * - Web Speech API (speechSynthesis) kullanılır; metin sunucuya veya dış servise gitmez.
 * - Okunacak metin öğenin data-sesli-metin değeri ya da görünen metnidir
 *   (fiyat "24,90 Türk lirası" gibi okunabilir biçimde verilir).
 * - Okunan bölüm vurgulanır; düğme okurken "Durdur" olur.
 * - Hız 0,75× / 1× / 1,25×; seçim tarayıcıda hatırlanır.
 * - Tarayıcı desteklemiyorsa veya Türkçe ses yoksa denetimler gizli kalır.
 */

const HIZ_ANAHTARI = "campusstock.okumaHizi";

function hizOku() {
    try {
        return Number(localStorage.getItem(HIZ_ANAHTARI)) || 1;
    } catch {
        return 1;
    }
}

function hizYaz(hiz) {
    try {
        localStorage.setItem(HIZ_ANAHTARI, String(hiz));
    } catch {
        // depolama kapalıysa yalnızca bu sayfada geçerli olur
    }
}

/**
 * @param {HTMLElement} kapsam okunacak öğelerin arandığı bölüm
 * @param {HTMLElement} denetim partials/sesli-oku.php kutusu
 */
export function sesliOkuKur(kapsam, denetim) {
    if (!denetim || !("speechSynthesis" in window) || typeof SpeechSynthesisUtterance === "undefined") {
        return;
    }
    const dugme = denetim.querySelector("[data-sesli-dugme]");
    const metin = denetim.querySelector("[data-dugme-metin]");
    const hizSecimi = denetim.querySelector("[data-sesli-hiz]");
    hizSecimi.value = String(hizOku());

    const trSes = () => speechSynthesis.getVoices().find((v) => v.lang?.toLowerCase().startsWith("tr"));

    function sesleriDenetle() {
        denetim.hidden = !trSes();
    }
    sesleriDenetle();
    speechSynthesis.addEventListener?.("voiceschanged", sesleriDenetle);

    let okunanlar = [];

    function bitir() {
        okunanlar.forEach((el) => el.classList.remove("okunuyor"));
        okunanlar = [];
        dugme.setAttribute("aria-pressed", "false");
        metin.textContent = "Sesli Oku";
    }

    function oku() {
        const ogeler = [...kapsam.querySelectorAll("[data-sesli]")].filter((el) => !el.closest("[hidden]"));
        if (ogeler.length === 0) {
            return;
        }
        speechSynthesis.cancel();
        okunanlar = ogeler;
        const ses = trSes();
        ogeler.forEach((el, i) => {
            const k = new SpeechSynthesisUtterance(el.dataset.sesliMetin || el.textContent.trim());
            k.lang = "tr-TR";
            k.voice = ses ?? null;
            k.rate = Number(hizSecimi.value) || 1;
            k.onstart = () => el.classList.add("okunuyor");
            k.onend = () => {
                el.classList.remove("okunuyor");
                if (i === ogeler.length - 1) bitir();
            };
            k.onerror = bitir;
            speechSynthesis.speak(k);
        });
        dugme.setAttribute("aria-pressed", "true");
        metin.textContent = "Durdur";
    }

    dugme.addEventListener("click", () => {
        if (dugme.getAttribute("aria-pressed") === "true") {
            speechSynthesis.cancel();
            bitir();
        } else {
            oku();
        }
    });

    hizSecimi.addEventListener("change", () => hizYaz(hizSecimi.value));

    // Sayfadan ayrılınca okuma durur
    window.addEventListener("pagehide", () => speechSynthesis.cancel());
}
