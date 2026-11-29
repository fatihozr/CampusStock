/**
 * "Sepete Ekle" akışı; ürün kartında ve ürün detayında aynıdır (UI 5.3: karttan 2 tıklamada sepet).
 *
 * Başarıda düğme 1,5 sn "Eklendi ✓" olur, üst menüdeki rozet güncellenip kısa büyür ve
 * "Ürün sepete eklendi." bildirimi "Sepete Git" bağlantısıyla çıkar; kullanıcı sayfadan ayrılmaz (UI 9.1).
 * Sepet başka kırtasiyeye aitse (409 FARKLI_KIRTASIYE) onay penceresi açılır.
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { onayIste, toast } from "../ui.js";
import { sepeteEkle, sepetiBosalt } from "./veri.js";

const BASARI_SURESI = 1500;

function dugmeDurumu(dugme, durum) {
    const metin = dugme.querySelector("[data-dugme-metin]") ?? dugme;
    if (!dugme.dataset.ilkMetin) {
        dugme.dataset.ilkMetin = metin.textContent;
    }
    dugme.classList.remove("btn-success");
    if (durum === "bekliyor") {
        dugme.disabled = true;
        dugme.setAttribute("aria-busy", "true");
        metin.textContent = "Ekleniyor…";
    } else if (durum === "eklendi") {
        dugme.disabled = true;
        dugme.removeAttribute("aria-busy");
        dugme.classList.add("btn-success");
        metin.textContent = "Eklendi ✓";
    } else {
        dugme.disabled = false;
        dugme.removeAttribute("aria-busy");
        metin.textContent = dugme.dataset.ilkMetin;
    }
}

/**
 * @param {{urunId: number, kirtasiyeId: number, adet?: number, dugme: HTMLButtonElement}} p
 * @returns {Promise<boolean>} eklendiyse true
 */
export async function sepeteEkleAkisi({ urunId, kirtasiyeId, adet = 1, dugme }) {
    dugmeDurumu(dugme, "bekliyor");
    try {
        await sepeteEkle(urunId, kirtasiyeId, adet);
    } catch (e) {
        if (e instanceof ApiHatasi && e.kod === "FARKLI_KIRTASIYE") {
            dugmeDurumu(dugme, "normal");
            const onay = await onayIste({
                baslik: "Sepetinizde başka bir kırtasiyenin ürünleri var",
                mesaj: `Sepetinizdeki ürünler ${e.mevcutKirtasiye} adlı kırtasiyeden. Bir siparişte yalnızca tek kırtasiyeden ürün olabilir. Sepeti boşaltıp bu ürünü ekleyelim mi?`,
                onay: "Sepeti boşalt ve ekle",
                iptal: "Vazgeç",
                yikici: true,
            });
            if (!onay) {
                return false;
            }
            await sepetiBosalt();
            return sepeteEkleAkisi({ urunId, kirtasiyeId, adet, dugme });
        }
        dugmeDurumu(dugme, "normal");
        toast(e instanceof ApiHatasi ? e.message : MESAJLAR.genel, { tur: "hata" });
        return false;
    }

    dugmeDurumu(dugme, "eklendi");
    window.dispatchEvent(new CustomEvent("sepet-rozet-atla"));
    toast("Ürün sepete eklendi.", { eylem: { metin: "Sepete Git", href: adres("sepet") } });
    setTimeout(() => {
        if (dugme.isConnected) {
            dugmeDurumu(dugme, "normal");
            dugme.dispatchEvent(new CustomEvent("sepete-eklendi", { bubbles: true }));
        }
    }, BASARI_SURESI);
    return true;
}
