/**
 * Sipariş onayı: sipariş numarasını ve özetini gösterir, odağı başlığa verir ki ekran okuyucu
 * "Siparişiniz alındı" ile başlasın. Sepet rozeti sipariş sonrası 0'dır.
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { paraYaz, tarihYaz } from "../ui.js";
import { durumKutusu } from "./bicim.js";
import { siparis } from "./veri.js";

const $ = (id) => document.getElementById(id);
const siparisId = Number(document.body.dataset.siparisId);

(async () => {
    try {
        const s = await siparis(siparisId);
        $("onay-no").textContent = `#${s.id}`;
        $("onay-tarih").textContent = tarihYaz(s.tarih);
        $("onay-kirtasiye").textContent = s.kirtasiye.ad;
        $("onay-odeme").textContent = s.odeme.kartSon4 ? `${s.odeme.yontem} (${s.odeme.kartSon4.slice(-4).padStart(8, "•")})` : s.odeme.yontem;
        $("onay-tutar").textContent = paraYaz(s.toplam);
        $("onay-adres").textContent = [s.teslimat.adres, `${s.teslimat.ilce} / ${s.teslimat.il}`].filter(Boolean).join(", ");
        $("siparisi-goruntule").href = adres(`siparis/${s.id}`);
        $("alisverise-devam").href = adres(`kirtasiye/${s.kirtasiye.id}/urunler`);
        $("siparis-onayi").hidden = false;
        $("onay-baslik").focus();
    } catch (e) {
        $("onay-durum").replaceChildren(durumKutusu(e instanceof ApiHatasi && e.durum === 404
            ? { simge: "bi-receipt", baslik: "Sipariş bulunamadı", metin: e.message, eylem: { metin: "Siparişlerime git", href: adres("siparisler") } }
            : { simge: "bi-wifi-off", baslik: "Sipariş yüklenemedi", metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel, eylem: { metin: "Tekrar Dene", tikla: () => location.reload() } }));
    }
})();
