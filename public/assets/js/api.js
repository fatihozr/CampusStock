/**
 * Sunucu çağrılarının geçtiği tek fonksiyon.
 *
 * - JSON gönderir ve çözer; yanıt biçimi BaseApiController ile aynıdır: {success, message, data, errors}.
 * - GET dışındaki isteklere <meta name="csrf-token"> değerini X-CSRF-Token başlığıyla ekler.
 * - Hata kodlarını UI dokümanı Bölüm 9'daki Türkçe mesajlara çevirir ve ApiHatasi fırlatır;
 *   mesajı nerede göstereceğine (alan altı, özet, bildirim) sayfa betiği karar verir.
 *
 * Kullanım:
 *   const yanit = await api("api/v1/universities");          // yanit.data
 *   await api("api/v1/auth/register", { metot: "POST", govde: {...} });
 */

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
     * @param {Record<string, string>|null} alanlar alan adı => hata mesajı (422, 409)
     */
    constructor(durum, mesaj, alanlar = null) {
        super(mesaj);
        this.name = "ApiHatasi";
        this.durum = durum;
        this.alanlar = alanlar && typeof alanlar === "object" && !Array.isArray(alanlar) ? alanlar : null;
    }
}

/** Uygulamanın kök adresi; alt klasörde çalışırken de doğru adres üretilir. */
export function adres(yol) {
    const taban = document.querySelector('meta[name="app-base"]')?.content || "/";
    return new URL(String(yol).replace(/^\/+/, ""), new URL(taban, location.href)).href;
}

/**
 * @param {string} yol "api/v1/..." biçiminde, kök adrese göre
 * @param {{metot?: "GET"|"POST"|"PUT"|"DELETE", govde?: object, oturumYonlendir?: boolean}} [secenekler]
 * @returns {Promise<{success: boolean, message: string, data: any}|null>} 204'te null
 */
export async function api(yol, { metot = "GET", govde, oturumYonlendir = true } = {}) {
    const basliklar = { Accept: "application/json" };
    if (govde !== undefined) {
        basliklar["Content-Type"] = "application/json";
    }
    if (metot !== "GET") {
        basliklar["X-CSRF-Token"] = document.querySelector('meta[name="csrf-token"]')?.content ?? "";
    }

    let yanit;
    try {
        yanit = await fetch(adres(yol), {
            method: metot,
            headers: basliklar,
            body: govde !== undefined ? JSON.stringify(govde) : undefined,
            credentials: "same-origin",
            signal: typeof AbortSignal.timeout === "function" ? AbortSignal.timeout(ZAMAN_ASIMI) : undefined,
        });
    } catch {
        throw new ApiHatasi(0, MESAJLAR.baglanti); // ağ yok, sunucu kapalı veya zaman aşımı
    }

    if (yanit.status === 204) {
        return null;
    }

    let veri = null;
    try {
        veri = await yanit.json();
    } catch {
        // JSON olmayan yanıt (ör. sunucu önündeki vekilin hata sayfası)
    }

    if (yanit.ok && veri !== null) {
        return veri;
    }

    const durum = yanit.ok ? 500 : yanit.status;
    const sunucuMesaji = typeof veri?.message === "string" && veri.message !== "" ? veri.message : null;

    if (durum === 401 && oturumYonlendir) {
        location.assign(adres("login"));
        return new Promise(() => {}); // sayfa değişirken çağıranın akışı durur
    }

    let mesaj;
    if (durum >= 500) {
        mesaj = MESAJLAR.genel; // sunucu ayrıntısı hiçbir zaman gösterilmez
    } else if (durum === 401) {
        mesaj = sunucuMesaji ?? MESAJLAR.oturum;
    } else if (durum === 403) {
        mesaj = sunucuMesaji ?? MESAJLAR.yetki;
    } else if (durum === 404) {
        mesaj = sunucuMesaji ?? MESAJLAR.bulunamadi;
    } else if (durum === 429) {
        mesaj = sunucuMesaji ?? MESAJLAR.cokIstek;
    } else {
        mesaj = sunucuMesaji ?? MESAJLAR.genel;
    }

    throw new ApiHatasi(durum, mesaj, veri?.errors ?? null);
}
