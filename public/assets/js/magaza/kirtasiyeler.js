/**
 * Kırtasiye seçimi sayfası: kullanıcının üniversitesindeki kırtasiyeleri kart olarak listeler.
 * Seçim URL'ye yazılır (/kirtasiye/{id}/urunler); depolamada tutulmaz, bağlantı paylaşılabilir.
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { iskeletGoster, iskeletKaldir } from "../ui.js";
import { alan, durumKutusu, sablon } from "./bicim.js";
import { kirtasiyeler } from "./veri.js";

const liste = document.getElementById("kirtasiye-listesi");

function kartOlustur(k) {
    const kart = sablon("kirtasiye-sablonu");
    alan(kart, "ad").textContent = k.ad;
    alan(kart, "urunSayisi").textContent = k.urunSayisi > 0 ? `${k.urunSayisi} ürün stokta` : "Şu an stokta ürün yok";
    alan(kart, "adres").textContent = k.adres;
    alan(kart, "calismaSaatleri").textContent = k.calismaSaatleri;

    const tel = alan(kart, "telefon");
    tel.textContent = k.telefon;
    tel.href = `tel:${k.telefon.replace(/\s+/g, "")}`;

    const baglanti = alan(kart, "baglanti");
    baglanti.href = adres(`kirtasiye/${k.id}/urunler`);
    // Kartlarda aynı düğme metni tekrarlandığı için ekran okuyucuya hangi kırtasiye olduğu söylenir
    baglanti.setAttribute("aria-label", `${k.ad}: alışverişe başla`);
    return kart;
}

function durumGoster(kutu) {
    liste.classList.remove("izgara--kirtasiye");
    liste.replaceChildren(kutu);
}

async function yukle() {
    liste.classList.add("izgara--kirtasiye");
    iskeletGoster(liste, 3);
    try {
        const kayitlar = await kirtasiyeler();
        iskeletKaldir(liste);
        if (kayitlar.length === 0) {
            durumGoster(durumKutusu({
                simge: "bi-shop",
                baslik: "Üniversitenizde henüz kırtasiye yok.",
                metin: "Kampüsünüzdeki kırtasiyeler sisteme eklendiğinde burada listelenecek.",
            }));
            return;
        }
        liste.replaceChildren(...kayitlar.map(kartOlustur));
    } catch (e) {
        iskeletKaldir(liste);
        const kutu = durumKutusu({
            simge: "bi-wifi-off",
            baslik: "Kırtasiyeler yüklenemedi.",
            metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel,
            eylem: { metin: "Tekrar Dene", tikla: yukle },
        });
        durumGoster(kutu);
        kutu.querySelector("button")?.focus();
    }
}

yukle();
