# Test raporu

Testler PHPUnit ile çalışır ve Supabase'e bağlanmaz (`tests/Repositories/` altındaki bellek içi depolar). Tüm kontroller: `composer check`.

## Son sonuç (12.12.2026)

| Kontrol | Sonuç |
|---|---|
| Söz dizimi (`composer lint`) | 184 dosya temiz |
| Biçim (`composer cs`, PSR-12) | Düzeltilecek dosya yok |
| Statik analiz (`composer stan`, seviye 5) | Hata yok |
| Testler (`composer test`) | 187 test, 266 doğrulama, hepsi geçti |

Yerel PHP 8.6'dır; proje 8.2+ hedefler. CI sonucu ayrıca kontrol edilmelidir.

## Ürün yönetimi senaryoları (`tests/Feature/ProductManagementTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Genel Admin kataloğa ürün ekler | Hiçbir kırtasiyede satışta değil, kritik stok sayılmaz |
| Başarılı | KAdmin fiyat ve açılış stoğuyla ürün ekler | Stok satırı ve `Giriş` hareketi oluşur |
| Başarılı | Katalogdan ekleme ve fiyat değişikliği | Fiyat güncellenir, stok değişmez |
| Hatalı girdi | Boş ad, olmayan kategori, eksi fiyat, küsuratlı stok | `422`, alan alan mesaj, kayıt yok |
| Hatalı girdi | Aynı adlı ürün (Türkçe I/ı dahil), zaten satışta olan ürün | `409` |
| Hatalı girdi | Görsel yerine metin dosyası, 2 MB üstü | `422`, depoya yazılmaz |
| Yetkisiz | Öğrenci, oturumsuz, başka kırtasiyenin yöneticisi | `403` (API'de oturumsuz `401`) |
| Kural | Ürünü ikinci kırtasiye de satıyor | KAdmin düzenleyemez, Genel Admin düzenler |
| Kural | Satışı veya stok hareketi olan ürünü silme | `409`, kayıt durur |
| API | `POST`, `PUT`, `DELETE` ve kırtasiye ürün uçları | `201`, `200`, `400`, `404` doğru döner |
| Ekran | Form ve katalog sayfası | PHP uyarısı yok, çıktı kaçışlı, alanlar role göre |

## Mağaza ve sepet senaryoları (`tests/Feature/CartApiTest.php`, `tests/Feature/ShopViewTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Ürünü sepete ekleme, aynı ürünü tekrar ekleme | `201`, adet 1 → 2 |
| Başarılı | Adedi 5 yapma, 0 yapma, ürünü çıkarma | `200`; toplam, teslimat tutarları ve `can_checkout` yanıtta |
| Hatalı girdi | Stoktan fazla adet | `422`, "Yetersiz stok" mesajı, sepete yazılmaz |
| Hatalı girdi | Eksik ürün, metin adet, eksi adet, kırtasiye yok, yolda geçersiz kimlik | `422` alan hatalarıyla, yolda `400` |
| Yetkisiz | Başka üniversitenin kırtasiyesi | `403` |
| Yetkisiz | Oturumsuz; KAdmin ve Genel Admin | `401`; `403` |
| Ekran | Afiş kaldırıldı; sepet şeridi, kalem şablonu ve sipariş penceresi çiziliyor | PHP uyarısı yok, gerekli kimlikler var |
| Ekran | Sepetteki ürünün kartında − adet +, olmayanda "Sepete ekle"; stok sınırında + kapalı | Formlar JS olmadan da `/shop/cart/*`'e gider |
| Ekran | `shop.js` sepeti yalnızca `api.js` ile değiştirir | `fetch` ve sayfa yenileme yok |

## Testlerin kapsamadıkları

- `015` betiğindeki veritabanı fonksiyonları ve Supabase Storage yüklemesi gerçek Supabase'de elle denenmelidir.
- Tarayıcı doğrulaması (`product-form.js`) için otomatik test yoktur.
- Mağazadaki tarayıcı davranışı (sayfanın kaymaması, sepet şeridinin telefonda panel olarak açılması, odak) elle denenmelidir; `shop.js` için yalnızca söz dizimi denetimi (`node --check`) yapıldı.
