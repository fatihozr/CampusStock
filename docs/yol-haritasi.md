# CampusStock yol haritası

Tarih: 12.12.2026. Durum: öneri; onaylanınca geçerli olur.

**Ürün:** Üniversiteler için kırtasiye sitesi. Bir üniversitede birden çok kırtasiye vardır; öğrenci online sipariş verir, kırtasiye yöneticisi kendi stoğunu, Genel Admin tüm sistemi yönetir.

## İlkeler

1. **Her aşama çalışan bir site bırakır.** Yarım özellik `main`'e girmez.
2. **Önce ortak parçalar, sonra ekranlar.** Aynı ekran iki kez yazılmaz.
3. **Erken yayınla.** Sunucu sorunları teslim haftasında değil başta çıkar.
4. **Ücretsiz katman yeterli.** Para ancak gerçek bir ihtiyaç doğarsa harcanır.
5. **Hazır şablon yok.** Tasarım projede yazılır; Bootstrap bileşen kütüphanesidir.
6. **Alan modeli dışına çıkmadan önce sorulur.**

## Aşamalar

| Sıra | Aşama | Kapsam | Veritabanı | Bitti sayılma ölçütü |
|---|---|---|---|---|
| 0 | Güvenlik ✔ | RLS ve dış erişimin kapatılması | 014 | Dışarıdan hiçbir tablo okunamıyor |
| 1 | Temel | Ortak sayfa düzeni ve bileşenler (menü, form, tablo, mesaj, boş durum); tek Bootstrap sürümü; CDN dosyalarında sabit sürüm ve bütünlük kontrolü; ilk canlı yayın | Yok | Canlı adreste giriş yapılabiliyor |
| 2 | Ürün ve stok | Ürün ekle, listele, düzenle, sil; kırtasiyeye ürün alma, fiyat, ilk stok; görsel yükleme; ürün API'si | Yeni fonksiyonlar, görsel deposu | Yeni bir ürün uçtan uca mağazada görünüyor |
| 3 | Mağaza | Üniversitedeki en düşük fiyat, satıcı listesi; yenilenmeyen sepet; sağda kırtasiyeye göre gruplu sepet; `- 1 +`; afişsiz liste; ayrı ödeme sayfası | Gerekirse fonksiyon | Telefonda ve masaüstünde sipariş tamamlanıyor |
| 4 | Kırtasiye başvurusu | Öğrenci formu (ayrı sayfa değil, aynı ekranda açılan pencere), Genel Admin onayı ve reddi, yönetici ataması; çoklu kırtasiye seçimi hatasının düzeltilmesi | Başvuru tablosu ve fonksiyonu | Onaylanan hesap kendi panelini görüyor |
| 5 | Paneller ✔ (main'e birleştirildi, 028d16d) | Genel Admin: üniversite, kırtasiye, stok hareketi süzme ve karşılaştırma. Kırtasiye: bugünkü siparişler, azalan stok, satış özeti | Yok | İki rol kendi işini menüden bulabiliyor |
| 6 | Sipariş ve teslimat ✔ (main'e birleşti, 8fe9aac) | Teslim koduyla sipariş bulma, kargo firması ve takip no, öğrenciye sipariş adımları, puan ve yorum | Gerekirse fonksiyon | Sipariş verilişten teslime izlenebiliyor |
| 7 | Sertleştirme ve teslim ✔ (`sertlestirme-teslim`) | Aşağıdaki açıkların kapatılması, erişilebilirlik ve hız turu, yedek, test raporu, sunum | Yok | Teslim kontrol listesi tamam; Render yayını 13.12.2026'da atlandı |

Her aşama ayrı bir dalda yapılır; küçük commit'lerle ilerlenir ve `composer check` geçmeden birleştirilmez.

### Önceki sıraya göre değişenler
- Ortak düzen ve bileşenler 4. sıradan 1. sıraya alındı; yeni ekranlar doğrudan bunların üstüne yazılır.
- Fiyat karşılaştırma mağaza aşamasıyla birleştirildi; kartlar ve sepet bir kez yapılır.
- Canlı yayın sondan başa alındı.

### Ürün merkezli mağaza (12.12.2026'da onaylandı, dal `urun-merkezli-magaza`)
Fiyat karşılaştırma isteği bu aşamaya dönüştü.
- `/shop` kampüsteki bütün ürünleri listeler. Kartta stokta olan en düşük fiyat ve o fiyatı veren kırtasiye görünür. "Sepete ekle" ürünü en ucuz kırtasiyeden ekler.
- `/shop/products/{id}` ürünü stokta tutan kırtasiyeleri fiyata göre artan sırada, fiyat ve stokla listeler. Stoğu 0 olan kırtasiye listede yer almaz.
- Sepet kırtasiyeye göre gruplanır. Tek onayla her kırtasiyeye ayrı sipariş oluşur ve ya hepsi oluşur ya hiçbiri (017, `campusstock_create_student_orders`). Teslimat ve ödeme yöntemi bütün sepet için tektir; kargo ücreti kırtasiye başına hesaplanır.
- Yeni tablo veya kolon yok: `sepet` tablosunda öğrenci başına tek satır vardır ve `sepet_urun` satırları zaten `kirtasiye_id` taşır. Aynı onaydan çıkan siparişler birbirine bağlanmaz.

### Yetişmezse
Sırayla şunlar çıkarılır: puan ve yorum, kargo takip bilgisi, panel karşılaştırma grafikleri. Güvenlik, ürün yönetimi, sipariş akışı, testler ve belgeler çıkarılmaz.

## Koddaki bilinen açıklar

| Açık | Aşama |
|---|---|
| Şifremi unuttum akışı yok | Ertelendi (13.12.2026 kararı; "planlanıyor") |
| Mağaza (`/shop`) ve panel ürün listesi sayfalanmıyor; katalog büyüdükçe `Product::getAll` tüm `urun`+`stok` okuyup PHP'de süzüyor | Bilinen sınır (hız turu, 13.12.2026); PostgREST `limit`/`offset` ayrı iş |
| Genel Admin panosu grafik için tüm `stok_hareket` okuyor; `/returns`, `/users`, `/customers` sayfalanmıyor | Bilinen sınır (hız turu); stok hareketleri sayfası zaten sayfalı |
| ~~Giriş sınırı ve CSP code-review düzeltmeleri~~ | Commit edildi (dosya kilidi, `release`, Cloudflare IP, `APP_URL` kökeni) |

## Kalite ölçütleri

| Alan | Ölçüt |
|---|---|
| Güvenlik | OWASP Top 10 gözden geçirilmiş; canlıda HTTPS ve `SESSION_SECURE=true`; yüklenen dosyada tür ve boyut denetimi; yeni tablolarda RLS |
| Erişilebilirlik | WCAG 2.2 AA hedefi: klavyeyle kullanım, yeterli karşıtlık, her alanda `label` |
| Uyumluluk | 375, 768 ve 1280 px genişlikte bozulma yok |
| Hız | Uzun listeler sayfalanır; görseller boyut sınırlıdır; bir sayfa aynı veriyi iki kez istemez |
| API | Tutarlı adresler, doğru yöntem ve durum kodları, sayfalama, güncel `docs/api.md` |
| Veri | Kısıtlar veritabanında; çok tablolu yazma tek fonksiyonda; teslimden önce yedek |
| Kod ve Git | `composer check` ve CI yeşil; anlamlı commit; gizli anahtar depoda yok |
| Belge | README ile sıfırdan kurulabiliyor; gereksinim belgesi uygulamayla uyumlu |

## Maliyet

Hedef aylık maliyet: **0 TL**. Sınırlar 12.12.2026'da arama sonuçlarından alındı; kullanmadan önce sağlayıcının sayfasından doğrulanmalı.

| İhtiyaç | Seçim | Sınır | Önlem |
|---|---|---|---|
| Veritabanı ve giriş | [Supabase ücretsiz](https://supabase.com/pricing) | 500 MB veritabanı, 1 GB dosya, 2 etkin proje; bir hafta az kullanılırsa duraklatılır | Sunumdan önce panelden kontrol et; otomatik yedeğe güvenme |
| Sunucu | [Render ücretsiz](https://render.com/docs/free) (Docker ile PHP) | 15 dakika istek gelmezse uyur, uyanması yaklaşık 1 dakika; diskteki dosyalar kalıcı değil | Görseller Supabase'de tutulur; sunumdan önce siteyi aç |
| Yedek plan | Bilgisayarda `php -S` | İnternet yine gerekir (Supabase) | Sunum öncesi denenir |
| Alan adı, ödeme altyapısı | Alınmaz | Ödeme demo kalır | — |

Render'da oturumlar diskte tutulduğu için sunucu yeniden başlayınca kullanıcılar yeniden giriş yapar.

## Ders ölçütleriyle eşleşme

| Ölçüt (puan) | Aşama |
|---|---|
| Gereksinim (10) | Her aşamada `requirements.md` |
| Arayüz (10), Frontend (10) | 1, 3, 5, 7 |
| Backend (15), Veritabanı (15) | 2, 4, 6 |
| API (10) | 2, sonra her yeni kaynakta |
| Güvenlik (10) | 0, 7 ve her aşama |
| Git (5), Test (5) | Her aşama; test raporu 2'de açılır |
| Dağıtım ve belge (5) | 1, 7 |
| Sunum (5) | Her aşama sonunda kod anlatımı, 7 |

Güncel eksik listesi: [degerlendirme-kontrol-listesi.md](degerlendirme-kontrol-listesi.md).
