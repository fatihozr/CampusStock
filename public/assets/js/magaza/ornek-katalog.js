/**
 * Geliştirme kataloğu: veritabanı tablolarıyla aynı yapıda örnek kırtasiye, kategori,
 * ürün, stok ve değerlendirme kayıtları. Yalnızca veri.js okur; sayfalar bu dosyayı bilmez.
 *
 * Yapı (veritabanı karşılığı):
 *   KIRTASIYELER  → kirtasiye (kirtasiye_id, ad, adres, telefon, calisma_saatleri)
 *   KATEGORILER   → kategori (kategori_id, kategori_adi)
 *   URUNLER       → urun (urun_id, urun_adi, aciklama, gorsel_url, kategori_id)
 *   STOK          → stok (kirtasiye_id, urun_id, fiyat, mevcut_miktar)
 *   DEGERLENDIRMELER → siparis_detay (puan, yorum, yorum_tarihi)
 */

export const KIRTASIYELER = [
    {
        id: 101,
        ad: "Merkez Kampüs Kırtasiyesi",
        adres: "Rektörlük binası zemin kat",
        telefon: "0346 219 10 10",
        calismaSaatleri: "Hafta içi 08.30–19.00, Cumartesi 10.00–16.00",
    },
    {
        id: 102,
        ad: "Mühendislik Fakültesi Kırtasiyesi",
        adres: "Mühendislik Fakültesi B blok girişi",
        telefon: "0346 219 12 40",
        calismaSaatleri: "Hafta içi 08.00–17.30",
    },
    {
        id: 103,
        ad: "Kütüphane Kırtasiye Noktası",
        adres: "Merkez Kütüphane 1. kat",
        telefon: "0346 219 15 75",
        calismaSaatleri: "Her gün 09.00–21.00",
    },
];

export const KATEGORILER = [
    { id: 1, ad: "Kalem", gorsel: "kalem" },
    { id: 2, ad: "Defter", gorsel: "defter" },
    { id: 3, ad: "Çanta", gorsel: "canta" },
    { id: 4, ad: "Dosya ve Klasör", gorsel: "dosya" },
    { id: 5, ad: "Sanat Malzemeleri", gorsel: "sanat" },
    { id: 6, ad: "Ofis Malzemeleri", gorsel: "ofis" },
    { id: 7, ad: "Hesap Makinesi", gorsel: "hesap" },
];

export const URUNLER = [
    { id: 1, kategoriId: 1, ad: "Tükenmez Kalem Mavi 0,7 mm", aciklama: "Yağ bazlı mürekkep, kauçuk tutma yeri. Sınavlarda ve günlük not almada kesintisiz yazım." },
    { id: 2, kategoriId: 1, ad: "Uçlu Kalem 0,5 mm", aciklama: "Metal klipsli, silgili mekanik kurşun kalem. Teknik çizim ve ders notları için." },
    { id: 3, kategoriId: 1, ad: "Fosforlu Kalem 4'lü Set", aciklama: "Sarı, yeşil, pembe ve turuncu; kesik uçlu. Ders kitabı ve makale okumada vurgulama için." },
    { id: 4, kategoriId: 1, ad: "Kurşun Kalem HB 12'li", aciklama: "Kolay açılan ahşap gövde, kırılmaya dayanıklı uç. Optik form sınavlarına uygun." },
    { id: 5, kategoriId: 1, ad: "Jel Kalem Siyah 0,5 mm", aciklama: "Hızlı kuruyan jel mürekkep, akıcı ve ince yazım." },
    { id: 6, kategoriId: 2, ad: "A4 Spiralli Defter 120 Yaprak", aciklama: "Kareli, 80 g/m² kâğıt, sert kapak. Dört renkli bölüm ayracı ve perforajlı yapraklar." },
    { id: 7, kategoriId: 2, ad: "A5 Çizgili Defter 80 Yaprak", aciklama: "Dikişli cilt, çantada az yer kaplayan boyut. Ders ve laboratuvar notları için." },
    { id: 8, kategoriId: 2, ad: "Ajanda 2027 Haftalık", aciklama: "Haftalık plan sayfaları, akademik takvim ve not bölümü. Lastikli kapak." },
    { id: 9, kategoriId: 2, ad: "Not Kâğıdı Yapışkanlı 76×76", aciklama: "100 yapraklı, kolay sökülen ve iz bırakmayan yapışkanlı not kâğıdı." },
    { id: 10, kategoriId: 3, ad: "Laptop Sırt Çantası 15,6\"", aciklama: "Su itici kumaş, dolgulu laptop bölmesi, USB şarj çıkışı ve gizli cep." },
    { id: 11, kategoriId: 3, ad: "Kalemlik Fermuarlı Çift Bölmeli", aciklama: "Geniş iç hacim, yıkanabilir kumaş. Kalem, cetvel ve hesap makinesi sığar." },
    { id: 12, kategoriId: 4, ad: "Plastik Telli Dosya 10'lu", aciklama: "Şeffaf ön kapak, A4 boyut. Ödev ve rapor teslimleri için." },
    { id: 13, kategoriId: 4, ad: "Geniş Klasör A4", aciklama: "8 cm sırt, metal mekanizma, sırt etiketi. Dönem boyunca ders notlarını düzenler." },
    { id: 14, kategoriId: 4, ad: "Poşet Dosya 100'lü", aciklama: "Delikli, şeffaf, A4. Belgeleri klasörde katlanmadan saklar." },
    { id: 15, kategoriId: 5, ad: "Kuru Boya 24 Renk", aciklama: "Canlı renkler, kolay açılan yumuşak uç. Çizim ve tasarım dersleri için." },
    { id: 16, kategoriId: 5, ad: "Teknik Çizim Seti", aciklama: "Pergel, gönye, iletki ve cetvel; taşıma kutusunda. Mühendislik ve mimarlık derslerine uygun." },
    { id: 17, kategoriId: 5, ad: "Eskiz Defteri A4 100 g", aciklama: "Spiralli, 50 yaprak doku kâğıt. Kara kalem ve kuru boya için." },
    { id: 18, kategoriId: 5, ad: "Akrilik Boya 12 Renk", aciklama: "Tüp başına 12 ml, hızlı kuruyan, suyla inceltilebilir." },
    { id: 19, kategoriId: 6, ad: "Zımba ve 1000 Tel", aciklama: "20 sayfaya kadar zımbalar, metal gövde, yedek tel kutusuyla." },
    { id: 20, kategoriId: 6, ad: "Fotokopi Kâğıdı A4 500 Yaprak", aciklama: "80 g/m², yazıcı ve fotokopi makinesine uygun beyaz kâğıt." },
    { id: 21, kategoriId: 6, ad: "Makas 17 cm", aciklama: "Paslanmaz çelik bıçak, ergonomik plastik sap." },
    { id: 22, kategoriId: 7, ad: "Bilimsel Hesap Makinesi 252 Fonksiyon", aciklama: "İki satırlı ekran, istatistik ve trigonometri fonksiyonları. Sınavlarda kullanılabilir." },
    { id: 23, kategoriId: 7, ad: "Grafik Hesap Makinesi", aciklama: "Fonksiyon grafikleri, matris ve denklem çözümü. Şarj edilebilir pil." },
    { id: 24, kategoriId: 7, ad: "Masa Tipi Hesap Makinesi 12 Hane", aciklama: "Büyük tuşlar, güneş ve pil ile çalışır." },
];

/** kirtasiyeId → urunId → { fiyat, miktar }. Listede olmayan ürün o kırtasiyede satılmaz. */
export const STOK = {
    101: {
        1: { fiyat: 24.9, miktar: 120 }, 2: { fiyat: 89.9, miktar: 18 }, 3: { fiyat: 74.5, miktar: 3 },
        4: { fiyat: 59.9, miktar: 40 }, 5: { fiyat: 34.9, miktar: 0 }, 6: { fiyat: 149.9, miktar: 25 },
        7: { fiyat: 64.9, miktar: 2 }, 8: { fiyat: 219.0, miktar: 9 }, 9: { fiyat: 39.9, miktar: 60 },
        10: { fiyat: 1249.9, miktar: 4 }, 11: { fiyat: 189.0, miktar: 12 }, 12: { fiyat: 99.9, miktar: 30 },
        13: { fiyat: 129.9, miktar: 0 }, 14: { fiyat: 89.0, miktar: 15 }, 15: { fiyat: 179.9, miktar: 7 },
        16: { fiyat: 459.0, miktar: 1 }, 19: { fiyat: 279.0, miktar: 10 }, 20: { fiyat: 199.9, miktar: 50 },
        21: { fiyat: 69.9, miktar: 14 }, 22: { fiyat: 899.0, miktar: 6 }, 24: { fiyat: 349.0, miktar: 0 },
    },
    102: {
        1: { fiyat: 22.9, miktar: 80 }, 2: { fiyat: 84.9, miktar: 35 }, 4: { fiyat: 57.5, miktar: 22 },
        6: { fiyat: 144.9, miktar: 12 }, 7: { fiyat: 62.0, miktar: 30 }, 12: { fiyat: 97.5, miktar: 8 },
        16: { fiyat: 439.0, miktar: 11 }, 17: { fiyat: 119.9, miktar: 0 }, 19: { fiyat: 269.0, miktar: 4 },
        20: { fiyat: 194.9, miktar: 25 }, 22: { fiyat: 869.0, miktar: 15 }, 23: { fiyat: 4899.0, miktar: 2 },
    },
    103: {
        1: { fiyat: 25.9, miktar: 45 }, 3: { fiyat: 76.0, miktar: 20 }, 5: { fiyat: 36.9, miktar: 18 },
        6: { fiyat: 154.9, miktar: 0 }, 7: { fiyat: 66.9, miktar: 16 }, 8: { fiyat: 229.0, miktar: 3 },
        9: { fiyat: 41.5, miktar: 70 }, 11: { fiyat: 195.0, miktar: 6 }, 14: { fiyat: 92.0, miktar: 10 },
        15: { fiyat: 184.9, miktar: 9 }, 17: { fiyat: 124.9, miktar: 5 }, 18: { fiyat: 239.0, miktar: 4 },
        21: { fiyat: 72.0, miktar: 0 },
    },
};

/** urunId → değerlendirmeler. Ad, soyadın yalnızca ilk harfiyle gösterilir (UI 12). */
export const DEGERLENDIRMELER = {
    1: [
        { kullanici: "Ayşe K.", puan: 5, yorum: "Akıcı yazıyor, sınavda hiç sorun çıkarmadı.", tarih: "2026-10-28T10:15:00+03:00" },
        { kullanici: "Mehmet T.", puan: 4, yorum: "Fiyatına göre gayet iyi.", tarih: "2026-11-03T14:40:00+03:00" },
    ],
    6: [
        { kullanici: "Zeynep A.", puan: 5, yorum: "Kâğıdı kalın, mürekkep arkaya geçmiyor. Ayraçlar çok kullanışlı.", tarih: "2026-10-12T09:05:00+03:00" },
        { kullanici: "Emre Y.", puan: 4, yorum: "Spiral sağlam, kapak biraz ince olabilirdi.", tarih: "2026-10-30T16:20:00+03:00" },
        { kullanici: "Elif D.", puan: 4, yorum: "Kareli sayfalar mühendislik dersleri için ideal.", tarih: "2026-11-08T11:00:00+03:00" },
    ],
    10: [
        { kullanici: "Can B.", puan: 5, yorum: "15,6 inç laptopum rahat sığıyor, yağmurda içi ıslanmadı.", tarih: "2026-11-01T18:30:00+03:00" },
    ],
    22: [
        { kullanici: "Burak S.", puan: 5, yorum: "Sınavlarda izin verilen model, istatistik fonksiyonları yeterli.", tarih: "2026-10-20T13:10:00+03:00" },
        { kullanici: "Selin O.", puan: 3, yorum: "İyi ama tuşlar biraz sert.", tarih: "2026-11-05T12:00:00+03:00" },
    ],
};
