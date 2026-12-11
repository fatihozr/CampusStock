# Dosya ve Klasör Rehberi

Bu rehber, CampusStock'un güncel MVC yapısını ve ana bileşenlerin sorumluluklarını açıklar.

## Proje kökü

- `index.php`: Uygulamanın ana giriş noktası; yapılandırmayı yükler ve rotaları çalıştırır.
- `router.php`: PHP'nin yerel geliştirme sunucusunda istekleri uygulamaya yönlendirir.
- `.env.example`: Yerel ve Supabase bağlantıları için örnek ayarlar.
- `composer.json`: PHP sürümü ve PSR-4 autoload tanımı.

## `app/`

### `Config/`

- `App.php`: Ortam değişkenlerini ve uygulama ayarlarını yükler.
- `Router.php`: Web ve API rotalarını kaydeder ve istekleri yönlendirir.

### `Controllers/`

Web ekranlarının isteklerini karşılayan denetleyiciler `Controllers/` altında; JSON API denetleyicileri `Controllers/Api/` altındadır.

Öne çıkan web denetleyicileri:

- `AuthController.php`, `AccountController.php`: Giriş/çıkış ve hesap e-postası işlemleri.
- `DashboardController.php`: Yönetim paneli.
- `StockController.php`, `CategoryController.php`: Ürün, stok ve kategori ekranları.
- `OrderController.php`, `ReturnController.php`: Panelde öğrenci siparişleri (liste, detay, durum güncelleme) ve iade talepleri (onay/ret).
- `CustomerController.php`, `StoreController.php`, `UserController.php`: Üye listesi (salt okunur), mağaza ve kullanıcı yönetimi.
- `ReportController.php`: Rapor ekranları ve dışa aktarma.

`Controllers/Api/` içindeki denetleyiciler auth, üniversite, mağaza, ürün, kategori, sipariş (iade talebi dahil), üye ve rapor API'lerini sunar. Endpoint listesi için [API rehberine](api.md) bakın.

### Diğer uygulama katmanları

- `Core/`: Hata yakalayıcı (`ErrorHandler.php`).
- `Middleware/`: İstek ara katmanları için ayrılmış klasör.
- `Enums/`: Sipariş (`OrderStatus`) ve iade (`ReturnStatus`) durumları; değerler Supabase CHECK kurallarıyla aynıdır.
- `Helpers/`: Oturum doğrulama, CSRF (`Csrf` belirteç üretir; `CsrfGuard` router'da durum değiştiren her isteği doğrular), doğrulama, işlemi yapan kullanıcı (`Actor`), yönlendirme ve görünüm gibi ortak yardımcılar.
- `Models/`: Ürün, sipariş, sipariş özetleri (`OrderSummary`, dashboard ve raporlar için), iade, kullanıcı, rol, üye (`Customer`), mağaza, üniversite ve benzeri alan modelleri.
- `Repositories/`: Veri erişim katmanı için ayrılmış klasör.
- `Services/`: Sipariş oluşturma (`OrderService`), sipariş durum geçişleri (`OrderStatusService`), iade kuralları (`ReturnService`), API girişi (`ApiAuthService`: Supabase Auth token'ı verir, yeniler, kapatır; `BearerAuth`: Bearer token'ın tek doğrulama noktası; `AuthServer` / `SupabaseAuthServer`: Supabase Auth bağlantısı), mock veri yönetimi ve Supabase istemcisi.
- `Views/`: PHP arayüz şablonları; `auth/`, `account/`, `dashboard/`, `orders/`, `returns/`, `stock/`, `report/`, `shop/` gibi alan klasörleri ve ortak `partials/` içerir.

## `database/`

- `supabase/`: Supabase veritabanı betikleri. `001_sync_auth_profile_email.sql`, Auth e-postasındaki değişiklikleri profil tablolarına eşitleyen trigger'ı kurar; `007_order_status_and_returns.sql` sipariş durum geçişleri ve iade talebi/onayı RPC'lerini tanımlar.

## Diğer klasörler

- `docs/`: API, gereksinim ve proje rehberleri. `er-diyagrami.drawio` alan modelinin (ER diyagramı) tek kopyasıdır.
- `public/assets/`: Tarayıcıda kullanılan stil, JavaScript ve görseller.
- `routes/web.php`: Web rotaları ve `/api/v1` JSON API rotaları.
- `tests/`: Otomatik test paketi (`test_api_endpoints.php`) ve gerçek Supabase Auth'a karşı elle çalıştırılan API token kontrolü (`supabase_auth_check.php`).
- `storage/`: Uygulama günlükleri ve yüklemeler için dizin.

## Yapılandırma notları

- `DB_CONNECTION=supabase`, Supabase REST API/Auth bağlantısını etkinleştirir. Başka her değer (örnekte `mock`) yerel moddur: veri `MockDataService`'ten gelir, API token girişi `503` döner. Yerel veritabanı (SQLite/MySQL) yoktur.
- `SUPABASE_SERVICE_KEY` yalnızca sunucu tarafında ve `.env` içinde tutulmalıdır; kaynak koda veya tarayıcıya eklenmemelidir.
- Yerel mock kullanıcıları yalnızca Supabase entegrasyonu etkin değilken kullanılır.
