# CampusStock

CampusStock, üniversite kampüslerindeki kırtasiye mağazalarının ürün ve stoklarını, öğrenci siparişlerini, iadelerini ve kullanıcılarını yönetmek için geliştirilen PHP tabanlı bir uygulamadır. Yönetim paneline ek olarak, öğrenci mağazaları, ürünleri ve Gel-Al siparişlerini kullanabilsin diye REST API uç noktaları sunar.

Uygulama MVC düzeninde yapılandırılmıştır. Yerel geliştirmede mock veriler ve SQLite/MySQL seçenekleri kullanılabilir; bulut verisi için Supabase REST API ve Supabase Auth entegrasyonu bulunur.

## Özellikler

- **Ürün ve stok yönetimi:** Ürün ve kategori kayıtları, stok giriş/çıkışları, kritik stok görünümü ve stok hareketleri.
- **Siparişler ve iadeler:** Panelde sipariş listesi, detay ve durum güncelleme (Hazırlanıyor → Teslim edildi vb.); öğrencinin teslim edilmiş siparişi için iade talebi ve kırtasiyenin onayı/reddi (onayda stok geri eklenir).
- **Kampüs ve mağazalar:** Üniversite ve kırtasiye şubelerini yönetme; API üzerinden mağaza ve ürün listelerine erişme.
- **Öğrenci siparişleri:** API üzerinden sipariş oluşturma, durum güncelleme ve Gel-Al kodunu doğrulama.
- **Öğrenci mağazası:** Öğrenciler kendi üniversitelerindeki kırtasiyelerin stoktaki ürünlerini görüntüleyip Gel-Al siparişi oluşturabilir.
- **Üyeler ve raporlama:** Kayıtlı öğrencilerin (üyelerin) listesi, günlük sipariş özeti, raporlar ve dışa aktarma.
- **Kullanıcı ve roller:** Yönetici, kırtasiye yöneticisi ve üye profilleri.
- **E-posta hesabı:** Supabase modunda e-posta/şifre ile giriş ve hesap sahibinin başlattığı e-posta değişikliği akışı.
- **JSON API:** Auth, üniversite, mağaza, ürün, kategori, sipariş, iade talebi, üye ve rapor uç noktaları. Ayrıntılar [API rehberinde](docs/api.md).

## Teknolojiler

- PHP 8.2+
- MVC düzeninde PHP uygulaması
- Supabase REST API ve Supabase Auth
- Yerel geliştirme için SQLite veya MySQL
- Bootstrap 5, Bootstrap Icons ve JavaScript

## Dosya Düzeni

```text
.
├── app/
│   ├── Config/          # Uygulama, yönlendirme ve veritabanı ayarları
│   ├── Controllers/     # Web ve Api denetleyicileri
│   ├── Core/            # Uygulama çekirdeği
│   ├── Helpers/         # Auth, CSRF ve görünüm yardımcıları
│   ├── Middleware/      # Ara katmanlar için ayrılmış klasör
│   ├── Models/          # Kullanıcı, ürün, sipariş ve diğer modeller
│   ├── Repositories/    # Veri erişim katmanı için ayrılmış klasör
│   ├── Services/        # Sipariş, iade, mock veri ve Supabase servisleri
│   └── Views/           # Yönetim paneli ve hesap görünümleri
├── database/
│   ├── seeders/         # Başlangıç verileri
│   ├── supabase/        # Supabase SQL betikleri
│   ├── install.php      # Yerel kurulum aracı
│   └── schema.sql       # Yerel veritabanı şeması
├── docs/                # API, gereksinim ve dosya rehberleri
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
- Yerel SQLite kullanımı için `pdo_sqlite`; MySQL için `pdo_mysql`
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

3. `.env` içinde `DB_CONNECTION` değerini `sqlite` veya `mysql` olarak ayarlayın. SQLite, yerel `database.sqlite` dosyasını kullanır. Bu dosya Git'te tutulmaz; yoksa ilk bağlantıda boş olarak oluşturulur. `mysql` veya `supabase` seçiliyken MySQL'e bağlanılamazsa da API token'ları ve siparişler için aynı SQLite dosyası kullanılır.

4. Geliştirme sunucusunu başlatın:

   ```bash
   php -S 127.0.0.1:8000 router.php
   ```

5. Tarayıcıda `http://127.0.0.1:8000/login` adresini açın.

### Supabase bağlantısı

1. `.env` içinde `DB_CONNECTION=supabase` seçin.
2. `SUPABASE_URL` alanına Supabase proje URL'sini girin; `/rest/v1/` eklemeyin.
3. `SUPABASE_SERVICE_KEY` alanına sunucuda saklanacak secret anahtarı girin. Bu anahtarı Git'e eklemeyin veya tarayıcıya göndermeyin.
4. Kullanıcı girişi Supabase Authentication'da oluşturulmuş e-posta ve şifreyle yapılır. Kullanıcı profil kaydının UUID'si Auth UUID'siyle eşleşmelidir.

E-posta değişikliği hesabın kendisi tarafından başlatılır ve yeni adresin doğrulanmasını gerektirir. `database/supabase/001_sync_auth_profile_email.sql`, Auth e-postası değişince profil e-postasını eşitleyen trigger kurulum betiğidir.

Stok giriş/çıkış için `database/supabase/004_fix_admin_stock_movement_type.sql` ve ardından `database/supabase/006_align_admin_movement_foreign_key.sql` betiklerini Supabase SQL Editor'da çalıştırın. Negatif stok, fiyat, sepet miktarı, sipariş kalemi ve ödeme tutarlarını engelleyen kontroller için `database/supabase/005_nonnegative_inventory_and_amounts.sql` betiğini de çalıştırın. Sipariş durum güncelleme ve iade akışı için `database/supabase/007_order_status_and_returns.sql` betiğini çalıştırın (yalnızca fonksiyon tanımlar; tablo değiştirmez).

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

## Dokümantasyon

- [API rehberi](docs/api.md)
- [Dosya ve klasör rehberi](docs/file-guide.md)
- [Gereksinimler](docs/requirements.md)
