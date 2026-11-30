/**
 * Ürün listesi: kategori filtresi, 300 ms gecikmeli arama, stok rozetleri, karttan sepete ekleme
 * ve sayfalama. Filtreler adres çubuğuna yazılır (?kategori=2&q=defter&sayfa=2); bağlantı paylaşılabilir.
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { iskeletGoster, iskeletKaldir, paraYaz } from "../ui.js";
import { alan, durumKutusu, gorselAyarla, puanYaz, sablon, stokRozeti, urunAdresi, yildizlar } from "./bicim.js";
import { sepeteEkleAkisi } from "./sepet-islemleri.js";
import { kategoriler, kirtasiye, urunler } from "./veri.js";

const kirtasiyeId = Number(document.body.dataset.kirtasiyeId);
const liste = document.getElementById("urun-listesi");
const ozet = document.getElementById("sonuc-ozeti");
const aramaKutusu = document.getElementById("urun-ara");
const kategoriKutusu = document.getElementById("kategori-dugmeleri");
const sayfalama = document.getElementById("sayfalama");

const parametre = new URLSearchParams(location.search);
const durum = {
    q: (parametre.get("q") ?? "").slice(0, 50),
    kategoriId: Number(parametre.get("kategori")) || null,
    sayfa: Number(parametre.get("sayfa")) || 1,
};
let kategoriListesi = [];
let istekNo = 0; // eski isteğin sonucu yenisinin üstüne yazılmasın

aramaKutusu.value = durum.q;

function adresiGuncelle() {
    const p = new URLSearchParams();
    if (durum.kategoriId) p.set("kategori", String(durum.kategoriId));
    if (durum.q.trim().length >= 2) p.set("q", durum.q.trim());
    if (durum.sayfa > 1) p.set("sayfa", String(durum.sayfa));
    history.replaceState(null, "", `${location.pathname}${p.size ? "?" + p : ""}`);
}

/* ---------- Kategori düğmeleri ---------- */

function kategorileriCiz() {
    const dugmeler = [{ id: null, ad: "Tümü" }, ...kategoriListesi].map((k) => {
        const d = document.createElement("button");
        d.type = "button";
        d.className = "kategori-dugmesi";
        d.textContent = k.ad;
        d.setAttribute("aria-pressed", String(durum.kategoriId === k.id));
        d.addEventListener("click", () => {
            durum.kategoriId = k.id;
            durum.sayfa = 1;
            kategoriDurumlari();
            yukle();
        });
        d.dataset.kategoriId = k.id ?? "";
        return d;
    });
    kategoriKutusu.replaceChildren(...dugmeler);
}

function kategoriDurumlari() {
    for (const d of kategoriKutusu.children) {
        d.setAttribute("aria-pressed", String((Number(d.dataset.kategoriId) || null) === durum.kategoriId));
    }
}

/* ---------- Ürün kartı ---------- */

function kartOlustur(u, sira) {
    const kart = sablon("urun-sablonu");
    const detay = urunAdresi(u.id, kirtasiyeId);

    gorselAyarla(alan(kart, "gorsel"), u.gorsel, u.ad, { tembel: sira >= 4 });
    alan(kart, "gorselBaglanti").href = detay;
    alan(kart, "kategori").textContent = u.kategori.ad;

    const baglanti = alan(kart, "baglanti");
    baglanti.href = detay;
    baglanti.textContent = u.ad;

    const puan = alan(kart, "puan");
    if (u.ortalamaPuan !== null) {
        const sayi = document.createElement("span");
        sayi.textContent = `${puanYaz(u.ortalamaPuan)} (${u.degerlendirmeSayisi})`;
        sayi.setAttribute("aria-hidden", "true");
        puan.append(yildizlar(u.ortalamaPuan), sayi);
    } else {
        puan.textContent = "Henüz değerlendirme yok";
    }

    alan(kart, "fiyat").textContent = paraYaz(u.fiyat);
    const stok = stokRozeti(u.stok);
    const rozetEl = alan(kart, "stok");
    rozetEl.textContent = stok.metin;
    rozetEl.classList.add(stok.sinif);

    const dugme = alan(kart, "sepete");
    alan(kart, "sepeteUrun").textContent = `: ${u.ad}`;
    if (u.stok === 0) {
        kart.classList.add("urun-karti--tukendi");
        dugme.disabled = true;
        dugme.querySelector("[data-dugme-metin]").textContent = "Tükendi";
    } else {
        dugme.addEventListener("click", () => sepeteEkleAkisi({ urunId: u.id, kirtasiyeId, adet: 1, dugme }));
    }
    return kart;
}

/* ---------- Sayfalama ---------- */

function sayfalamayiCiz(sayfa, sayfaSayisi) {
    sayfalama.hidden = sayfaSayisi <= 1;
    if (sayfaSayisi <= 1) {
        sayfalama.replaceChildren();
        return;
    }
    const dugme = (metin, hedef, { etiket, gecerli = false, pasif = false } = {}) => {
        const d = document.createElement("button");
        d.type = "button";
        d.className = "btn btn-outline-primary sayfalama__dugme";
        d.textContent = metin;
        if (etiket) d.setAttribute("aria-label", etiket);
        if (gecerli) d.setAttribute("aria-current", "page");
        d.disabled = pasif;
        d.addEventListener("click", () => {
            durum.sayfa = hedef;
            yukle({ odak: true });
        });
        return d;
    };
    const ogeler = [dugme("‹ Önceki", sayfa - 1, { etiket: "Önceki sayfa", pasif: sayfa === 1 })];
    for (let i = 1; i <= sayfaSayisi; i++) {
        ogeler.push(dugme(String(i), i, { etiket: `Sayfa ${i}`, gecerli: i === sayfa }));
    }
    ogeler.push(dugme("Sonraki ›", sayfa + 1, { etiket: "Sonraki sayfa", pasif: sayfa === sayfaSayisi }));
    sayfalama.replaceChildren(...ogeler);
}

/* ---------- Listeyi yükleme ---------- */

function filtreleriTemizle() {
    durum.q = "";
    durum.kategoriId = null;
    durum.sayfa = 1;
    aramaKutusu.value = "";
    kategoriDurumlari();
    yukle();
    aramaKutusu.focus();
}

async function yukle({ odak = false } = {}) {
    const no = ++istekNo;
    adresiGuncelle();
    iskeletGoster(liste, 4);
    try {
        const arama = durum.q.trim().length >= 2 ? durum.q.trim() : "";
        const sonuc = await urunler(kirtasiyeId, { q: arama, kategoriId: durum.kategoriId, sayfa: durum.sayfa });
        if (no !== istekNo) return;
        iskeletKaldir(liste);
        durum.sayfa = sonuc.sayfa;

        const kategoriAdi = kategoriListesi.find((k) => k.id === durum.kategoriId)?.ad;
        if (sonuc.toplam === 0) {
            ozet.textContent = "Ürün bulunamadı.";
            const metin = arama
                ? `“${arama}” için ürün bulunamadı. Yazımı kontrol edin veya başka bir kategori deneyin.`
                : `${kategoriAdi ?? "Bu"} kategorisinde bu kırtasiyede ürün yok. Başka bir kategori deneyin.`;
            liste.replaceChildren(durumKutusu({
                simge: "bi-search", baslik: "Ürün bulunamadı", metin,
                eylem: { metin: "Filtreleri temizle", tikla: filtreleriTemizle },
            }));
            sayfalamayiCiz(1, 1);
            return;
        }

        const parcalar = [arama ? `“${arama}” için ${sonuc.toplam} ürün` : `${sonuc.toplam} ürün`];
        if (kategoriAdi) parcalar.push(`${kategoriAdi} kategorisinde`);
        if (sonuc.sayfaSayisi > 1) parcalar.push(`sayfa ${sonuc.sayfa} / ${sonuc.sayfaSayisi}`);
        ozet.textContent = parcalar.join(" · ");

        liste.replaceChildren(...sonuc.urunler.map(kartOlustur));
        sayfalamayiCiz(sonuc.sayfa, sonuc.sayfaSayisi);
        if (odak) {
            ozet.setAttribute("tabindex", "-1");
            ozet.focus();
            ozet.scrollIntoView({ block: "start" });
        }
    } catch (e) {
        if (no !== istekNo) return;
        iskeletKaldir(liste);
        hataGoster(e);
    }
}

function hataGoster(e) {
    const bulunamadi = e instanceof ApiHatasi && e.durum === 404;
    ozet.textContent = "";
    liste.replaceChildren(durumKutusu(bulunamadi
        ? { simge: "bi-shop", baslik: "Kırtasiye bulunamadı", metin: e.message, eylem: { metin: "Kırtasiyelere dön", href: adres("kirtasiyeler") } }
        : { simge: "bi-wifi-off", baslik: "Ürünler yüklenemedi", metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel, eylem: { metin: "Tekrar Dene", tikla: () => yukle() } }));
    sayfalamayiCiz(1, 1);
}

/* ---------- Arama: en az 2 harf, 300 ms gecikme (UI 7.3) ---------- */

let gecikme = null;
aramaKutusu.addEventListener("input", () => {
    clearTimeout(gecikme);
    gecikme = setTimeout(() => {
        const yeni = aramaKutusu.value;
        const etkili = (s) => (s.trim().length >= 2 ? s.trim() : "");
        if (etkili(yeni) === etkili(durum.q)) {
            durum.q = yeni;
            return;
        }
        durum.q = yeni;
        durum.sayfa = 1;
        yukle();
    }, 300);
});

document.getElementById("arama-formu").addEventListener("submit", (olay) => {
    olay.preventDefault();
    clearTimeout(gecikme);
    durum.q = aramaKutusu.value;
    durum.sayfa = 1;
    yukle();
});

/* ---------- Başlangıç ---------- */

(async () => {
    try {
        const [k, kategoriler_] = await Promise.all([kirtasiye(kirtasiyeId), kategoriler()]);
        kategoriListesi = kategoriler_;
        document.querySelector("[data-sayfa-basligi]").textContent = `${k.ad} Ürünleri`;
        document.title = `${k.ad} | CampusStock Kırtasiye`;
        document.querySelectorAll("[data-konum-kirtasiye]").forEach((el) => { el.textContent = k.ad; });
        kategorileriCiz();
        yukle();
    } catch (e) {
        hataGoster(e);
    }
})();
