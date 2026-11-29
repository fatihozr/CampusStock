/**
 * Siparişlerim: kullanıcının siparişleri en yeni üstte; durum rozeti metinle birlikte gösterilir.
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { iskeletGoster, iskeletKaldir, paraYaz, tarihYaz } from "../ui.js";
import { alan, durumKutusu, iadeDurumSinifi, rozet, sablon, siparisDurumSinifi } from "./bicim.js";
import { siparisler } from "./veri.js";

const liste = document.getElementById("siparis-listesi");

function kartOlustur(s) {
    const li = sablon("siparis-sablonu");
    const baslik = `Sipariş #${s.id}`;
    const b = alan(li, "baglanti");
    b.textContent = baslik;
    b.href = adres(`siparis/${s.id}`);

    const d = alan(li, "durum");
    d.textContent = s.durum;
    d.classList.add(siparisDurumSinifi(s.durum));

    alan(li, "tarih").textContent = tarihYaz(s.tarih);
    alan(li, "kirtasiye").textContent = s.kirtasiye.ad;
    const adet = s.kalemler.reduce((t, k) => t + k.adet, 0);
    const adlar = s.kalemler.map((k) => k.ad);
    alan(li, "urunler").textContent = `${adet} ürün: ${adlar.slice(0, 2).join(", ")}${adlar.length > 2 ? ` ve ${adlar.length - 2} ürün daha` : ""}`;
    alan(li, "tutar").textContent = paraYaz(s.toplam);

    if (s.iade) {
        alan(li, "iade").append(rozet(`İade: ${s.iade.durum}`, iadeDurumSinifi(s.iade.durum)));
    }
    const detay = alan(li, "detay");
    detay.href = adres(`siparis/${s.id}`);
    detay.setAttribute("aria-label", `${baslik} detayını gör`);
    return li;
}

async function yukle() {
    iskeletGoster(liste, 3);
    try {
        const kayitlar = await siparisler();
        iskeletKaldir(liste);
        if (kayitlar.length === 0) {
            liste.replaceChildren(durumKutusu({
                simge: "bi-receipt", baslik: "Henüz siparişiniz yok.",
                metin: "Verdiğiniz siparişler burada listelenir.",
                eylem: { metin: "Alışverişe Başla", href: adres("kirtasiyeler") },
            }));
            return;
        }
        liste.replaceChildren(...kayitlar.map(kartOlustur));
    } catch (e) {
        iskeletKaldir(liste);
        liste.replaceChildren(durumKutusu({
            simge: "bi-wifi-off", baslik: "Siparişler yüklenemedi",
            metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel,
            eylem: { metin: "Tekrar Dene", tikla: yukle },
        }));
    }
}

yukle();
