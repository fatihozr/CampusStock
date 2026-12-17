# Dosya ve Klasör Rehberi

Bu rehber, CampusStock'un güncel MVC yapısını ve ana bileşenlerin sorumluluklarını açıklar.

## Proje kökü

- `index.php`: Uygulamanın ana giriş noktası; yapılandırmayı yükler ve rotaları çalıştırır.
- `router.php`: PHP'nin yerel geliştirme sunucusunda istekleri uygulamaya yönlendirir.
- `Dockerfile`, `.dockerignore`, `render.yaml`: Canlı yayın. İmaj PHP 8.2 ve Apache kullanır; `.htaccess` kuralları canlıda `router.php`'nin yerini tutar. Gizli ayarlar imaja girmez, Render panelinde ortam değişkeni olarak verilir (README, "Canlı yayın").
- `.env.example`: Yerel ve Supabase bağlantıları için örnek ayarlar.
- `composer.json`: PHP sürümü, PSR-4 autoload, geliştirme araçları (PHPUnit, PHPStan, PHP-CS-Fixer) ve `composer test` / `lint` / `cs` / `cs-fix` / `stan` / `check` betikleri.
- `phpunit.xml.dist`, `phpstan.neon.dist`, `.php-cs-fixer.dist.php`: Test, statik analiz (seviye 5) ve PSR-12 biçim ayarları. Önbellekler `storage/cache/` altına yazılır.
- `bin/lint.php`: Tüm PHP dosyalarını `php -l` ile denetler (`composer lint`); yalnızca komut satırından çalışır.
- `.github/workflows/ci.yml`: GitHub Actions; her push ve pull request'te PHP 8.2 ve 8.6 üzerinde lint ve PHPUnit, 8.2'de ayrıca PHP-CS-Fixer ve PHPStan.

## `app/`

### `Config/`

- `App.php`: Ortam değişkenlerini ve uygulama ayarlarını yükler.
- `Router.php`: Web ve API rotalarını kaydeder ve istekleri yönlendirir.

### `Controllers/`

Web ekranlarının isteklerini karşılayan denetleyiciler `Controllers/` altında; JSON API denetleyicileri `Controllers/Api/` altındadır.

Öne çıkan web denetleyicileri:

- `HomeController.php`: Herkese açık ana sayfa (`GET /`): tanıtım, nasıl çalışır, roller ve kırtasiyesi olan kampüsler. Veri `HomeService`'ten gelir; liste yüklenemezse sayfa kısa bir uyarıyla açılır. Aydınlatma metni (`GET /kvkk`) ve arama motoru dosyaları da buradadır: `GET /robots.txt` ve `GET /sitemap.xml` adreslerini `APP_URL`'den üretir (görünümleri `home/robots.php`, `home/sitemap.php`); kökte statik kopyaları yoktur.
- `AuthController.php`, `AccountController.php`: Giriş/çıkış ve hesap e-postası işlemleri.
- `DashboardController.php`: Yönetim paneli.
- `StockController.php`: Ürün listesi, ürün detayı ve stok hareketleri; yalnızca KAdmin stok giriş/çıkışı yapar.
- `ProductController.php`: Ürün ekleme, düzenleme, silme, katalogdan kırtasiyeye ekleme ve fiyat değiştirme ekranları.
- `CategoryController.php`: Kategori ekranı; Genel Admin kategori ekler ve düzenler.
- `OrderController.php`, `ReturnController.php`: Panelde öğrenci siparişleri (liste, detay, durum güncelleme) ve iade talepleri (onay/ret).
- `CustomerController.php`, `StoreController.php`, `UserController.php`: Üye listesi (salt okunur), üniversite ve kırtasiye yönetimi (Genel Admin ekler ve düzenler), kullanıcı yönetimi. Kategori, üniversite ve kırtasiye formlarının ortak flash/403 akışı `HandlesCatalogWrites` trait'indedir.
- `ReportController.php`: Rapor ekranları ve dışa aktarma.
- `ShopController.php`: Öğrenci mağazası (`/shop`): kırtasiye seçimi, sepet, sipariş verme ve stok anlık görüntüsü. İnce bir katmandır; kurallar `ShopService`'tedir.
- `StoreApplicationController.php`: Kırtasiye başvurusu. Öğrenci `/store-application` sayfasında başvurur ve bekleyen başvurusunu geri çeker; Genel Admin `/store-applications` sayfasında onaylar veya gerekçesiyle reddeder. Kurallar `StoreApplicationService`'tedir.

`Controllers/Api/` içindeki denetleyiciler auth, üniversite, mağaza, ürün, kategori, öğrenci sepeti, kırtasiye başvurusu, sipariş (iade talebi dahil), üye ve rapor API'lerini sunar. Endpoint listesi için [API rehberine](api.md) bakın.

### Diğer uygulama katmanları

- `Core/`: Hata yakalayıcı (`ErrorHandler.php`).
- `Enums/`: Sipariş (`OrderStatus`) ve iade (`ReturnStatus`) durumları (değerler Supabase CHECK kurallarıyla aynı); teslimat türü ve kargo ücreti kuralı (`DeliveryType`: Gel-Al / kargo, 49,90 TL, 500 TL ve üstü ücretsiz); ödeme yöntemi (`PaymentMethod`: teslimde ödeme / demo kart); kargo firmaları (`ShippingCarrier`). `OrderStatus::studentSteps` öğrenciye gösterilen sipariş adımlarını verir.
- `Helpers/`: Oturum doğrulama, CSRF (`Csrf` belirteç üretir; `CsrfGuard` router'da durum değiştiren her isteği doğrular), doğrulama, işlemi yapan kullanıcı ve yetkilerin tek kontrol noktaları (`Actor::canManageOrders` sipariş/iade, `Actor::canAdjustStock` stok hareketi, `Actor::canManageCatalog` kategori/üniversite/kırtasiye tanımları), yönlendirme ve görünüm gibi ortak yardımcılar.
- `Models/`: Ürün, sipariş, sipariş özetleri (`OrderSummary`, dashboard ve raporlar için), iade, kullanıcı, rol, üye (`Customer`), mağaza, üniversite ve benzeri alan modelleri.
- `Repositories/`: Veri erişim katmanı. Her varlık için arayüz (ör. `ProductRepository`) ve Supabase uygulaması (`SupabaseProductRepository`); `Repositories` tek erişim noktasıdır. Stok hareketi listesinin süzgeci `StockMovementFilter` değer nesnesiyle taşınır; bağlı kaydı olan satırın silinmesi `RecordInUse` ile bildirilir. Kırtasiye başvuruları şimdilik Supabase'de değil, `FileStoreApplicationRepository` ile `storage/applications/` altındaki geçici bir JSON dosyasında tutulur (web'den sunulmaz, git'e girmez); başvuru tablosu açılınca yalnızca bu sınıfın Supabase karşılığı yazılır. Testlerdeki bellek içi uygulamalar `tests/Repositories/` altındadır.
- `Services/`: Öğrenci mağazası kuralları (`ShopService`: kırtasiye yetkisi, sepet, sipariş verme, teslimat seçenekleri), sipariş oluşturma (`OrderService`: fiyat ve stok yalnızca stok tablosundan, kargo ücreti, demo kart bilgisi), sipariş durum geçişleri, Gel-Al teslimi ve kargoya verme (`OrderStatusService`; teslim kodunu imzalayan ve doğrulayan `PickupCode`, form alan hataları için `InvalidInput`), ürün puanı ve yorumu (`ReviewService`), iade kuralları (`ReturnService`), pano özetleri, Genel Admin için kırtasiye karşılaştırması, KAdmin için bugünkü siparişler ve en çok satanlar, genel arama (`DashboardService`), ana sayfadaki kampüs ve kırtasiye listesi (`HomeService`: salt okunur; vergi no gibi iç bilgiler taşınmaz), stok ekranı ve elle stok hareketi (`StockService`), stok hareketi süzme ve sayfalama (`StockMovementService`; geçersiz süzgeç için `InvalidFilter`), kategori, üniversite ve kırtasiye ekleme, düzenleme ve silme (`CatalogService`: yetki yalnızca Genel Admin, doğrulama, tekillik; ret için `CatalogRejected`), ürün kataloğu (`ProductCatalogService`: yetki, doğrulama, görsel denetimi, silme kuralı), kırtasiye başvurusu (`StoreApplicationService`: öğrenci başvurur, Genel Admin onaylar veya reddeder, onayda öğrenci KAdmin olur), hesap işlemleri (`AccountService`: üniversite seçimi, e-posta değişikliği), öğrenci kaydı (`RegistrationService`, ret için `RegistrationRejected`), API'de kırtasiye/üniversite erişimi (`StoreAccessService`), API girişi (`ApiAuthService`: Supabase Auth token'ı verir, yeniler, kapatır; `BearerAuth`: Bearer token'ın tek doğrulama noktası; `AuthServer` / `SupabaseAuthServer`: Supabase Auth bağlantısı; e-posta değişikliği de buradan) ve Supabase istemcisi (`SupabaseClient::missingSettings`: açılış için eksik ayarlar; `APP_KEY` eksikse `PickupCode::missingSettings` de açılışı durdurur).
- `Views/`: PHP arayüz şablonları; `home/` (herkese açık ana sayfa), `auth/`, `account/`, `dashboard/`, `orders/`, `returns/`, `stock/`, `report/`, `shop/` gibi alan klasörleri ve ortak `partials/` içerir. `shop/index.php` bölümleri `shop/partials/` altındadır (kırtasiye seçimi, sağdaki sepet şeridi, sepet satırı, sipariş penceresi, ürün listesi, ürün kartı, telefonda sepet düğmesi). Panelde `dashboard/partials/` (KPI kartları, son hareketler, kritik stoklar, kırtasiye karşılaştırması, bugünkü siparişler, en çok satanlar), `user/partials/` (kullanıcı tablosu, rol matrisi, kullanıcı ve silme pencereleri) ve `stores/partials/` (üniversite ve kırtasiye ekleme/düzenleme pencereleri) aynı düzendedir. Kırtasiye başvurusunun öğrenci formu ve Genel Admin listesi `store-applications/` altındadır. `orders/pickup.php` teslim kodu sayfasıdır; kargo formu `orders/partials/ship-form.php`'dedir. Öğrencinin "Siparişlerim" kartlarının parçaları `account/partials/` altındadır (sipariş adımları, teslimat bilgisi, ürün satırı ve iade, puan ve yorum formu); ürün sayfasındaki değerlendirmeler `shop/partials/product-reviews.php`'dedir. Bütün sayfalar tek iskeleti kullanır: `partials/header.php` (`<head>`, CDN dosyaları sabit sürüm ve SRI ile, atlama bağlantısı) ve `partials/scripts.php` (betikler ve kapanış; panelde `partials/footer.php` onu çağırır). Sayfaya özel stil ve modüller `$pageStyles` / `$pageModules` ile yüklenir; Chart.js yalnızca `$pageNeedsCharts` veren sayfada gelir. Sayfa gövdesini `partials/page-start.php` açar, `partials/page-end.php` kapatır: öğrenciye üst çubuklu düzen (`partials/student-topbar.php`: Mağaza, Siparişlerim, hesap menüsü; kenar menü yok), KAdmin ve Genel Admin'e navbar ve kenar menülü panel düzeni çizilir. Öğrencinin panosu yoktur; girişten sonra mağazaya gider (`Auth::homePath()`). Yalnızca `errors/500.php` ve `errors/csrf.php` bilerek bağımsızdır. Ortak bileşenler: `partials/flash.php` (başarı/hata mesajı), `partials/page-header.php` (sayfa başlığı), `partials/empty-state.php` (boş durum), `partials/status-badge.php` (sipariş, iade ve başvuru durumu rozeti; renk anlama göre), `partials/pagination.php` (sayfalama; sorguyu korur, tek sayfada çizilmez).

## `database/`

- `supabase/`: Supabase veritabanı betikleri. `001_sync_auth_profile_email.sql`, Auth e-postasındaki değişiklikleri profil tablolarına eşitleyen trigger'ı kurar; `007_order_status_and_returns.sql` sipariş durum geçişleri ve iade talebi/onayı RPC'lerini tanımlar; `008_order_delivery_and_cart.sql`, onun yerine geçen `009_order_card_details.sql` ve demo kart ödeme durumunu düzelten `010_card_payment_status.sql` öğrenci siparişini (fiyat stoktan, kargo kaydı, sepet temizliği, demo kartta kart sahibi ve son 4 hane) tek işlemde yazan `campusstock_create_student_order` RPC'sini tanımlar. `012_order_status_updates_shipment.sql` sipariş durum geçişini kargo kaydına, `013_review_fixes_payment_shipment_stock.sql` ödeme kaydına da yansıtır; `011_stock_quantity_only_via_movements.sql` stok miktarının yalnızca `stok_hareket` üzerinden değişmesini veritabanında zorunlu kılar. `014_enable_rls_revoke_public_access.sql` bütün tablolarda RLS'i açar ve `anon`/`authenticated` yetkilerini geri alır. `015_product_catalog_management.sql` ürün ekleme, satışa açma ve silme fonksiyonlarını ve ürün görseli deposunu oluşturur. `016_store_application_approval.sql` onaylanan kırtasiye başvurusunda kırtasiyeyi, yöneticiyi ve atamayı tek işlemde yazar. `017_multi_store_checkout.sql` sepetten çok kırtasiyeli siparişi, `018_ship_order_with_tracking.sql` kargo firması ve takip numarasıyla kargoya vermeyi tek işlemde yapar. Numaralı betikler sırayla çalıştırılır ve değiştirilmez.

## Diğer klasörler

- `docs/`: API, gereksinim ve proje rehberleri. `er-diyagrami.drawio` alan modelinin (ER diyagramı) tek kopyasıdır.
- `public/assets/`: Tarayıcıda kullanılan stil, JavaScript ve görseller.
  - `js/api.js`: Sunucuya giden her isteğin geçtiği tek fonksiyon (CSRF başlığı, hata mesajları).
  - `js/shop.js`: Mağaza sayfası (ES modülü): sepet işlemleri `/api/v1/cart` ile sayfa yenilenmeden (kart düğmeleri, sepet şeridi, sipariş penceresindeki tutarlar), arama/süzme, 15 saniyede bir stok yenileme, teslimat/ödeme seçimi.
  - `js/sesli-oku.js` ve `app/Views/partials/sesli-oku.php`: Sesli Oku; tarayıcının Türkçe sesiyle `data-sesli` işaretli öğeleri okur (mağazada ürün adı, fiyatı, stoğu).
  - `js/app.js`: Panelin ortak davranışları (ES modülü; `partials/footer.php` her panel sayfasında yükler): kenar çubuğu, genel arama, tema, `<form data-confirm>` onayı, `<select data-auto-submit>`.
  - `js/theme-init.js`: Kayıtlı koyu temayı sayfa çizilmeden uygular; `<head>` içinde modül olmadan yüklenir.
  - Sayfa modülleri: `js/dashboard.js` (pano sayacı ve grafikleri; veri canvas'ın `data-labels`/`data-values` özniteliklerinde), `js/users.js` (kullanıcı ekleme/düzenleme/silme pencereleri), `js/products.js` (hızlı stok giriş/çıkış penceresi), `js/product-form.js` (ürün formu doğrulaması), `js/store-application.js` (kırtasiye başvuru formu doğrulaması), `js/catalog.js` (kategori, üniversite ve kırtasiye pencereleri: aynı form ekleme ve düzenleme için), `js/login.js`, `js/print.js`, `js/register.js`.
  - `css/shop.css`: Mağaza sayfasının stilleri. `css/student.css` öğrenci sayfalarının ortak düzeni ve üst çubuğudur. `css/auth.css` kayıt sayfasının, `css/login.css` giriş sayfasının, `css/print.css` yazdırılabilir raporun, `css/home.css` herkese açık ana sayfanın stilidir.
  - View'larda inline `<style>`, gövdeli `<script>` ve `on*` işleyicisi yoktur (test bunu denetler); tek istisna `partials/footer.php`'deki importmap'tir.
- `routes/web.php`: Web rotaları ve `/api/v1` JSON API rotaları.
- `tests/`: PHPUnit test paketi. Testler `Feature/` altında bölüm başına bir sınıftır; ortak kurulum `TestCase.php` (her testten önce bellek içi repository'leri ve oturumu sıfırlar), başlangıç `bootstrap.php`, sahte Auth sunucusu ve yardımcılar `Support/`, bellek içi repository'ler `Repositories/` altındadır. `supabase_auth_check.php` gerçek Supabase Auth'a karşı elle çalıştırılan API token kontrolüdür.
- `storage/`: Uygulama günlükleri ve yüklemeler için dizin.

## Yapılandırma notları

- Uygulama yalnızca Supabase ile çalışır: `SUPABASE_URL` ve `SUPABASE_SERVICE_KEY` zorunludur; eksikse `index.php` uygulamayı açmaz (503 ve eksik ayarın adı). `DB_CONNECTION` artık okunmaz. Yerel veritabanı (SQLite/MySQL) ve yerel mod yoktur.
- `SUPABASE_SERVICE_KEY` yalnızca sunucu tarafında ve `.env` içinde tutulmalıdır; kaynak koda veya tarayıcıya eklenmemelidir.
- Testler Supabase'e bağlanmaz: `tests/Repositories/` altındaki bellek içi repository'ler ve ortak tohum veri (`InMemoryData`) kullanılır.