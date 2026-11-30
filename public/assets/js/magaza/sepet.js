/**
 * Sepetim: adet güncelleme (PUT), kalem silme (DELETE), sepeti boşaltma ve sipariş özeti.
 * Güncelleme sırasında yalnızca ilgili satırda yükleniyor göstergesi döner; toplam veri
 * katmanının döndürdüğü özetten yazılır. Yıkıcı işlemler onay ister (UI 8).
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { onayIste, paraYaz, toast } from "../ui.js";
import { alan, durumKutusu, gorselAyarla, sablon, urunAdresi } from "./bicim.js";
import { adetGuncelle, sepet, sepetiBosalt, sepettenCikar, UCRETSIZ_KARGO_SINIRI } from "./veri.js";

const $ = (id) => document.getElementById(id);
const icerik = $("sepet-icerik");
const durumAlani = $("sepet-durum");
const listeEl = $("sepet-listesi");

function bosGoster() {
    icerik.hidden = true;
    $("sepet-kirtasiye").hidden = true;
    durumAlani.replaceChildren(durumKutusu({
        simge: "bi-bag",
        baslik: "Sepetiniz boş.",
        metin: "Kampüsünüzdeki kırtasiyelerden ürün ekleyerek alışverişe başlayabilirsiniz.",
        eylem: { metin: "Alışverişe Başla", href: adres("kirtasiyeler") },
    }));
}

function ozetiYaz(s) {
    $("ozet-adet").textContent = `(${s.adet} ürün)`;
    $("ozet-ara-toplam").textContent = paraYaz(s.araToplam);
    $("ozet-kargo").textContent = s.kargoUcreti === 0 ? "Ücretsiz" : paraYaz(s.kargoUcreti);
    $("ozet-toplam").textContent = paraYaz(s.toplam);
    $("kargo-notu").textContent = s.kargoUcreti === 0
        ? "Kargo ücretsiz."
        : `${paraYaz(UCRETSIZ_KARGO_SINIRI)} ve üzeri siparişlerde kargo ücretsiz. Ücretsiz kargoya ${paraYaz(UCRETSIZ_KARGO_SINIRI - s.araToplam)} kaldı.`;
}

function satirOlustur(k, kirtasiyeId) {
    const li = sablon("kalem-sablonu");
    li.dataset.urunId = String(k.urunId);
    gorselAyarla(alan(li, "gorsel"), k.gorsel, k.ad);
    const ad = alan(li, "ad");
    ad.textContent = k.ad;
    ad.href = urunAdresi(k.urunId, kirtasiyeId);
    alan(li, "kategori").textContent = k.kategori;
    alan(li, "birim").textContent = `Birim fiyat: ${paraYaz(k.birimFiyat)}`;
    alan(li, "adetGrubu").setAttribute("aria-label", `${k.ad} adedi`);
    alan(li, "adet").textContent = String(k.adet);
    alan(li, "tutar").textContent = paraYaz(k.araToplam);

    const azalt = alan(li, "azalt");
    const artir = alan(li, "artir");
    azalt.setAttribute("aria-label", `${k.ad} adedini azalt`);
    artir.setAttribute("aria-label", `${k.ad} adedini artır`);
    azalt.disabled = k.adet <= 1;
    artir.disabled = k.adet >= k.stok;
    if (k.adet >= k.stok) {
        artir.title = `Bu kırtasiyede en fazla ${k.stok} adet var.`;
    }
    azalt.addEventListener("click", () => adetDegistir(li, k, k.adet - 1));
    artir.addEventListener("click", () => adetDegistir(li, k, k.adet + 1));

    const sil = alan(li, "sil");
    sil.setAttribute("aria-label", `${k.ad} ürününü sepetten çıkar`);
    sil.addEventListener("click", () => kalemSil(li, k));
    return li;
}

/** İşlem sürerken satırın düğmeleri kapanır; bitince adet sınırlarına göre yeniden açılır */
function satirMesgul(li, durum, k = null) {
    alan(li, "yukleniyor").hidden = !durum;
    li.setAttribute("aria-busy", String(durum));
    if (durum) {
        li.querySelectorAll("button").forEach((b) => { b.disabled = true; });
        return;
    }
    alan(li, "sil").disabled = false;
    alan(li, "azalt").disabled = k ? k.adet <= 1 : false;
    alan(li, "artir").disabled = k ? k.adet >= k.stok : false;
}

async function adetDegistir(li, k, yeniAdet) {
    satirMesgul(li, true);
    try {
        const s = await ozetliIslem(() => adetGuncelle(k.urunId, yeniAdet));
        const guncel = s.kalemler.find((x) => x.urunId === k.urunId);
        const odaklanacak = yeniAdet > k.adet ? "artir" : "azalt";
        const yeni = satirOlustur(guncel, s.kirtasiye.id);
        li.replaceWith(yeni);
        const hedef = alan(yeni, odaklanacak);
        (hedef.disabled ? alan(yeni, odaklanacak === "artir" ? "azalt" : "artir") : hedef).focus();
    } catch (e) {
        satirMesgul(li, false, k);
        toast(e instanceof ApiHatasi ? e.message : MESAJLAR.genel, { tur: "hata" });
    }
}

async function kalemSil(li, k) {
    const onay = await onayIste({
        baslik: "Ürünü sepetten çıkar",
        mesaj: `${k.ad} sepetinizden çıkarılacak.`,
        onay: "Sepetten Çıkar",
        yikici: true,
    });
    if (!onay) return;
    satirMesgul(li, true);
    try {
        const sonraki = li.nextElementSibling ?? li.previousElementSibling;
        const s = await ozetliIslem(() => sepettenCikar(k.urunId));
        li.remove();
        toast(`${k.ad} sepetten çıkarıldı.`);
        if (s.kalemler.length === 0) {
            bosGoster();
            durumAlani.querySelector("a")?.focus();
        } else {
            (sonraki ? alan(sonraki, "ad") : $("ozet-baslik")).focus();
        }
    } catch (e) {
        satirMesgul(li, false, k);
        toast(e instanceof ApiHatasi ? e.message : MESAJLAR.genel, { tur: "hata" });
    }
}

/** İşlemi yapar ve dönen özeti ekrana yazar */
async function ozetliIslem(islem) {
    const s = await islem();
    ozetiYaz(s);
    return s;
}

function ciz(s) {
    if (s.kalemler.length === 0) {
        bosGoster();
        return;
    }
    durumAlani.replaceChildren();
    const k = $("sepet-kirtasiye");
    k.textContent = `Kırtasiye: ${s.kirtasiye.ad} · Bir siparişte yalnızca tek kırtasiyeden ürün olabilir.`;
    k.hidden = false;
    $("alisverise-devam").href = adres(`kirtasiye/${s.kirtasiye.id}/urunler`);
    $("siparisi-tamamla").href = adres("odeme");
    listeEl.replaceChildren(...s.kalemler.map((x) => satirOlustur(x, s.kirtasiye.id)));
    ozetiYaz(s);
    icerik.hidden = false;
}

$("sepeti-bosalt").addEventListener("click", async () => {
    const onay = await onayIste({
        baslik: "Sepeti boşalt",
        mesaj: "Sepetinizdeki tüm ürünler çıkarılacak. Bu işlem geri alınamaz.",
        onay: "Sepeti Boşalt",
        yikici: true,
    });
    if (!onay) return;
    try {
        await sepetiBosalt();
        toast("Sepetiniz boşaltıldı.");
        bosGoster();
        durumAlani.querySelector("a")?.focus();
    } catch (e) {
        toast(e instanceof ApiHatasi ? e.message : MESAJLAR.genel, { tur: "hata" });
    }
});

(async () => {
    durumAlani.replaceChildren(Object.assign(document.createElement("p"), { className: "yukleniyor-metni", textContent: "Sepetiniz yükleniyor…" }));
    try {
        ciz(await sepet());
    } catch (e) {
        durumAlani.replaceChildren(durumKutusu({
            simge: "bi-wifi-off", baslik: "Sepet yüklenemedi",
            metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel,
            eylem: { metin: "Tekrar Dene", tikla: () => location.reload() },
        }));
    }
})();
