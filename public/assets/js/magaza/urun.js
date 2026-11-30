/**
 * Ürün detayı: seçili kırtasiyedeki fiyat ve stok, stoğu aşamayan adet seçici,
 * sepete ekleme, Sesli Oku ve değerlendirmeler (FR-17, FR-18, UI 7.4, UI 11.2).
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { paraYaz, tarihYaz } from "../ui.js";
import { alan, durumKutusu, gorselAyarla, puanYaz, sablon, stokRozeti, yildizlar } from "./bicim.js";
import { sepeteEkleAkisi } from "./sepet-islemleri.js";
import { sesliOkuKur } from "./sesli-oku.js";
import { urun } from "./veri.js";

const urunId = Number(document.body.dataset.urunId);
const kirtasiyeId = Number(document.body.dataset.kirtasiyeId);
const $ = (id) => document.getElementById(id);

const adetKutusu = $("adet");
const sinirMetni = $("adet-siniri");
let stok = 0;

/** Adedi 1 ile stok arasında tutar; sınıra gelince açıklama gösterir */
function adetAyarla(deger) {
    const n = Math.min(Math.max(1, Number.parseInt(deger, 10) || 1), Math.max(1, stok));
    adetKutusu.value = String(n);
    $("adet-azalt").disabled = n <= 1;
    $("adet-artir").disabled = n >= stok;
    sinirMetni.textContent = n >= stok && stok > 0 ? `Bu kırtasiyede en fazla ${stok} adet var.` : "";
}

$("adet-azalt").addEventListener("click", () => adetAyarla(Number(adetKutusu.value) - 1));
$("adet-artir").addEventListener("click", () => adetAyarla(Number(adetKutusu.value) + 1));
adetKutusu.addEventListener("change", () => adetAyarla(adetKutusu.value));
adetKutusu.addEventListener("keydown", (olay) => {
    if (olay.key === "ArrowUp") { olay.preventDefault(); adetAyarla(Number(adetKutusu.value) + 1); }
    if (olay.key === "ArrowDown") { olay.preventDefault(); adetAyarla(Number(adetKutusu.value) - 1); }
});

function yorumlariCiz(u) {
    const ozet = $("yorum-ozeti");
    const listeEl = $("yorum-listesi");
    if (u.degerlendirmeler.length === 0) {
        ozet.textContent = "Henüz değerlendirme yok. Bu ürünü satın alıp teslim aldıktan sonra ilk değerlendirmeyi siz yapabilirsiniz.";
        listeEl.replaceChildren();
    } else {
        ozet.textContent = `${puanYaz(u.ortalamaPuan)} / 5 · ${u.degerlendirmeSayisi} değerlendirme`;
        listeEl.replaceChildren(...u.degerlendirmeler.map((d) => {
            const li = sablon("yorum-sablonu");
            alan(li, "kullanici").textContent = d.benim ? `${d.kullanici} (siz)` : d.kullanici;
            alan(li, "puan").append(yildizlar(d.puan));
            const t = alan(li, "tarih");
            t.dateTime = d.tarih;
            t.textContent = tarihYaz(d.tarih).slice(0, 10);
            alan(li, "yorum").textContent = d.yorum || "Yorum yazılmamış.";
            return li;
        }));
    }
    $("yorumlar").hidden = false;
}

function ciz(u) {
    document.title = `${u.ad} | CampusStock Kırtasiye`;
    document.querySelectorAll("[data-konum-kirtasiye]").forEach((el) => { el.textContent = u.kirtasiye.ad; });
    document.querySelectorAll("[data-konum-kategori]").forEach((el) => {
        el.textContent = u.kategori.ad;
        if (el.tagName === "A") el.href = adres(`kirtasiye/${kirtasiyeId}/urunler?kategori=${u.kategori.id}`);
    });
    document.querySelectorAll("[data-konum-urun]").forEach((el) => { el.textContent = u.ad; });

    gorselAyarla($("urun-gorsel"), u.gorsel, u.ad, { tembel: false });
    $("urun-kategori").textContent = u.kategori.ad;
    $("urun-adi").textContent = u.ad;

    const puan = $("urun-puan");
    if (u.ortalamaPuan !== null) {
        const metin = document.createElement("span");
        metin.textContent = `${puanYaz(u.ortalamaPuan)} / 5 · ${u.degerlendirmeSayisi} değerlendirme`;
        metin.setAttribute("aria-hidden", "true");
        puan.replaceChildren(yildizlar(u.ortalamaPuan), metin);
        puan.dataset.sesliMetin = `5 üzerinden ${puanYaz(u.ortalamaPuan)} puan, ${u.degerlendirmeSayisi} değerlendirme`;
    } else {
        puan.textContent = "Henüz değerlendirme yok";
    }

    const fiyat = $("urun-fiyat");
    fiyat.textContent = paraYaz(u.fiyat);
    fiyat.dataset.sesliMetin = `Fiyat ${paraYaz(u.fiyat).replace(/\s*₺$/, "")} Türk lirası`;

    const r = stokRozeti(u.stok);
    const stokEl = $("urun-stok");
    stokEl.textContent = r.metin;
    stokEl.classList.add(r.sinif);
    stokEl.dataset.sesliMetin = r.sesli;

    $("urun-aciklama").textContent = u.aciklama;

    stok = u.stok;
    const dugme = $("sepete-ekle");
    if (stok === 0) {
        $("satin-al").classList.add("urun-detay__satin-al--tukendi");
        dugme.disabled = true;
        dugme.querySelector("[data-dugme-metin]").textContent = "Tükendi";
        $("adet-azalt").disabled = true;
        $("adet-artir").disabled = true;
        adetKutusu.disabled = true;
        sinirMetni.textContent = "Bu ürün şu an bu kırtasiyede stokta yok.";
    } else {
        adetAyarla(1);
        dugme.addEventListener("click", () => sepeteEkleAkisi({ urunId, kirtasiyeId, adet: Number(adetKutusu.value), dugme }));
    }

    yorumlariCiz(u);
    $("urun-yukleniyor").hidden = true;
    $("urun-detay").hidden = false;
    sesliOkuKur($("urun-detay"), document.querySelector("[data-sesli-oku]"));
}

(async () => {
    try {
        ciz(await urun(urunId, kirtasiyeId));
    } catch (e) {
        $("urun-yukleniyor").hidden = true;
        const bulunamadi = e instanceof ApiHatasi && e.durum === 404;
        $("urun-hata").replaceChildren(durumKutusu(bulunamadi
            ? { simge: "bi-box-seam", baslik: "Ürün bulunamadı", metin: e.message, eylem: { metin: "Ürünlere dön", href: adres(`kirtasiye/${kirtasiyeId}/urunler`) } }
            : { simge: "bi-wifi-off", baslik: "Ürün yüklenemedi", metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel, eylem: { metin: "Tekrar Dene", tikla: () => location.reload() } }));
    }
})();
