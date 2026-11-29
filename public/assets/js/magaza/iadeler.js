/**
 * İade taleplerim: durum rozetleri her zaman metinle birlikte; onaylanan iadede stok notu gösterilir.
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { iskeletGoster, iskeletKaldir, paraYaz, tarihYaz } from "../ui.js";
import { alan, durumKutusu, iadeDurumSinifi, sablon } from "./bicim.js";
import { iadeler } from "./veri.js";

const liste = document.getElementById("iade-listesi");

const NOTLAR = {
    "İncelemede": "Talebiniz kırtasiye tarafından inceleniyor. Sonuçlandığında durum burada güncellenir.",
    "Onaylandı": "Ürünler kırtasiye stoğuna geri eklendi. İade tutarı ödeme yönteminize iade edilecek.",
    "Reddedildi": "Talebiniz kırtasiye tarafından reddedildi. Ayrıntı için kırtasiyeyle iletişime geçebilirsiniz.",
};

function kartOlustur(i) {
    const kart = sablon("iade-sablonu");
    alan(kart, "baslik").textContent = `İade #${i.id}`;
    const d = alan(kart, "durum");
    d.textContent = i.durum;
    d.classList.add(iadeDurumSinifi(i.durum));
    alan(kart, "tarih").textContent = tarihYaz(i.tarih);
    const s = alan(kart, "siparis");
    s.textContent = `#${i.siparisId}`;
    s.href = adres(`siparis/${i.siparisId}`);
    s.setAttribute("aria-label", `Sipariş #${i.siparisId} detayı`);
    alan(kart, "urunler").textContent = i.kalemler.map((k) => `${k.ad} (${k.adet})`).join(", ");
    alan(kart, "tutar").textContent = paraYaz(i.tutar);
    alan(kart, "neden").textContent = i.neden;
    const not = alan(kart, "not");
    not.textContent = NOTLAR[i.durum] ?? "";
    not.hidden = !NOTLAR[i.durum];
    // Notun rengi durumu izler: incelemede mavi, onaylandı yeşil, reddedildi kırmızı
    not.classList.toggle("guven-notu--bilgi", i.durum === "İncelemede");
    not.classList.toggle("guven-notu--hata", i.durum === "Reddedildi");
    return kart;
}

async function yukle() {
    iskeletGoster(liste, 2);
    try {
        const kayitlar = await iadeler();
        iskeletKaldir(liste);
        if (kayitlar.length === 0) {
            liste.replaceChildren(durumKutusu({
                simge: "bi-arrow-counterclockwise", baslik: "Henüz iade talebiniz yok.",
                metin: "Teslim edilen bir sipariş için iade talebini sipariş detayından oluşturabilirsiniz.",
                eylem: { metin: "Siparişlerime git", href: adres("siparisler") },
            }));
            return;
        }
        liste.replaceChildren(...kayitlar.map(kartOlustur));
    } catch (e) {
        iskeletKaldir(liste);
        liste.replaceChildren(durumKutusu({
            simge: "bi-wifi-off", baslik: "İade talepleri yüklenemedi",
            metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel,
            eylem: { metin: "Tekrar Dene", tikla: yukle },
        }));
    }
}

yukle();
