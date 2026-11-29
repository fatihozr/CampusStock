/**
 * Tüm sunucu çağrılarının geçtiği tek fonksiyon.
 *
 * - JSON gönderir ve çözer; 204'te null döner.
 * - POST/PUT/DELETE isteklerine <meta name="csrf"> içindeki belirteci X-CSRF-Token başlığıyla ekler.
 * - Hata kodlarını UI dokümanı Bölüm 9'daki Türkçe mesajlara çevirir ve bildirim gösterir.
 * - Başarısız her istekte ApiHatasi fırlatır; sayfa betiği özel durumları (409, 422) kendisi ele alır.
 *
 * Kullanım:
 *   const liste = await api("/api/universities");
 *   await api("/api/cart/items", { metot: "POST", govde: { urunId: 12, kirtasiyeId: 3, adet: 1 }, sessiz: [409] });
 */

import { toast, sonrakiSayfadaGoster } from "./ui.js";

export const MESAJLAR = Object.freeze({
    oturum: "Oturumunuzun süresi doldu. Lütfen tekrar giriş yapın.",
    baglanti: "Bağlantı kurulamadı. Lütfen tekrar deneyin.",
    genel: "Beklenmeyen bir hata oluştu. Lütfen daha sonra tekrar deneyin.",
    yetki: "Bu işlem için yetkiniz yok.",
    bulunamadi: "Aradığınız kayıt bulunamadı.",
    cokIstek: "Çok fazla deneme yaptınız. Lütfen biraz bekleyip tekrar deneyin.",
});

const ZAMAN_ASIMI = 15000; // ms; yanıt gelmezse bağlantı hatası sayılır

export class ApiHatasi extends Error {
    /**
     * @param {number} durum HTTP kodu; bağlantı hatasında 0
     * @param {string} mesaj kullanıcıya gösterilebilecek Türkçe metin
     * @param {object} veri sunucunun gönderdiği gövde ({hata, alanlar, kod ...})
     */
    constructor(durum, mesaj, veri = {}) {
        super(mesaj);
        this.name = "ApiHatasi";
        this.durum = durum;
        this.veri = veri;
        this.alanlar = veri.alanlar ?? null;
        this.kod = veri.kod ?? null;
    }
}

function csrfBelirteci() {
    return document.querySelector('meta[name="csrf"]')?.content ?? "";
}

/** Girişten sonra dönülecek yerel yol; yalnızca "/" ile başlayıp "//" ile başlamayanlar (açık yönlendirme önlemi) */
function donusYolu() {
    const yol = location.pathname + location.search;
    return yol.startsWith("/") && !yol.startsWith("//") ? yol : "/";
}

/**
 * @param {string} yol "/api/..." biçiminde yerel yol
 * @param {object} [secenekler]
 * @param {"GET"|"POST"|"PUT"|"DELETE"} [secenekler.metot]
 * @param {object} [secenekler.govde] JSON olarak gönderilir
 * @param {boolean|number[]} [secenekler.sessiz] true: hiç bildirim gösterme; [409, 422]: bu kodlarda gösterme
 * @param {boolean} [secenekler.oturumYonlendir] 401'de giriş sayfasına git (giriş formunun kendisinde false)
 * @param {boolean} [secenekler.tekrarDene] bağlantı hatasında "Tekrar Dene" sun; varsayılan yalnızca GET
 *        (sipariş gibi bir POST'u kendiliğinden tekrarlamak çift kayıt açabilir)
 * @returns {Promise<any>}
 */
export async function api(yol, secenekler = {}) {
    const {
        metot = "GET",
        govde,
        sessiz = false,
        oturumYonlendir = true,
        tekrarDene = metot === "GET",
    } = secenekler;

    const bildir = (durum, mesaj, eylem) => {
        const sus = sessiz === true || (Array.isArray(sessiz) && sessiz.includes(durum));
        if (!sus) {
            toast(mesaj, { tur: "hata", eylem });
        }
    };

    const basliklar = { Accept: "application/json" };
    if (govde !== undefined) {
        basliklar["Content-Type"] = "application/json";
    }
    if (metot !== "GET") {
        basliklar["X-CSRF-Token"] = csrfBelirteci();
    }

    let yanit;
    try {
        yanit = await fetch(yol, {
            method: metot,
            headers: basliklar,
            body: govde !== undefined ? JSON.stringify(govde) : undefined,
            credentials: "same-origin",
            signal: typeof AbortSignal.timeout === "function" ? AbortSignal.timeout(ZAMAN_ASIMI) : undefined,
        });
    } catch {
        // Ağ yok, sunucu kapalı veya zaman aşımı
        if (!tekrarDene) {
            bildir(0, MESAJLAR.baglanti);
            throw new ApiHatasi(0, MESAJLAR.baglanti);
        }
        // Kullanıcı "Tekrar Dene"ye basarsa aynı istek yeniden gönderilir ve çağıran taraf
        // sonucu bekleyen aynı Promise'ten alır; bildirimi kapatırsa hata fırlatılır.
        return new Promise((coz, reddet) => {
            let tekrarlandi = false;
            const bildirim = toast(MESAJLAR.baglanti, {
                tur: "hata",
                eylem: {
                    metin: "Tekrar Dene",
                    tikla: () => {
                        tekrarlandi = true;
                        api(yol, secenekler).then(coz, reddet);
                    },
                },
            });
            bildirim?.eleman.addEventListener("kapandi", () => {
                // Tekrar Dene de bildirimi kapatır; o durumda sonucu yeni istek belirler
                setTimeout(() => {
                    if (!tekrarlandi) {
                        reddet(new ApiHatasi(0, MESAJLAR.baglanti));
                    }
                }, 0);
            }, { once: true });
            if (!bildirim) {
                reddet(new ApiHatasi(0, MESAJLAR.baglanti));
            }
        });
    }

    if (yanit.status === 204) {
        return null;
    }

    let veri = {};
    try {
        veri = await yanit.json();
    } catch {
        // JSON olmayan yanıt (ör. sunucu önünde bir vekil hatası) beklenmeyen hata sayılır
        if (yanit.ok) {
            bildir(500, MESAJLAR.genel);
            throw new ApiHatasi(500, MESAJLAR.genel);
        }
    }

    if (yanit.ok) {
        return veri;
    }

    const durum = yanit.status;
    const sunucuMesaji = typeof veri?.hata === "string" && veri.hata !== "" ? veri.hata : null;

    if (durum === 401 && oturumYonlendir) {
        sonrakiSayfadaGoster(MESAJLAR.oturum, "hata");
        location.assign("/giris?donus=" + encodeURIComponent(donusYolu()));
        // Sayfa değişirken çağıranın akışı durur
        return new Promise(() => {});
    }

    let mesaj;
    if (durum >= 500) {
        mesaj = MESAJLAR.genel; // sunucu ayrıntısı hiçbir zaman gösterilmez
    } else if (durum === 429) {
        mesaj = sunucuMesaji ?? MESAJLAR.cokIstek;
    } else if (durum === 403) {
        mesaj = sunucuMesaji ?? MESAJLAR.yetki;
    } else if (durum === 404) {
        mesaj = sunucuMesaji ?? MESAJLAR.bulunamadi;
    } else {
        mesaj = sunucuMesaji ?? MESAJLAR.genel;
    }

    // 422 alan hataları formdaki alanların altına yazılır (validate.js); ayrıca bildirim gösterilmez
    const alanHatasi = durum === 422 && veri?.alanlar && typeof veri.alanlar === "object";
    if (!alanHatasi) {
        bildir(durum, mesaj);
    }

    throw new ApiHatasi(durum, mesaj, veri ?? {});
}
