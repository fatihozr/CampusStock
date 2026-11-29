/**
 * Sipariş detayı: durum adımları, kargo takibi (takip no kopyalama), ürünler, ödeme ve teslimat,
 * iade talebi (pencere) ve klavyeyle kullanılabilen yıldızlı değerlendirme. Sesli Oku sipariş no,
 * durum, tutar, kargo firması ve tahmini teslim tarihini okur (UI 7.7, UI 9.1, UI 11.2).
 */

import { adres, ApiHatasi, MESAJLAR } from "../api.js";
import { modalAc, onayIste, paraYaz, tarihYaz, toast } from "../ui.js";
import { alan, durumKutusu, gorselAyarla, iadeDurumSinifi, rozet, sablon, siparisDurumSinifi, yildizlar } from "./bicim.js";
import { sesliOkuKur } from "./sesli-oku.js";
import { degerlendir, degerlendirmeSil, DURUMLAR, iadeOlustur, siparis } from "./veri.js";

const $ = (id) => document.getElementById(id);
const siparisId = Number(document.body.dataset.siparisId);

const ACIKLAMALAR = {
    "Hazırlanıyor": "Siparişiniz kırtasiyeye iletildi, ürünleriniz hazırlanıyor.",
    "Ödeme Onaylandı": "Ödemeniz alındı; siparişiniz paketleniyor.",
    "Kargoya Verildi": "Siparişiniz kargo firmasına teslim edildi.",
    "Teslim Edildi": "Siparişiniz size teslim edildi.",
};
const PUAN_METNI = ["", "Çok kötü", "Kötü", "İdare eder", "Çok iyi", "Mükemmel"];

const uzunTarih = (iso) => new Date(`${iso}T12:00:00Z`).toLocaleDateString("tr-TR", { day: "numeric", month: "long", year: "numeric", timeZone: "Europe/Istanbul" });
const sesliPara = (n) => `${paraYaz(n).replace(/\s*₺$/, "")} Türk lirası`;

let guncel = null; // ekrandaki sipariş

/* ---------- Durum adımları ---------- */

function durumAdimlariniCiz(s) {
    const simdiki = DURUMLAR.indexOf(s.durum);
    const ol = $("durum-adimlari");
    ol.replaceChildren(...DURUMLAR.map((durum, i) => {
        const li = document.createElement("li");
        // Son adıma (Teslim Edildi) ulaşılmışsa o adım da tamamlanmış sayılır
        const sonAdim = i === simdiki && i === DURUMLAR.length - 1;
        const asama = i < simdiki || sonAdim ? "tamam" : i === simdiki ? "simdiki" : "bekliyor";
        li.className = `durum-adimi durum-adimi--${asama}`;
        if (i === simdiki) li.setAttribute("aria-current", "step");

        const isaret = document.createElement("span");
        isaret.className = "durum-adimi__isaret";
        isaret.setAttribute("aria-hidden", "true");
        isaret.textContent = asama === "tamam" ? "✓" : String(i + 1);

        const govde = document.createElement("div");
        const gizli = document.createElement("span");
        gizli.className = "gorsel-gizli";
        gizli.textContent = sonAdim ? "Tamamlandı, şu anki durum: " : { tamam: "Tamamlandı: ", simdiki: "Şu anki durum: ", bekliyor: "Sıradaki adım: " }[asama];
        const baslik = document.createElement("strong");
        baslik.textContent = durum;
        const aciklama = document.createElement("p");
        aciklama.textContent = ACIKLAMALAR[durum];
        govde.append(gizli, baslik, aciklama);

        const kayit = s.durumGecmisi.find((g) => g.durum === durum);
        if (kayit && asama !== "bekliyor") {
            const t = document.createElement("time");
            t.dateTime = kayit.tarih;
            t.textContent = tarihYaz(kayit.tarih);
            govde.append(t);
        }
        li.append(isaret, govde);
        return li;
    }));
}

/* ---------- Kargo ---------- */

function kargoyuCiz(s) {
    $("kargo-bilgisi").hidden = !s.kargo;
    $("kargo-yok").hidden = Boolean(s.kargo);
    if (!s.kargo) return;
    const firma = $("kargo-firma");
    firma.textContent = s.kargo.firma;
    firma.dataset.sesliMetin = `Kargo firması ${s.kargo.firma}`;
    $("kargo-takip").textContent = s.kargo.takipNo;
    const teslim = $("kargo-teslim");
    teslim.textContent = tarihYaz(s.kargo.tahminiTeslim);
    teslim.dataset.sesliMetin = `${s.durum === "Teslim Edildi" ? "Teslim tarihi" : "Tahmini teslim tarihi"} ${uzunTarih(s.kargo.tahminiTeslim)}`;
    $("kargo-durum").textContent = s.kargo.durum;
}

$("takip-kopyala").addEventListener("click", async () => {
    const dugme = $("takip-kopyala");
    const metin = $("kargo-takip").textContent;
    try {
        await navigator.clipboard.writeText(metin);
    } catch {
        // Pano izni yoksa metin seçili bırakılır; kullanıcı Ctrl+C ile kopyalayabilir
        const aralik = document.createRange();
        aralik.selectNodeContents($("kargo-takip"));
        getSelection().removeAllRanges();
        getSelection().addRange(aralik);
        toast("Takip numarası seçildi; Ctrl+C ile kopyalayabilirsiniz.", { tur: "bilgi" });
        return;
    }
    dugme.querySelector("[data-dugme-metin]").textContent = "Kopyalandı";
    dugme.querySelector("i").className = "bi bi-check-lg";
    $("kopyalandi-duyurusu").textContent = "Takip numarası kopyalandı.";
    setTimeout(() => {
        dugme.querySelector("[data-dugme-metin]").textContent = "Kopyala";
        dugme.querySelector("i").className = "bi bi-clipboard";
        $("kopyalandi-duyurusu").textContent = "";
    }, 2000);
});

/* ---------- Değerlendirme (FR-54 – FR-58) ---------- */

/** Yorum alanının altındaki "1000 karakterden 850 kaldı" sayacı */
function sayacBagla(alanEl, sayac, en) {
    const yaz = () => { sayac.textContent = `${en} karakterden ${en - alanEl.value.length} kaldı`; };
    alanEl.addEventListener("input", yaz);
    yaz();
}

function hataYaz(el, mesaj) {
    el.textContent = mesaj ?? "";
    el.hidden = !mesaj;
}

function degerlendirmeFormu(urunAdi) {
    const kap = document.createElement("div");
    kap.className = "pencere-formu";

    const bilgi = document.createElement("p");
    bilgi.textContent = urunAdi;
    bilgi.className = "fw-semibold";

    const fs = document.createElement("fieldset");
    fs.className = "yildiz-secici";
    fs.setAttribute("aria-describedby", "puan-hata");
    const legend = document.createElement("legend");
    legend.textContent = "Puanınız";
    const yildizKutusu = document.createElement("div");
    yildizKutusu.className = "yildiz-secici__yildizlar";
    const etiketler = [];
    for (let i = 1; i <= 5; i++) {
        const radyo = document.createElement("input");
        radyo.type = "radio";
        radyo.name = "puan";
        radyo.value = String(i);
        radyo.id = `puan-${i}`;
        radyo.className = "yildiz-secici__radyo";
        const etiket = document.createElement("label");
        etiket.htmlFor = radyo.id;
        etiket.className = "yildiz-secici__yildiz";
        const yildiz = document.createElement("span");
        yildiz.setAttribute("aria-hidden", "true");
        yildiz.textContent = "★";
        const metin = document.createElement("span");
        metin.className = "gorsel-gizli";
        metin.textContent = `${i} yıldız, ${PUAN_METNI[i]}`;
        etiket.append(yildiz, metin);
        etiketler.push(etiket);
        yildizKutusu.append(radyo, etiket);
    }
    const secim = document.createElement("p");
    secim.className = "yildiz-secici__metin";
    secim.setAttribute("aria-live", "polite");
    secim.textContent = "Puan seçmek için yıldızlara tıklayın veya ok tuşlarını kullanın.";
    const puanHata = document.createElement("p");
    puanHata.className = "alan-hatasi";
    puanHata.id = "puan-hata";
    puanHata.hidden = true;
    fs.append(legend, yildizKutusu, secim, puanHata);

    // Seçilen puana kadar olan yıldızlar dolu görünür; seçim metinle de yazılır (UI 9.1)
    yildizKutusu.addEventListener("change", (olay) => {
        const puan = Number(olay.target.value);
        etiketler.forEach((e, i) => e.classList.toggle("secili", i < puan));
        secim.textContent = `${puan} / 5 – ${PUAN_METNI[puan]}`;
        hataYaz(puanHata, null);
    });

    const yorumEtiket = document.createElement("label");
    yorumEtiket.className = "form-label mt-3";
    yorumEtiket.htmlFor = "yorum";
    yorumEtiket.textContent = "Yorumunuz (isteğe bağlı)";
    const yorum = document.createElement("textarea");
    yorum.className = "form-control";
    yorum.id = "yorum";
    yorum.rows = 4;
    yorum.maxLength = 1000;
    yorum.setAttribute("aria-describedby", "yorum-sayac yorum-hata");
    const sayac = document.createElement("p");
    sayac.className = "alan-ipucu";
    sayac.id = "yorum-sayac";
    sayac.setAttribute("aria-live", "polite");
    const yorumHata = document.createElement("p");
    yorumHata.className = "alan-hatasi";
    yorumHata.id = "yorum-hata";
    yorumHata.hidden = true;
    sayacBagla(yorum, sayac, 1000);

    kap.append(bilgi, fs, yorumEtiket, yorum, sayac, yorumHata);
    return { kap, ilkRadyo: yildizKutusu.querySelector("input"), yorum, puanHata, yorumHata };
}

async function degerlendirmePenceresi(k) {
    const f = degerlendirmeFormu(k.ad);
    const sonuc = await modalAc({
        baslik: "Ürünü değerlendir",
        icerik: f.kap,
        dugmeler: [{ metin: "Vazgeç", deger: "iptal" }, { metin: "Değerlendirmeyi Gönder", deger: "gonder", tur: "birincil" }],
        odakOgesi: f.ilkRadyo,
        gonderimOncesi: async () => {
            const secili = f.kap.querySelector("input[name=puan]:checked");
            if (!secili) {
                hataYaz(f.puanHata, "1 ile 5 arasında bir puan seçin.");
                f.ilkRadyo.focus();
                return false;
            }
            try {
                await degerlendir(guncel.id, k.urunId, { puan: Number(secili.value), yorum: f.yorum.value });
                return true;
            } catch (e) {
                if (e instanceof ApiHatasi && e.alanlar) {
                    hataYaz(f.puanHata, e.alanlar.puan);
                    hataYaz(f.yorumHata, e.alanlar.yorum);
                } else {
                    toast(e instanceof ApiHatasi ? e.message : MESAJLAR.genel, { tur: "hata" });
                }
                return false;
            }
        },
    });
    if (sonuc === "gonder") {
        toast("Değerlendirmeniz kaydedildi. Teşekkür ederiz!");
        await yenile();
    }
}

function degerlendirmeAlani(k, teslimEdildi) {
    const kap = document.createElement("div");
    if (!teslimEdildi) return kap;
    if (k.degerlendirme) {
        const d = k.degerlendirme;
        const satir = document.createElement("p");
        satir.className = "degerlendirmem";
        const etiket = document.createElement("span");
        etiket.textContent = "Değerlendirmeniz: ";
        satir.append(etiket, yildizlar(d.puan));
        if (d.yorum) {
            const y = document.createElement("q");
            y.textContent = d.yorum;
            satir.append(" ", y);
        }
        const sil = document.createElement("button");
        sil.type = "button";
        sil.className = "btn btn-sm btn-link text-danger";
        sil.textContent = "Değerlendirmeyi sil";
        sil.setAttribute("aria-label", `${k.ad} değerlendirmesini sil`);
        sil.addEventListener("click", async () => {
            const onay = await onayIste({
                baslik: "Değerlendirmeyi sil",
                mesaj: "Bu ürüne yaptığınız değerlendirme silinecek. Silinen değerlendirme geri getirilemez.",
                onay: "Sil",
                yikici: true,
            });
            if (!onay) return;
            try {
                await degerlendirmeSil(guncel.id, k.urunId);
                toast("Değerlendirmeniz silindi.");
                await yenile();
            } catch (e) {
                toast(e instanceof ApiHatasi ? e.message : MESAJLAR.genel, { tur: "hata" });
            }
        });
        kap.append(satir, sil);
    } else {
        const dugme = document.createElement("button");
        dugme.type = "button";
        dugme.className = "btn btn-sm btn-outline-primary";
        dugme.innerHTML = '<i class="bi bi-star" aria-hidden="true"></i> ';
        dugme.append(document.createTextNode("Değerlendir"));
        dugme.setAttribute("aria-label", `${k.ad} ürününü değerlendir`);
        dugme.addEventListener("click", () => degerlendirmePenceresi(k));
        kap.append(dugme);
    }
    return kap;
}

/* ---------- İade (FR-50 – FR-53) ---------- */

function iadeFormu(s) {
    const kap = document.createElement("div");
    kap.className = "pencere-formu";

    const giris = document.createElement("p");
    giris.textContent = `Sipariş #${s.id} için iade talebi oluşturuyorsunuz. Talebiniz kırtasiye tarafından incelenir.`;

    const fs = document.createElement("fieldset");
    fs.setAttribute("aria-describedby", "iade-urunler-hata");
    const legend = document.createElement("legend");
    legend.className = "form-label fw-semibold";
    legend.textContent = "İade edilecek ürünler";
    fs.append(legend);
    for (const k of s.kalemler) {
        const satir = document.createElement("div");
        satir.className = "form-check";
        const cb = document.createElement("input");
        cb.type = "checkbox";
        cb.className = "form-check-input";
        cb.id = `iade-urun-${k.urunId}`;
        cb.value = String(k.urunId);
        cb.checked = true;
        const l = document.createElement("label");
        l.className = "form-check-label";
        l.htmlFor = cb.id;
        l.textContent = `${k.ad} (${k.adet} adet, ${paraYaz(k.birimFiyat * k.adet)})`;
        satir.append(cb, l);
        fs.append(satir);
    }
    const urunHata = document.createElement("p");
    urunHata.className = "alan-hatasi";
    urunHata.id = "iade-urunler-hata";
    urunHata.hidden = true;
    fs.append(urunHata);

    const etiket = document.createElement("label");
    etiket.className = "form-label mt-3";
    etiket.htmlFor = "iade-neden";
    etiket.innerHTML = 'İade nedeni <span class="zorunlu" aria-hidden="true">*</span>';
    const neden = document.createElement("textarea");
    neden.className = "form-control";
    neden.id = "iade-neden";
    neden.rows = 4;
    neden.maxLength = 500;
    neden.required = true;
    neden.setAttribute("aria-describedby", "iade-neden-sayac iade-neden-hata");
    const sayac = document.createElement("p");
    sayac.className = "alan-ipucu";
    sayac.id = "iade-neden-sayac";
    sayac.setAttribute("aria-live", "polite");
    const nedenHata = document.createElement("p");
    nedenHata.className = "alan-hatasi";
    nedenHata.id = "iade-neden-hata";
    nedenHata.hidden = true;
    sayacBagla(neden, sayac, 500);

    const not = document.createElement("p");
    not.className = "guven-notu guven-notu--bilgi mt-3 mb-0";
    not.textContent = "Bir sipariş için yalnızca bir iade talebi oluşturabilirsiniz. En az 10 karakterle nedeninizi yazın.";

    kap.append(giris, fs, etiket, neden, sayac, nedenHata, not);
    return { kap, neden, urunHata, nedenHata };
}

async function iadePenceresi(s) {
    const f = iadeFormu(s);
    const sonuc = await modalAc({
        baslik: "İade talebi oluştur",
        icerik: f.kap,
        dugmeler: [{ metin: "Vazgeç", deger: "iptal" }, { metin: "İade Talebini Gönder", deger: "gonder", tur: "birincil" }],
        odakOgesi: f.neden,
        gonderimOncesi: async () => {
            const secilen = [...f.kap.querySelectorAll("input[type=checkbox]:checked")].map((c) => Number(c.value));
            const metin = f.neden.value.trim();
            hataYaz(f.urunHata, secilen.length ? null : "İade edilecek en az bir ürün seçin.");
            hataYaz(f.nedenHata, metin.length >= 10 ? null : "İade nedeni 10 ile 500 karakter arasında olmalıdır.");
            f.neden.setAttribute("aria-invalid", String(metin.length < 10));
            if (!secilen.length || metin.length < 10) {
                (metin.length < 10 ? f.neden : f.kap.querySelector("input[type=checkbox]")).focus();
                return false;
            }
            try {
                await iadeOlustur(s.id, { neden: metin, urunIdleri: secilen });
                return true;
            } catch (e) {
                if (e instanceof ApiHatasi && e.alanlar) {
                    hataYaz(f.urunHata, e.alanlar.iade_urunler);
                    hataYaz(f.nedenHata, e.alanlar.iade_neden);
                } else {
                    toast(e instanceof ApiHatasi ? e.message : MESAJLAR.genel, { tur: "hata" });
                }
                return false;
            }
        },
    });
    if (sonuc === "gonder") {
        toast("İade talebiniz alındı. Durumunu İade Taleplerim sayfasından takip edebilirsiniz.", {
            eylem: { metin: "İade Taleplerim", href: adres("iadeler") },
        });
        await yenile();
    }
}

function iadeAlaniniCiz(s) {
    const alanEl = $("iade-alani");
    const parcalar = [];
    if (s.iade) {
        const i = s.iade;
        const ust = document.createElement("p");
        ust.append(rozet(i.durum, iadeDurumSinifi(i.durum)), ` İade #${i.id} · ${tarihYaz(i.tarih)} · ${paraYaz(i.tutar)}`);
        const neden = document.createElement("p");
        neden.className = "text-secondary";
        neden.textContent = `Neden: ${i.neden}`;
        parcalar.push(ust, neden);
        if (i.durum === "Onaylandı") {
            const not = document.createElement("p");
            not.className = "guven-notu";
            not.textContent = "Ürünler kırtasiye stoğuna geri eklendi. İade tutarı ödeme yönteminize iade edilecek.";
            parcalar.push(not);
        }
        const link = document.createElement("a");
        link.href = adres("iadeler");
        link.textContent = "İade Taleplerim sayfasına git";
        parcalar.push(link);
    } else if (s.durum === "Teslim Edildi") {
        const p = document.createElement("p");
        p.textContent = "Teslim aldığınız ürünlerde bir sorun varsa iade talebi oluşturabilirsiniz.";
        const dugme = document.createElement("button");
        dugme.type = "button";
        dugme.className = "btn btn-outline-primary";
        dugme.textContent = "İade Talebi Oluştur";
        dugme.addEventListener("click", () => iadePenceresi(s));
        parcalar.push(p, dugme);
    } else {
        const p = document.createElement("p");
        p.className = "bos-not";
        p.textContent = "İade talebi, sipariş teslim edildikten sonra oluşturulabilir.";
        parcalar.push(p);
    }
    alanEl.replaceChildren(...parcalar);
}

/* ---------- Sayfa ---------- */

function ciz(s) {
    guncel = s;
    const baslik = $("siparis-baslik");
    baslik.dataset.sesliMetin = `Sipariş numarası ${s.id}`;
    const d = $("siparis-durumu");
    d.className = `rozet ${siparisDurumSinifi(s.durum)}`;
    d.textContent = s.durum;
    d.dataset.sesliMetin = `Durum: ${s.durum}`;
    $("siparis-tarihi").textContent = tarihYaz(s.tarih);
    $("siparis-kirtasiye").textContent = s.kirtasiye.ad;

    durumAdimlariniCiz(s);
    kargoyuCiz(s);

    $("odeme-yontemi").textContent = s.odeme.kartSon4 ? `${s.odeme.yontem} · ${s.odeme.kartSon4}` : s.odeme.yontem;
    $("odeme-durumu").textContent = s.odeme.durum;
    const t = s.teslimat;
    $("teslimat-adresi").textContent = [t.adSoyad, t.adres, `${t.ilce} / ${t.il} ${t.postaKodu ?? ""}`.trim()].filter(Boolean).join(", ");

    const teslim = s.durum === "Teslim Edildi";
    $("siparis-kalemleri").replaceChildren(...s.kalemler.map((k) => {
        const li = sablon("kalem-sablonu");
        gorselAyarla(alan(li, "gorsel"), k.gorsel, k.ad);
        alan(li, "ad").textContent = k.ad;
        alan(li, "adet").textContent = `${k.adet} adet × ${paraYaz(k.birimFiyat)}`;
        alan(li, "tutar").textContent = paraYaz(k.birimFiyat * k.adet);
        alan(li, "degerlendirme").replaceChildren(degerlendirmeAlani(k, teslim));
        return li;
    }));
    $("tutar-ara").textContent = paraYaz(s.araToplam);
    $("tutar-kargo").textContent = s.kargoUcreti === 0 ? "Ücretsiz" : paraYaz(s.kargoUcreti);
    const toplam = $("tutar-toplam");
    toplam.textContent = paraYaz(s.toplam);
    toplam.dataset.sesliMetin = `Toplam tutar ${sesliPara(s.toplam)}`;

    iadeAlaniniCiz(s);
    $("siparis-detay").hidden = false;
}

async function yenile() {
    ciz(await siparis(siparisId));
}

(async () => {
    try {
        await yenile();
        sesliOkuKur($("siparis-detay"), document.querySelector("[data-sesli-oku]"));
    } catch (e) {
        $("siparis-durum").replaceChildren(durumKutusu(e instanceof ApiHatasi && e.durum === 404
            ? { simge: "bi-receipt", baslik: "Sipariş bulunamadı", metin: e.message, eylem: { metin: "Siparişlerime dön", href: adres("siparisler") } }
            : { simge: "bi-wifi-off", baslik: "Sipariş yüklenemedi", metin: e instanceof ApiHatasi ? e.message : MESAJLAR.genel, eylem: { metin: "Tekrar Dene", tikla: () => location.reload() } }));
    }
})();
