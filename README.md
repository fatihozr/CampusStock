# CampusStock

CampusStock, üniversite kampüslerindeki kırtasiye mağazalarının ürün ve stoklarını, öğrenci siparişlerini, iadelerini ve kullanıcılarını yönetmek için geliştirilen PHP tabanlı bir uygulamadır. Yönetim paneline ek olarak, öğrenci mağazaları, ürünleri ve siparişleri (Gel-Al veya kargo) kullanabilsin diye REST API uç noktaları sunar.

Uygulama MVC düzeninde yapılandırılmıştır. Gerçek veri Supabase'te durur (Supabase REST API ve Supabase Auth). Uygulama yalnızca Supabase ile çalışır: `.env` içinde `SUPABASE_URL`, `SUPABASE_SERVICE_KEY` veya `APP_KEY` yoksa açılmaz ve hangi ayarın eksik olduğunu söyleyen bir sayfa gösterir. Yerel veritabanı (SQLite/MySQL) ve örnek veri modu yoktur.

## Özellikler

- **Ürün ve stok yönetimi:** Ürün ve kategori kayıtları, stok giriş/çıkışları, kritik stok görünümü ve stok hareketleri.
- **Siparişler ve iadeler:** Panelde sipariş listesi, detay ve durum güncelleme (Hazırlanıyor → Teslim edildi vb.); öğrencinin teslim edilmiş siparişi için iade talebi ve kırtasiyenin onayı/reddi (onayda stok geri eklenir).
- **Kampüs ve mağazalar:** Üniversite ve kırtasiye şubelerini yönetme; API üzerinden mağaza ve ürün listelerine erişme.
- **Öğrenci siparişleri:** API üzerinden Gel-Al veya kargolu sipariş oluşturma; KAdmin ve Genel Admin için sipariş durumu güncelleme (panel ve API).
- **Öğrenci mağazası:** Öğrenciler kendi üniversitelerindeki kırtasiyelerin stoktaki ürünlerini görüntüleyip sipariş verir; teslimat türünü (Gel-Al veya kargo) seçer. Kargo ücreti sunucuda belirlenir (49,90 TL, 500 TL ve üstü ücretsiz). Ödeme teslimde veya demo kartla yapılır; demo kartta yalnızca kart sahibi ve son 4 hane kaydedilir. Ürün bilgileri Sesli Oku ile dinlenebilir.
- **Üyeler ve raporlama:** Kayıtlı öğrencilerin (üyelerin) listesi, günlük sipariş özeti, raporlar ve dışa aktarma.
- **Kullanıcı ve roller:** Yönetici, kırtasiye yöneticisi ve üye profilleri.
- **E-posta hesabı:** Supabase Auth ile e-posta/şifre girişi ve hesap sahibinin başlattığı e-posta değişikliği akışı.
- **JSON API:** Auth, üniversite, mağaza, ürün, kategori, sipariş, iade talebi, üye ve rapor uç noktaları. Ayrıntılar [API rehberinde](docs/api.md).

## Teknolojiler

- PHP 8.2+
- MVC düzeninde PHP uygulaması
- Supabase REST API ve Supabase Auth
- Testler için bellek içi repository'ler (Supabase'e bağlanmaz)
- Bootstrap 5, Bootstrap Icons ve JavaScript

## Dosya Düzeni

```text
.
├── app/
│   ├── Config/          # Uygulama ve yönlendirme ayarları
│   ├── Controllers/     # Web ve Api denetleyicileri
│   ├── Core/            # Uygulama çekirdeği
│   ├── Helpers/         # Auth, CSRF ve görünüm yardımcıları
│   ├── Models/          # Kullanıcı, ürün, sipariş ve diğer modeller
│   ├── Repositories/    # Veri erişim katmanı (arayüz + Supabase uygulaması)
│   ├── Services/        # Sipariş, iade, API girişi ve Supabase servisleri
│   └── Views/           # Yönetim paneli ve hesap görünümleri
├── database/
│   └── supabase/        # Supabase SQL betikleri (numaralı, sırayla çalıştırılır)
├── docs/                # API, gereksinim ve dosya rehberleri; ER diyagramı (er-diyagrami.drawio)
├── public/assets/       # CSS, JavaScript ve görseller
├── routes/web.php       # Web ve API rotaları
├── tests/               # Otomatik testler
├── .env.example         # Örnek yerel yapılandırma
├── Dockerfile           # Canlı yayın imajı (PHP 8.2 + Apache)
├── render.yaml          # Render Blueprint (ücretsiz web servisi)
├── index.php            # Uygulama giriş noktası
└── router.php           # PHP yerel sunucu yönlendiricisi
```

## Kurulum

### Gereksinimler

- PHP 8.2 veya üzeri
- Supabase bağlantısı için `curl` eklentisi (yoksa PHP akışlarıyla bağlanılır)
- Proje kökünde `.env` yapılandırma dosyası
- Testler ve kontrol araçları için [Composer](https://getcomposer.org/) 2. Uygulamayı çalıştırmak için gerekmez: `vendor/` yoksa `index.php` sınıfları kendisi yükler. `composer install` paketleri açmak için PHP'nin `zip` eklentisini (ya da `unzip`/7-Zip) ister. Windows'ta "The zip extension and unzip/7z commands are both missing" hatası alınırsa `php.ini` içinde `extension=zip` satırının başındaki `;` kaldırılır.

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

3. `.env` içindeki Supabase ayarlarını doldurun (bkz. [Supabase bağlantısı](#supabase-bağlantısı)) ve `APP_KEY` için rastgele bir değer üretin:
   ```bash
   php -r "echo bin2hex(random_bytes(32));"
   ```
   `APP_KEY` Gel-Al teslim kodlarını imzalar (en az 32 karakter; Git'e eklenmez). Değiştirilirse önceden verilen teslim kodları geçersiz olur. Ayarlar eksikse uygulama açılmaz.

4. Geliştirme sunucusunu başlatın:

   ```bash
   php -S 127.0.0.1:8000 router.php
   ```

5. Tarayıcıda `http://127.0.0.1:8000/` adresini açın: herkese açık ana sayfa gelir; giriş `/login`, kayıt `/register` adresindedir.

### Supabase bağlantısı

1. `SUPABASE_URL` alanına Supabase proje URL'sini girin; `/rest/v1/` eklemeyin.
2. `SUPABASE_SERVICE_KEY` alanına sunucuda saklanacak secret anahtarı girin. Bu anahtarı Git'e eklemeyin veya tarayıcıya göndermeyin.
3. Kullanıcı girişi Supabase Authentication'da oluşturulmuş e-posta ve şifreyle yapılır. Kullanıcı profil kaydının UUID'si Auth UUID'siyle eşleşmelidir. API istemcileri `POST /api/v1/auth/login` ile Supabase Auth oturum token'ı alır (bkz. [API rehberi](docs/api.md)); token sunucuda saklanmaz.

E-posta değişikliği hesabın kendisi tarafından başlatılır ve yeni adresin doğrulanmasını gerektirir. `database/supabase/001_sync_auth_profile_email.sql`, Auth e-postası değişince profil e-postasını eşitleyen trigger kurulum betiğidir.

Stok giriş/çıkış için `database/supabase/004_fix_admin_stock_movement_type.sql` ve ardından `database/supabase/006_align_admin_movement_foreign_key.sql` betiklerini Supabase SQL Editor'da çalıştırın. Negatif stok, fiyat, sepet miktarı, sipariş kalemi ve ödeme tutarlarını engelleyen kontroller için `database/supabase/005_nonnegative_inventory_and_amounts.sql` betiğini de çalıştırın. Sipariş durum güncelleme ve iade akışı için `database/supabase/007_order_status_and_returns.sql` betiğini çalıştırın (yalnızca fonksiyon tanımlar; tablo değiştirmez). Teslimat türü (Gel-Al / kargo) ve sepetten atomik sipariş için `database/supabase/008_order_delivery_and_cart.sql` betiğini çalıştırın; 003'teki `campusstock_create_student_order` fonksiyonunu yeni imzayla değiştirir, tablo değiştirmez. Ardından demo kartta kart sahibi ve kartın son 4 hanesini ödeme kaydına yazmak için `database/supabase/009_order_card_details.sql` betiğini çalıştırın; 008'deki fonksiyonun yerine geçer, tablo değiştirmez. Son olarak `database/supabase/010_card_payment_status.sql` betiğini çalıştırın; demo kart ödemesinin durumunu `odeme_durumu_check`'e uyan `Ödendi` yapar (önceki `Simülasyon` değeri kısıtı ihlal ettiği için kartlı sipariş yazılamıyordu). Teslimde ödemeli siparişler 008'den itibaren çalışır; demo kartla sipariş için 009 ve 010 gerekir. Ardından `database/supabase/011_stock_quantity_only_via_movements.sql` betiğini çalıştırın: `stok.mevcut_miktar` artık yalnızca `stok_hareket` kaydıyla değişir; Table Editor dahil doğrudan güncelleme hata ile reddedilir, yeni stok satırı 0 ile başlar, stok satırı olmayan ürüne hareket yazılamaz. Tablo yapısı ve mevcut veri değişmez. Son olarak `database/supabase/012_order_status_updates_shipment.sql` betiğini çalıştırın: sipariş durumu değişince kargo kaydının durumu aynı işlemde güncellenir (Kargoya verildi, Teslim edildi; iptal `kargo_durumu_check` gereği `Teslim edilemedi` olarak yazılır), Gel-Al siparişi veritabanında da kargoya verilemez. Ardından `database/supabase/013_review_fixes_payment_shipment_stock.sql` betiğini çalıştırın: sipariş durumu ödeme kaydına yansır (teslimde `Ödendi`, ödenmiş siparişin iptalinde `İade edildi`), yeni kargo kaydı `Hazırlanıyor` ile başlar ve stok koruması yalnızca hareket trigger'ı içinden açılabilir. Son olarak `database/supabase/014_enable_rls_revoke_public_access.sql` betiğini çalıştırın: `public` şemasındaki bütün tablolarda Row Level Security açılır ve `anon` ile `authenticated` rollerinin tablo, görünüm ve dizi yetkileri geri alınır. Uygulama `service_role` anahtarıyla çalıştığı için politika gerekmez. Sonradan eklenen her tablonun betiği kendi `enable row level security` satırını içermelidir. Ürün ekleme, silme ve ürün görselleri için `database/supabase/015_product_catalog_management.sql` betiğini de çalıştırın: ürün işlemlerini tek işlemde yapan fonksiyonları ve `urun-gorselleri` dosya deposunu oluşturur; tablo yapısı değişmez. Kırtasiye başvurularının onayı için `database/supabase/016_store_application_approval.sql` betiğini çalıştırın: onaylanan başvuruda kırtasiyeyi, yönetici kaydını ve kırtasiye atamasını tek işlemde yazan fonksiyonu tanımlar; tablo yapısı değişmez. Başvuruların kendisi şimdilik Supabase'de değil, sunucuda `storage/applications/store-applications.json` dosyasında tutulur (klasör ilk başvuruda oluşturulur; web'den sunulmaz ve git'e girmez). Sunucu diski kalıcı değilse bu dosya yeniden başlatmada silinir. Çok kırtasiyeli sepetten tek onayla sipariş için `database/supabase/017_multi_store_checkout.sql` betiğini çalıştırın. Bu betik `campusstock_create_student_orders` fonksiyonunu tanımlar. Fonksiyon sepetteki her kırtasiye için ayrı sipariş yazar ve biri başarısız olursa hiçbiri yazılmaz; tablo yapısı değişmez. Betik çalıştırılmadan mağazada sipariş verilemez. Kargolu siparişi kargo firması ve takip numarasıyla kargoya vermek için `database/supabase/018_ship_order_with_tracking.sql` betiğini çalıştırın: `campusstock_ship_order` fonksiyonu kargo bilgisini yazar ve siparişi aynı işlemde "Kargoya verildi" yapar; durum fonksiyonu artık kargo bilgisi olmadan kargoya vermeyi ve kargolu siparişi kargoya vermeden teslim etmeyi reddeder. Tablo yapısı değişmez. Betik çalıştırılmadan panelde sipariş kargoya verilemez. Son olarak `database/supabase/019_postal_code_normalization.sql` betiğini çalıştırın (önce Supabase yedeği alın): posta kodu il ve ilçeyi belirlediği için bu bağımlılığı `posta_kodu` tablosuna ayırır (3NF), `kullanici.il` ve `kullanici.ilce` sütunlarını kaldırır ve `kullanici.zipcode`'u ona yabancı anahtar yapar. Aynı posta kodu için farklı il/ilçe yazılmış kayıt varsa betik hiçbir şeyi değiştirmeden hatayla durur ve düzeltilecek kayıtları söyler. Betik çalıştırılmadan uygulama `il`/`ilce` sütunlarını bulamaz: kayıt ve kargolu sipariş adresi çalışmaz.

### Canlı yayın (Render)

Depoda bir `Dockerfile` (PHP 8.2 ve Apache) ile bir `render.yaml` bulunur. Render'ın ücretsiz web servisi bu dosyalarla siteyi HTTPS üzerinden yayınlar. Apache proje kökündeki `.htaccess` kurallarını uygular: yerelde `router.php` ne yapıyorsa canlıda da aynısı olur.

1. [Render](https://render.com) hesabıyla GitHub'a bağlanın. **New → Blueprint** ile bu depoyu seçin. Render `render.yaml` dosyasını okur ve `campusstock` adında bir web servisi önerir.
2. Gizli değerleri panelde girin. Bunlar depoya ve imaja yazılmaz:
   - `SUPABASE_URL`, `SUPABASE_SERVICE_KEY`: yerel `.env` dosyasındaki değerler.
   - `APP_KEY`: yerel `.env` dosyasındaki değerin aynısı. Farklı olursa yerelde verilen teslim kodları canlıda geçmez.
   - `APP_URL`: Render'ın verdiği adres, örneğin `https://campusstock.onrender.com`. Sonunda `/` olmaz. `/robots.txt` ve `/sitemap.xml` adresleri de buradan üretilir; boş bırakılırsa site haritası 404 döner.
3. `SESSION_SECURE=true` ve `TRUST_PROXY=true` dosyada hazır gelir. İlki oturum çerezini yalnızca HTTPS'te gönderir ve HSTS başlığını açar. İkincisi giriş denemesi sınırının, Render'ın vekil sunucusu yerine gerçek istemci IP'sini görmesini sağlar. IP, Cloudflare'in yazdığı `CF-Connecting-IP` başlığından okunur. `TRUST_PROXY` yalnızca Cloudflare arkasında açılmalıdır. İlk kurulumdan sonra aynı hesaba farklı ağlardan girilerek bu ayarın çalıştığı doğrulanmalıdır.
4. Kurulum bitince `https://<adres>/api/health` adresi `{"durum":"çalışıyor",...}` döndürmelidir. Ayar eksikse site 503 ve eksik ayarın adını gösterir.

Ücretsiz katmanın sınırları:
- Servis 15 dakika istek gelmezse uyur; ilk istekte uyanması yaklaşık 1 dakika sürer. Sunumdan önce siteyi bir kez açın.
- Disk kalıcı değildir. Oturumlar, giriş denemesi sayaçları ve `storage/applications/` altındaki kırtasiye başvuruları yeniden başlatmada silinir. Ürün görselleri Supabase Storage'da olduğu için kaybolmaz.

Render kullanılamazsa yedek plan şudur: aynı imaj Docker'ı olan herhangi bir sunucuda `docker build -t campusstock .` ve `docker run -p 8080:8080 --env-file .env campusstock` ile çalıştırılabilir, ya da yerel başlatma adımları izlenir.

### Veritabanı yedeği

Supabase ücretsiz planında indirilebilir otomatik yedek bulunmaz. Teslimden ve sunumdan önce elle yedek alın. Bağlantı adresi Supabase panelinde **Connect → Session pooler** altındadır. Şifre adreste değil, komut sorduğunda girilir:

```bash
pg_dump "postgresql://postgres.<proje-kimliği>@aws-0-<bölge>.pooler.supabase.com:5432/postgres" \
  --schema=public --no-owner --no-privileges -f yedek-$(date +%Y%m%d).sql
```

Yedek dosyası kişisel veri içerir. Depoya eklenmez ve paylaşılmaz. Geri yükleme için boş bir Supabase projesinde SQL Editor kullanılır ya da `psql -f yedek-....sql` çalıştırılır. Ardından `database/supabase/` altındaki fonksiyon betikleri sırayla yeniden çalıştırılır.

## Testler

```bash
composer install
composer test     # PHPUnit
composer check    # söz dizimi (lint), PHP-CS-Fixer, PHPStan ve PHPUnit
```

Testler `tests/Feature/` altındadır ve Supabase'e bağlanmaz; veri `tests/Repositories/` altındaki bellek içi repository'lerden gelir. Biçim hatalarını düzeltmek için `composer cs-fix` kullanılır. Sunucuya kurulumda geliştirme araçları yüklenmez: `composer install --no-dev` (aksi halde `index.php` test sınıflarını ve PHPUnit dosyalarını da otomatik yükleyebilir). GitHub Actions (`.github/workflows/ci.yml`) her push ve pull request'te PHP 8.2 ve 8.6 üzerinde aynı kontrolleri çalıştırır; PHP-CS-Fixer ve PHPStan yalnızca 8.2'de çalışır (PHP-CS-Fixer 8.6'yı henüz resmi olarak desteklemiyor).

Gerçek Supabase Auth'a karşı API token yaşam döngüsü (giriş, yenileme, çıkış sonrası token'ın reddedilmesi) elle kontrol edilir. Bir test hesabıyla:

```powershell
$env:CAMPUSSTOCK_TEST_EMAIL='test@ornek.com'; $env:CAMPUSSTOCK_TEST_PASSWORD='...'; php tests/supabase_auth_check.php
```

## Dokümantasyon

- [API rehberi](docs/api.md)
- [Dosya ve klasör rehberi](docs/file-guide.md)
- [Gereksinimler](docs/requirements.md)
