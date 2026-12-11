# 📋 CampusStock — Gereksinim Analizi & Vize Sunum Dokümanı

> Bu doküman, **İnternet Programlama** dersi `Vize Uygulama.pdf` (16 slaytlık yapı) ve `Proje değerlendirme ölçütleri (1).pdf` (100 puanlık rubrik) esas alınarak hazırlanmıştır.

---

## 1. Proje Ekibi & GitHub Adresi
* **Depo Sahibi & Tasarım:** Fatih Özer (`fatihozr`)
* **Geliştirme & Backend / Mimari:** Ahmet Burak İşleyen (`zeldasprt`)
* **GitHub Deposu:** https://github.com/fatihozr/CampusStock
* **Aktif Geliştirme Dalı & PR:** `feature/stok-satis-sistemi` ([Pull Request #1](https://github.com/fatihozr/CampusStock/pull/1))

---

## 2. Proje Adı, Amacı ve Özeti
* **Proje Adı:** **CampusStock** — Üniversiteye Özel Kırtasiye Sipariş ve Stok Yönetim Platformu
* **Projenin Amacı:** Üniversite öğrencilerinin yalnızca kendi üniversitelerindeki kampüs kırtasiyelerinden ürün seçip sipariş verebilmesini, kırtasiye yöneticilerinin ise stok takibi, kategori yönetimi, sipariş durumu ve iade süreçlerini tek bir web yönetim panelinden yönetebilmesini sağlamak.
* **Proje Özeti:** PHP 8.2+ (MVC & RESTful API) tabanlı, çift yönlendiricili (`routes/web.php` + GitHub `config/routes.php`), Supabase (REST API + Auth) veri katmanına ve Supabase kapalıyken oturum tabanlı MOCK veriye sahip, Bootstrap 5.3 + Vanilla JS arayüzlü tam kapsamlı bir kırtasiye yönetim platformudur.

---

## 3. Kullanılan Teknolojiler
* **Backend:** PHP 8.2+, PSR-4 Autoloading, MVC + Service Layer (`OrderService`, `OrderStatusService`, `ReturnService`, `MockDataService`)
* **Frontend:** HTML5 (Semantik + WCAG 2.2 AA), CSS3 (Özel Tasarım Sistemi + Dark/Light Tema + `prefers-reduced-motion`), Vanilla JavaScript (`Fetch API`, `SweetAlert2`, `Chart.js`, `TomSelect`, `QRCode.js`), Bootstrap 5.3
* **Veritabanı Tasarımı:** `docs/er-diyagrami.drawio` ER Diyagramı (Supabase şeması; yerel mod için `MockDataService`)
* **Güvenlik:** `bcrypt` (`password_hash`/`password_verify`), CSRF Token (`App\Helpers\Csrf`), XSS koruması (`htmlspecialchars`), HttpOnly/SameSite çerezler, OWASP HTTP başlıkları, Bearer Token API kimlik doğrulama

---

## 4. Veriye Dayalı Gereksinimler (10 Adet)
1. **Üniversite Verisi:** `id`, `ad`, `il`, `adres`, `telefon` bilgileri tutulmalıdır.
2. **Kırtasiye Şube Verisi:** `id`, `universite_id`, `ad`, `adres`, `telefon`, `vergi_no`, `calisma_saatleri` kaydedilmelidir.
3. **Kullanıcı & Yönetici Verisi:** `id`, `ad`, `soyad`, `email`, `sifre (hash)`, `telefon`, `rol` ve adres alt alanları (`il`, `ilce`, `sokak`, `mahalle`, `zip_code`) saklanmalıdır.
4. **Kategori Verisi:** Kırtasiye ürünlerini gruplamak için `id`, `ad` ve ürün sayısı tutulmalıdır.
5. **Ürün & Stok Verisi:** Ürün için `urun_id`, `kategori_id`, `urun_adi`, `aciklama`, `gorsel_url`; stok (kırtasiye × ürün) için `fiyat` ve `mevcut_miktar` saklanmalıdır.
6. **Stok Hareket Verisi:** Her giriş/çıkış/satış/iade için `tarih`, `miktar`, `hareket_tipi`, `prev_stock`, `next_stock`, `aciklama` kayıtları tutulmalıdır.
7. **Sepet Verisi:** `id`, `kullanici_id`, `toplam_tutar`, `olusturma_tarihi` ve sepetteki ürün adetleri saklanmalıdır.
8. **Sipariş & Sipariş Detayı Verisi:** `id`, `siparis_no`, `kullanici_id`, `kirtasiye_id`, `durum`, `toplam_tutar`, ürün kalemleri, `puan` ve `yorum` tutulmalıdır.
9. **Ödeme & Kargo Verisi:** `odeme_yontemi`, `odeme_durumu`, `kargo_firmasi`, `takip_no`, `kargo_ucreti` takip edilmelidir.
10. **İade Verisi:** `id`, `siparis_id`, `neden`, `tarih`, `durum`, `iade_tutari` kayıt altına alınmalıdır.

---

## 5. İşleve Dayalı Gereksinimler (10 Adet)
1. Kullanıcılar güvenli giriş/çıkış yapabilmeli ve rolüne göre yetkilendirilmelidir.
2. Yöneticiler yeni kırtasiye ürünü ekleyebilmeli, güncelleyebilmeli ve silebilmelidir (CRUD).
3. Arama kutusu ile ürün saniyeler içinde bulunabilmelidir.
4. Kritik stok seviyesinin altına düşen ürünler sistem tarafından otomatik işaretlenip bildirim üretmelidir.
5. Öğrenci sepetinde fiyat, miktar ve sepet toplamı Supabase stok kayıtlarından sunucuda hesaplanmalıdır.
6. Sipariş verildiğinde ürün stoğu düşmeli ve stok hareketi kaydedilmelidir; sipariş durumu yalnızca izinli geçişlerle değişmelidir.
7. Öğrenci teslim edilmiş siparişindeki bir ürün satırı için iade talebi açabilmeli; kırtasiye onayladığında ürün stoğu geri yüklenmelidir.
8. Üniversite ve kampüs kırtasiye şubeleri yönetim panelinden eklenip listelenebilmelidir.
9. Üye ve müşteri kayıtları adres detaylarıyla (il, ilçe, mahalle, sokak, zip) yönetilebilmelidir.
10. Harici frontend/mobil istemciler için RESTful JSON API (`GET`, `POST`, `PUT`, `DELETE`) ve CORS desteği sunulmalıdır.

---

## 6. Örnek Fonksiyonlar (5 Adet)
1. `OrderService::createOrder()` — Öğrenci siparişini Supabase stok fiyatlarıyla oluşturur ve stoğu atomik olarak düşer.
2. `OrderStatusService::changeStatus()` — Sipariş durumunu izinli geçişlere göre değiştirir; iptalde stoğu geri ekler.
3. `ReturnService::createRequest()` / `approve()` — Öğrencinin iade talebini doğrular; onayda stoğu atomik olarak geri ekler.
4. `Product::adjustStock()` — Ürün stoğunu artırır/azaltır ve `StockMovement` denetim kaydını oluşturur.
5. `Auth::hasPermission()` / `Csrf::verify()` — Kullanıcının rol yetkisini ve form güvenliğini doğrular.

---

## 7. Örnek Kullanıcı Senaryoları (5 Adet)
1. **Sipariş teslimi:** KAdmin `/orders` ekranında siparişi açar ve durumunu Hazırlanıyor → Teslim edildi olarak günceller.
2. **Kritik Stok Uyarısı & Girişi:** Yönetici üst bardaki bildirim zilinde kritik stok uyarısını görür, `/products?tab=critical` sayfasına gider ve "Stok Girişi" modalından stok ekler.
3. **Öğrenci iadesi:** Öğrenci `/account/orders` sayfasında teslim edilmiş siparişin ürün satırından iade talebi açar; KAdmin `/returns` sayfasından talebi onaylar ve ürün stoğa geri döner.
4. **Kampüs Şubesi Ekleme:** Genel Admin `/stores` sayfasından yeni üniversite ve kırtasiye şubesi tanımlar.
5. **Harici Frontend API Girişi:** React/mobil istemci `POST /api/v1/auth/login` ile Bearer token alır ve `GET /api/v1/stores/1/products` ile ürünleri çeker.

---

## 8. Kullanıcı Rolleri ve Yetkiler
* **Genel Admin (`admin`):** Tüm üniversiteler, kırtasiyeler, kullanıcılar, roller, raporlar ve stok işlemleri üzerinde tam yetki.
* **Kırtasiye Yöneticisi (`kadmin`):** Bağlı olduğu kırtasiyenin ürünlerini, stok giriş/çıkışlarını, siparişlerini (durum güncelleme) ve iade taleplerini yönetir.
* **Üye / Öğrenci (`uye`):** Kendi üniversitesindeki kırtasiyeleri görüntüler, sepet oluşturur, sipariş verir ve iade/değerlendirme yapar.

---

## 9. İstemci Mimarisi, Backend İletişimi ve Doğrulama
* **Routing:** Web ve `/api/v1/*` rotaları `routes/web.php`'de tanımlanır ve `app/Config/Router.php` üzerinden yönetilir.
* **Backend İletişimi:** İstemci `fetch()` ile JSON gönderir; sunucu standart HTTP durum kodları (`200`, `201`, `400`, `401`, `404`, `405`, `422`) ve UTF-8 JSON yanıtı döner.
* **Doğrulama:** İstemci tarafında HTML5 + Bootstrap `.needs-validation`, sunucu tarafında ise CSRF token, zorunlu alan kontrolü, sayısal sınır ve tip doğrulaması yapılır.

---

## 10. Backend UML Sınıf ve Fonksiyon Diyagramı

Aşağıdaki UML sınıf diyagramı, CampusStock backend mimarisindeki tüm katmanları (**Core/Config/Helpers**, **Services**, **Models** ve **Controllers**) ve bu sınıfların gerçek fonksiyon imzalarını göstermektedir.

### 10.1 Çekirdek Altyapı, Güvenlik & Servis Katmanı (Core, Helpers, Services)

```mermaid
classDiagram
    class App {
        -array config
        +init() void
        +get(string key, mixed default) mixed
        -loadEnv() void
    }

    class ConfigRouter {
        -array routes
        +get(string path, callable handler) void
        +post(string path, callable handler) void
        +put(string path, callable handler) void
        +delete(string path, callable handler) void
        +options(string path, callable handler) void
        +dispatch() void
    }

    class Auth {
        +init() void
        +check() bool
        +user() array
        +login(array user, bool remember) void
        +logout() void
        +requireAuth() void
        +requireGuest() void
        +hasPermission(string module) bool
        +isAdmin() bool
        +isManager() bool
        +hasRole(string roles) bool
        +requirePermission(string module) void
    }

    class Csrf {
        +token() string
        +field() string
        +verify(string token) bool
    }

    class MockDataService {
        +init() void
        +reset() void
        +all(string table) array
        +saveAll(string table, array rows) void
        +find(string table, int id) array
        +nextId(string table) int
    }

    class ReturnService {
        -ReturnRequest returns
        -Order orders
        +createRequest(Actor actor, int orderId, int productId, string reason) int
        +decide(Actor actor, int returnId, string decision) ReturnStatus
        +approve(Actor actor, int returnId) void
        +reject(Actor actor, int returnId) void
    }

    class OrderStatusService {
        -Order orders
        +changeStatus(Actor actor, int orderId, string newStatus) OrderStatus
    }

    class OrderService {
        -Order orderModel
        -Product productModel
        -StockMovement stockMovementModel
        +createOrder(int studentId, array data) array
    }

    ReturnService --> Order : kullanir
    OrderStatusService --> Order : kullanir
```

### 10.2 Veri Modelleri Katmanı (Models)

```mermaid
classDiagram
    class Product {
        +getAll(array filters) array
        +find(int id) array
        +getCriticalStock(int limit) array
        +getCriticalStockCount() int
        +create(array data) int
        +update(int id, array data) bool
        +delete(int id, bool softDelete) bool
        +adjustStock(int productId, float quantityChange, string type) bool
        +decreaseStock(int productId, float quantity) bool
        +increaseStock(int productId, float quantity) bool
        +generateCode() string
        +count(array filters) int
    }

    class Category {
        +getAll() array
        +find(int id) array
        +store(array data) int
        +create(array data) int
    }

    class University {
        +getAll(bool onlyActive) array
        +find(int id) array
        +store(array data) array
    }

    class Store {
        +getAll(int universityId, bool onlyActive) array
        +find(int id) array
        +store(array data) array
        +getStoreProducts(int storeId, array filters) array
    }

    class OrderSummary {
        +getAll(array filters) array
        +getDailySummary(string date, int storeId) array
        +getMonthlySummary(string month, int storeId) array
        +getProductTotals(int storeId) array
    }

    class Order {
        +createOrder(array orderData, array items) array
        +findById(int id) array
        +findByOrderNo(string orderNo) array
        +findByPickupCode(string code) array
        +getOrderItems(int orderId) array
        +getAll(array filters) array
        +changeStatus(int id, OrderStatus next, string managerId) void
    }

    class StockMovement {
        +getRecent(int limit) array
        +getAll(array filters) array
        +getPendingMovements() array
        +record(array data) int
    }

    class Customer {
        +getAll(array filters) array
        +find(int|string id) array
    }

    class User {
        +authenticate(string email, string password) array
        +profileForAuthUser(array authUser) array
        +getAllUsers() array
        +find(string id) array
        +managerStoreIds(string id) array
        +storeUser(array data) array
        +emailExists(string email) bool
        +updateUser(string id, array data) bool
        +updateUniversity(string id, int universityId, array profile) bool
        +deleteUser(string id) bool
    }

    class Role {
        +getAll() array
        +find(int id) array
        +findBySlug(string slug) array
        +getAvailableModules() array
    }

    class ApiAuthService {
        +login(string email, string password) array
        +refresh(string refreshToken) array
        +logout(string accessToken) void
    }

    class BearerAuth {
        +user(string token) array
        +isAvailable() bool
    }

    University "1" --> "0..*" Store : icerir
    Category "1" --> "0..*" Product : gruplar
    Product "1" --> "0..*" StockMovement : izler
    BearerAuth ..> User : profil
    ApiAuthService ..> BearerAuth : kullanir
    User "0..*" --> "1" Role : atanir
```

### 10.3 Denetleyici Katmanı (Web & Core REST API Controllers)

```mermaid
classDiagram
    class AuthController {
        +login() void
        +handleLogin() void
        +logout() void
    }

    class DashboardController {
        +index() void
        +globalSearch() void
    }

    class StockController {
        +index() void
        +create() void
        +store() void
        +detail() void
        +update() void
        +delete() void
        +stockIn() void
        +stockOut() void
        +movements() void
    }

    class OrderController {
        +index() void
        +detail() void
        +updateStatus() void
    }

    class ReturnWebController {
        +index() void
        +updateStatus() void
    }

    class StoreWebController {
        +index() void
        +storeUniversity() void
        +storeBranch() void
    }

    class CategoryController {
        +index() void
        +store() void
    }

    class CustomerController {
        +index() void
    }

    class ReportController {
        +index() void
        +export() void
        +pdf() void
    }

    class UserController {
        +index() void
        +storeUser() void
        +updateUser() void
        +deleteUser() void
    }
```
