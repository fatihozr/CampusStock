# CampusStock

CampusStock, üniversite kampüslerindeki kırtasiye mağazalarının ürün ve stoklarını, öğrenci siparişlerini, iadelerini ve kullanıcılarını yönetmek için geliştirilen PHP tabanlı bir uygulamadır. Yönetim paneline ek olarak, öğrenci mağazaları, ürünleri ve siparişleri (Gel-Al veya kargo) kullanabilsin diye REST API uç noktaları sunar.

Uygulama MVC düzeninde yapılandırılmıştır. Gerçek veri Supabase'te durur (Supabase REST API ve Supabase Auth). Supabase bağlantısı yokken uygulama yerel modda, oturumda tutulan örnek (mock) verilerle çalışır; yerel veritabanı (SQLite/MySQL) kullanılmaz.

## Özellikler

- **Ürün ve stok yönetimi:** Ürün ve kategori kayıtları, stok giriş/çıkışları, kritik stok görünümü ve stok hareketleri.
- **Siparişler ve iadeler:** Panelde sipariş listesi, detay ve durum güncelleme (Hazırlanıyor → Teslim edildi vb.); öğrencinin teslim edilmiş siparişi için iade talebi ve kırtasiyenin onayı/reddi (onayda stok geri eklenir).
- **Kampüs ve mağazalar:** Üniversite ve kırtasiye şubelerini yönetme; API üzerinden mağaza ve ürün listelerine erişme.
- **Öğrenci siparişleri:** API üzerinden Gel-Al veya kargolu sipariş oluşturma; KAdmin ve Genel Admin için sipariş durumu güncelleme (panel ve API).
- **Öğrenci mağazası:** Öğrenciler kendi üniversitelerindeki kırtasiyelerin stoktaki ürünlerini görüntüleyip sipariş verir; teslimat türünü (Gel-Al veya kargo) seçer. Kargo ücreti sunucuda belirlenir (49,90 TL, 500 TL ve üstü ücretsiz). Ödeme teslimde veya demo kartla yapılır; demo kartta yalnızca kart sahibi ve son 4 hane kaydedilir. Ürün bilgileri Sesli Oku ile dinlenebilir.
- **Üyeler ve raporlama:** Kayıtlı öğrencilerin (üyelerin) listesi, günlük sipariş özeti, raporlar ve dışa aktarma.
- **Kullanıcı ve roller:** Yönetici, kırtasiye yöneticisi ve üye profilleri.
- **E-posta hesabı:** Supabase modunda e-posta/şifre ile giriş ve hesap sahibinin başlattığı e-posta değişikliği akışı.
- **JSON API:** Auth, üniversite, mağaza, ürün, kategori, sipariş, iade talebi, üye ve rapor uç noktaları. Ayrıntılar [API rehberinde](docs/api.md).

## Teknolojiler

- PHP 8.2+
- MVC düzeninde PHP uygulaması
- Supabase REST API ve Supabase Auth
- Yerel geliştirme için örnek (mock) veri; kurulum gerekmez
- Bootstrap 5, Bootstrap Icons ve JavaScript

## Dosya Düzeni

```text
.
├── app/
│   ├── Config/          # Uygulama ve yönlendirme ayarları
│   ├── Controllers/     # Web ve Api denetleyicileri
│   ├── Core/            # Uygulama çekirdeği
│   ├── Helpers/         # Auth, CSRF ve görünüm yardımcıları
│   ├── Middleware/      # Ara katmanlar için ayrılmış klasör
│   ├── Models/          # Kullanıcı, ürün, sipariş ve diğer modeller
│   ├── Repositories/    # Veri erişim katmanı (arayüz + Supabase uygulaması)
│   ├── Services/        # Sipariş, iade, mock veri ve Supabase servisleri
│   └── Views/           # Yönetim paneli ve hesap görünümleri
├── database/
│   └── supabase/        # Supabase SQL betikleri (numaralı, sırayla çalıştırılır)
├── docs/                # API, gereksinim ve dosya rehberleri; ER diyagramı (er-diyagrami.drawio)
├── public/assets/       # CSS, JavaScript ve görseller
├── routes/web.php       # Web ve API rotaları
├── tests/               # Otomatik testler
├── .env.example         # Örnek yerel yapılandırma
├── index.php            # Uygulama giriş noktası
└── router.php           # PHP yerel sunucu yönlendiricisi
```

## Kurulum

### Gereksinimler

- PHP 8.2 veya üzeri
- Supabase bağlantısı için `curl` eklentisi (yoksa PHP akışlarıyla bağlanılır)
- Proje kökünde `.env` yapılandırma dosyası

### Yerel başlatma

1. Depoyu klonlayın:

   ```bash
   git clone https://github.com/fatihozr/CampusStock.git
   cd CampusStock
   ```

2. Örnek yapılandırmayı kopyalayın:

   ```powershell
   Copy-Item .env.example .env
   ```

3. Yerel mod için `.env` içinde `DB_CONNECTION=mock` bırakın. Bu modda ürün, sipariş, iade ve kullanıcı verisi oturumda tutulan örnek veridir; tarayıcı oturumu kapanınca sıfırlanır. API token girişi (`/api/v1/auth/login`) yalnızca Supabase modunda çalışır; yerel modda `503` döner, panele tarayıcıdan `/login` ile girilir.

4. Geliştirme sunucusunu başlatın:

   ```bash
   php -S 127.0.0.1:8000 router.php
   ```

5. Tarayıcıda `http://127.0.0.1:8000/login` adresini açın.

### Supabase bağlantısı

1. `.env` içinde `DB_CONNECTION=supabase` seçin.
2. `SUPABASE_URL` alanına Supabase proje URL'sini girin; `/rest/v1/` eklemeyin.
3. `SUPABASE_SERVICE_KEY` alanına sunucuda saklanacak secret anahtarı girin. Bu anahtarı Git'e eklemeyin veya tarayıcıya göndermeyin.
4. Kullanıcı girişi Supabase Authentication'da oluşturulmuş e-posta ve şifreyle yapılır. Kullanıcı profil kaydının UUID'si Auth UUID'siyle eşleşmelidir. API istemcileri `POST /api/v1/auth/login` ile Supabase Auth oturum token'ı alır (bkz. [API rehberi](docs/api.md)); token sunucuda saklanmaz.

E-posta değişikliği hesabın kendisi tarafından başlatılır ve yeni adresin doğrulanmasını gerektirir. `database/supabase/001_sync_auth_profile_email.sql`, Auth e-postası değişince profil e-postasını eşitleyen trigger kurulum betiğidir.

Stok giriş/çıkış için `database/supabase/004_fix_admin_stock_movement_type.sql` ve ardından `database/supabase/006_align_admin_movement_foreign_key.sql` betiklerini Supabase SQL Editor'da çalıştırın. Negatif stok, fiyat, sepet miktarı, sipariş kalemi ve ödeme tutarlarını engelleyen kontroller için `database/supabase/005_nonnegative_inventory_and_amounts.sql` betiğini de çalıştırın. Sipariş durum güncelleme ve iade akışı için `database/supabase/007_order_status_and_returns.sql` betiğini çalıştırın (yalnızca fonksiyon tanımlar; tablo değiştirmez). Teslimat türü (Gel-Al / kargo) ve sepetten atomik sipariş için `database/supabase/008_order_delivery_and_cart.sql` betiğini çalıştırın; 003'teki `campusstock_create_student_order` fonksiyonunu yeni imzayla değiştirir, tablo değiştirmez. Ardından demo kartta kart sahibi ve kartın son 4 hanesini ödeme kaydına yazmak için `database/supabase/009_order_card_details.sql` betiğini çalıştırın; 008'deki fonksiyonun yerine geçer, tablo değiştirmez. Son olarak `database/supabase/010_card_payment_status.sql` betiğini çalıştırın; demo kart ödemesinin durumunu `odeme_durumu_check`'e uyan `Ödendi` yapar (önceki `Simülasyon` değeri kısıtı ihlal ettiği için kartlı sipariş yazılamıyordu). Teslimde ödemeli siparişler 008'den itibaren çalışır; demo kartla sipariş için 009 ve 010 gerekir. Ardından `database/supabase/011_stock_quantity_only_via_movements.sql` betiğini çalıştırın: `stok.mevcut_miktar` artık yalnızca `stok_hareket` kaydıyla değişir; Table Editor dahil doğrudan güncelleme hata ile reddedilir, yeni stok satırı 0 ile başlar, stok satırı olmayan ürüne hareket yazılamaz. Tablo yapısı ve mevcut veri değişmez. Son olarak `database/supabase/012_order_status_updates_shipment.sql` betiğini çalıştırın: sipariş durumu değişince kargo kaydının durumu aynı işlemde güncellenir (Kargoya verildi, Teslim edildi; iptal `kargo_durumu_check` gereği `Teslim edilemedi` olarak yazılır), Gel-Al siparişi veritabanında da kargoya verilemez. Ardından `database/supabase/013_review_fixes_payment_shipment_stock.sql` betiğini çalıştırın: sipariş durumu ödeme kaydına yansır (teslimde `Ödendi`, ödenmiş siparişin iptalinde `İade edildi`), yeni kargo kaydı `Hazırlanıyor` ile başlar ve stok koruması yalnızca hareket trigger'ı içinden açılabilir.

## Yerel demo hesapları

Bu hesaplar yalnızca yerel mock modunda kullanılabilir. Supabase modunda Supabase Authentication'da tanımlı hesap bilgileriyle giriş yapın.

| Rol | E-posta | Şifre |
|---|---|---|
| Yönetici | `admin@campusstock.local` | `admin123` |
| Kırtasiye yöneticisi | `kadmin@campusstock.local` | `admin123` |
| Öğrenci | `ali.kaya@itu.edu.tr` | `admin123` |

## Testler

```bash
php tests/test_api_endpoints.php
```

Gerçek Supabase Auth'a karşı API token yaşam döngüsü (giriş, yenileme, çıkış sonrası token'ın reddedilmesi) elle kontrol edilir. Bir test hesabıyla, Supabase modunda:

```powershell
$env:CAMPUSSTOCK_TEST_EMAIL='test@ornek.com'; $env:CAMPUSSTOCK_TEST_PASSWORD='...'; php tests/supabase_auth_check.php
```

## Dokümantasyon

- [API rehberi](docs/api.md)
- [Dosya ve klasör rehberi](docs/file-guide.md)
- [Gereksinimler](docs/requirements.md)
