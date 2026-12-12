# Test raporu

Testler PHPUnit ile çalışır ve Supabase'e bağlanmaz (`tests/Repositories/` altındaki bellek içi depolar). Tüm kontroller: `composer check`.

## Son sonuç (12.12.2026)

| Kontrol | Sonuç |
|---|---|
| Söz dizimi (`composer lint`) | 183 dosya temiz |
| Biçim (`composer cs`, PSR-12) | Düzeltilecek dosya yok |
| Statik analiz (`composer stan`, seviye 5) | Hata yok |
| Testler (`composer test`) | 182 test, 239 doğrulama, hepsi geçti |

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

## Testlerin kapsamadıkları

- `015` betiğindeki veritabanı fonksiyonları ve Supabase Storage yüklemesi gerçek Supabase'de elle denenmelidir.
- Tarayıcı doğrulaması (`product-form.js`) için otomatik test yoktur.
