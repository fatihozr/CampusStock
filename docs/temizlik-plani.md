# Temizlik ve düzenleme planı

Her aşama ayrı bir branch'te ve ayrı bir Claude Code oturumunda (plan modunda) yapılır. Her aşamanın sonunda testler geçmelidir. Biten maddeler `[x]` ile işaretlenir.

Sıralama bağımlılığa göre yapıldı: önce riski sıfır olan silmeler, sonra başka kodun bağlı olduğu parçalar, en son mimari.

---

## 0. Kararlar (koda dokunmadan önce)

- [x] **K1 – POS / kasa satışı (verildi): kaldırılır.** Alan modelinde POS yok. Supabase modunda POS satışı, durumu "Teslim Edildi" olan bir `siparis` olarak yazılıyor. Etkisi: Aşama 4 uygulanır (önce iade akışı Order/ReturnRequest'e taşınır, sonra POS/Sale kodu silinir, dashboard ve raporlar sipariş verisinden hesaplanır).
- [x] **K2 – Teslimat modeli (verildi): ikisi birden (Gel-Al + kargo).** Çalışan `/shop`, API ve README Gel-Al kodu kullanıyor; ER diyagramında ise Kargo var. Etkisi: 6a'da Gel-Al kodu korunur, kargo akışı eklenir; teslimat türü tek yerde sabit (enum) olarak tanımlanır, kargo ücreti sunucuda belirlenir. Öğrenci sipariş verirken teslimat türünü seçer.
- [x] **Veri erişimi (verildi):** Tarayıcı Supabase'e doğrudan bağlanmaz; veri her zaman PHP üzerinden gelir.
- [x] **K3 – Öğrenci mağazası (verildi): `/shop` kalır.** Çalışan tek mağaza `/shop` (ShopController + `app/Views/shop/index.php`, Supabase'e bağlı). `/kirtasiyeler` vb. adresler `MagazaController` tarafından `/shop`'a yönlendiriliyor; `app/Views/magaza/` ve `public/assets/js/magaza/` hiçbir sayfadan yüklenmiyor. Bu dosyalar 2. aşamada ölü kod olarak silinir.
- [x] **K6 – Sesli Oku (verildi): `/shop`'a taşınır.** `partials/sesli-oku.php` ve `sesli-oku.js` yalnızca ölü mağaza sayfalarında kullanılıyordu. Etkisi: 2. aşamada bu iki dosya silinmez, ayrı bırakılır; 6b'de `/shop`'a eklenir, 6c'de erişilebilirlik kontrolüne dahil edilir.
- [x] **K4 – Adlandırma dili (verildi): kod İngilizce, arayüz metinleri, yorumlar ve commit mesajları Türkçe.** Supabase tablo/kolon adları Türkçe kalır; eşleme yalnızca repository katmanında yapılır. Etkisi: 8. aşamada model anahtarları İngilizce tek sete indirilir (`urun_adi` gibi Türkçe anahtarlar modellerden kalkar).
- [x] **K7 – Yerel mod (verildi, 7. aşama): kaldırılır.** Uygulama yalnızca Supabase ile çalışır; `SUPABASE_*` ayarları yoksa anlaşılır bir hata mesajıyla açılmaz. Bellek içi (InMemory) repository'ler yalnızca testlerde kullanılır ve `tests/` altında durur. Etkisi: 7. aşamanın sonunda `MockDataService` silinir; CLAUDE.md, `.claude/rules/php-backend.md` ve README güncellenir, README'deki demo hesaplar kaldırılır.
- [x] **K8 – Genel Admin stok hareketi (verildi, 7. aşama; 2026-12-11 güncellendi): yapamaz, yalnızca KAdmin.** İlk karar "Genel Admin de yapabilir" idi; ER diyagramında Admin Hareket'i KAdmin yapar ve Supabase'de `admin_hareket.(yonetici_id, kirtasiye_id)` `kadmin` tablosuna yabancı anahtarla bağlı (MCP ile doğrulandı). Şema değiştirilmediği için karar "yalnızca KAdmin" olarak güncellendi. Her hareket yapan KAdmin'in kimliğiyle kaydedilir (`admin_hareket.yonetici_id`).
- [x] **K9 – Stok sayımı (verildi, 7. aşama): kaldırılır.** `Product::update`'e hedef miktar gelince farkı "Stok sayımı düzeltmesi" hareketi olarak yazan yol hiçbir ekrandan veya API'den çağrılmıyordu (panelde ürün ekleme/güncelleme/silme `denyManagementWrite` ile kapalı, form miktar göndermiyor), yalnızca testler kullanıyordu. CLAUDE.md'de sayım kapsam dışı. Stok yalnızca giriş/çıkış hareketiyle değişir; 014 betiği yazılmaz.
- [x] **K5 – Ders belgeleri (verildi): repodan çıkarılır.** `docs/midterm-project.pdf`, `docs/project-evaluation.pdf`, `docs/Gereksinim_Analizi_...docx` ve `docs/Vize_Uygulama_...pdf` dosyaları. Etkisi: 1. aşamada `git rm --cached` ile takipten çıkarılır, `.gitignore`'a eklenir (diskte kalabilir). Henüz takip edilmeyen `Vize_Uygulama_...pdf` dosyaları hiç commit edilmez.

## 1. Başka projeden gelen dosyalar (risk: yok)

- [x] `docs/samples/*.xlsx`: belediye BT envanteri örnekleri (zimmet, demirbaş, personel, arıza-bakım, toner stoku)
- [x] `public/uploads/products/`: temizlik ürünü görselleri (`tuvalet_kagidi.jpg`, `camasir_suyu.jpg`, `sivi_sabun.jpg`) ve 12 baytlık bozuk 5 adet `prd_*.jpg`. Kodda ve seed verisinde bunlara referans yok.
- [x] `database.sqlite` Git takibinden çıkarılır ve `.gitignore`'a eklenir (Aşama 5'te tamamen kalkacak)
- [x] `public/uploads/` `.gitignore`'a eklenir. Kullanıcı yüklemeleri repoda tutulmaz.
- [x] Ders belgeleri (K5): `docs/midterm-project.pdf`, `docs/project-evaluation.pdf` ve `docs/Gereksinim_Analizi_Dokumani_CampusStock_Guncel.docx` `git rm --cached` ile takipten çıkarılır. Bunlar ve takip edilmeyen `docs/Vize_Uygulama_*.pdf` dosyaları `.gitignore`'a eklenir. Dosyalar diskte kalır.

## 2. Ölü kod (risk: düşük, hiçbir rota bağlı değil)

- [x] Rotası olmayan controller'lar: CartController, HealthCheckController, OrderWebController, ProductWebController, ProfileController, UniversityWebController, StationeryController
- [x] Bunlarla birlikte gelen yarım geçişin parçaları: `app/Core/Router.php`, `Request.php`, `Response.php`, `Env.php`. `ErrorHandler.php` kullanılıyor, kalır.
- [x] Hiçbir yerden çağrılmayan modeller: `Supplier`, `AuditLog`
- [x] `CashMovement` (sadece `return 1` yapan boş sınıf) ve `CustomerController` / `CustomerApiController` içindeki çağrıları
- [x] Ulaşılamayan eski mağaza: `MagazaController` ve yönlendirme rotaları (`/kirtasiyeler`, `/kirtasiye/{id}/urunler`, `/urun/{id}`, `/sepet`, `/odeme`, `/siparisler`, `/siparis/{id}`, `/siparis/{id}/tamamlandi`, `/iadeler`, `/profil`), `app/Views/magaza/`, `app/Views/layouts/magaza.php`, `app/Views/partials/konum.php`, `public/assets/css/magaza.css`, `public/assets/js/magaza/` (`veri.js` ve `ornek-katalog.js` dahil). K6 gereği `partials/sesli-oku.php` ve `sesli-oku.js` silinmez, ayrı bırakılır; 6b'de `/shop`'a taşınır.

## 3. Alan dışı iş kavramları (risk: orta, ekranlar değişir)

- [x] **Ürün sahte alanları:** `Product` modelinin uydurduğu `purchase_price`, `wholesale_price`, `tax_rate`, `shelf_location`, `barcode`, `code`, `unit`, `min_stock` kaldırılır. Bunları gösteren view'lar, rapor ve dışa aktarma sütunları da temizlenir. Kritik stok eşiği gerekiyorsa sabit değer yerine `stok` tablosuna kolon eklenir (yeni betik).
  - Karar: kolon eklenmedi; eşik tek yerde `Product::CRITICAL_STOCK_THRESHOLD = 5` sabiti. Stok hareketlerindeki `unit_cost` (alış maliyeti) ve sipariş kalemindeki uydurma `unit` de kaldırıldı. `Order` PDO sorgusundan da `p.barcode, p.unit` çıkarıldı (PDO dalının kendisi 5. aşamada gider).
- [x] **Müşteri cari hesabı:** `balance`, `adjustBalance`, `/customers/payment` (tahsilat), "Peşin Kasa Müşterisi" kaldırılır. "Müşteriler" ekranı gerekirse "Üyeler" (öğrenci listesi) olarak sadeleşir.
  - Yapıldı: `/customers` salt okunur "Üyeler" listesi oldu (URL aynı). İskonto, kredi limiti ve müşteri türü de kalktı. `POST /customers/store`, `POST /customers/payment`, `POST /api/v1/customers` ve `POST /api/v1/customers/{id}/payment` silindi. "Peşin Kasa Müşterisi" yalnızca POS kodunda (`Sale`, `PosService`, mock satış verisi) geçtiği için 4. aşamaya bırakıldı.
- [x] Mock veri ve seed dosyalarındaki alan dışı kayıtlar temizlenir (`MockDataService`).
  - `database/seeders/` ve `schema.sql` 5. aşamada tamamen silineceği için değiştirilmedi.

## 4. POS'un kaldırılması (yalnızca K1 = kaldır ise)

Bağımlılık: iade işlemi şu an `SaleController::handleReturn` ve `PosService` üzerinden yürüyor. Önce bu taşınır.
- [x] İade akışı Order/ReturnRequest tarafına taşınır, testi yazılır
  - Yapıldı: iade sipariş bazlı ve satırın tamamını kapsar. Öğrenci `/account/orders`'tan (veya `POST /api/v1/orders/{id}/returns`) talep açar, KAdmin `/returns`'ta onaylar/reddeder. Onay ve talep 007 betiğindeki RPC'lerle atomik (`campusstock_approve_return`, `campusstock_create_return_request`). Kurallar `ReturnService`'te. Sipariş ve iade durumları `OrderStatus` / `ReturnStatus` enum'larında (değerler Supabase CHECK kurallarıyla aynı).
  - Karar gereği eklendi: KAdmin sipariş durum güncellemesi (`OrderStatusService`, `campusstock_update_order_status`; geçersiz geçişler reddedilir, iptalde stok geri eklenir).
- [x] Sonra `PosController`, `PosApiController`, `PosService`, `SaleController`, `Sale` modeli, `pos/` ve `sales/` view'ları, rotaları, sidebar bağlantıları ve `docs/api.md` girdileri silinir. 3. aşamadan kalan "Peşin Kasa Müşterisi" metni (`MockDataService` satış verisi dahil) ve footer'daki POS yardım satırı da bununla gider. `partials/header.php` meta açıklamalarındaki "barkodlu (hızlı) satış (POS)" ifadeleri ve `docs/requirements.md`'deki barkodlu POS satırları da kaldırılır.
  - Karar gereği `/sales` silinmedi, `/orders` ("Siparişler") olarak taşındı (`OrderController`, `Order` modelinden okur). `Sale` modelinin okuma işlevleri `OrderSummary`'ye taşındı. Kullanılmayan `OrderService::verifyPickup/deliverOrder/cancelOrder` ve `Order::updateStatus` de kaldırıldı. `database/install.php`'deki `receipt_no` kolonu 5. aşamada dosyayla birlikte gider.
- [x] Dashboard ve raporlardaki "satış" verisi sipariş verisinden hesaplanır
  - Yapıldı: `OrderSummary` (iptal edilen siparişler hariç). Uydurma KDV, nakit/kart ayrımı ve kargo alanları kalktı; envanter değeri her stok satırının kendi fiyatıyla hesaplanır.

## 4b. CSRF koruması (risk: orta, güvenlik açığı)

Panel tarafındaki POST işlemleri CSRF doğrulamıyor. Örneğin `products/delete` token olmadan çalışıyor. Bu aşama 3. ve 4. aşamadan sonra yapılır ki silinecek koda (SaleController, tahsilat) koruma eklenmesin.
- [x] Durum değiştiren her POST isteğinde CSRF doğrulanır. Şu an doğrulama yapmayan controller'lar: Stock, Category, Customer, Return, Store, User. Doğrulamanın tek yerde mi (ör. `App\Config\Router::dispatch` içinde tüm POST'lar için) yoksa controller'larda mı yapılacağı plan modunda önerilir ve onaylanır.
  - Karar (verildi): **merkezi.** Router, durum değiştiren tüm istekleri (POST, PUT, PATCH, DELETE) otomatik doğrular. Yalnızca geçerli Bearer token ile gelen API istekleri muaftır. Controller'lardaki tekil CSRF kontrolleri kaldırılır. Başka bir muafiyet gerekirse açıkça listelenir.
- [x] Token alanı olmayan POST formlarına `Csrf::field()` eklenir: `category/index`, `customer/index`, `returns/index`, `stock/detail`, `stock/index`, `stores/index`, `user/index`.
- [x] `partials/header.php` `<meta name="csrf-token">` basar. Böylece `api.js`'in gönderdiği `X-CSRF-Token` başlığı canlı sayfalarda dolu gider (şu an bu etiketi yalnızca ölü `layouts/magaza.php` basıyor).
- [x] Test: token'sız ve yanlış token'lı POST reddedilir, doğru token'lı POST kabul edilir.
  - Yapıldı: `App\Helpers\CsrfGuard`, `Router::dispatch` içinde eşleşen her rota için çağrılır (POST, PUT, PATCH, DELETE). Belirteç `_csrf_token` alanı veya `X-CSRF-Token` başlığıyla gelir. Reddedilen istek 403 alır: formlarda `errors/csrf.php` sayfası, API ve AJAX isteklerinde JSON. Controller'lardaki 13 tekil kontrol kaldırıldı. 12 POST formuna `Csrf::field()` eklendi.
  - Muafiyetler (`CsrfGuard::EXEMPT_ROUTES` ve kural): geçerli Bearer token ile gelen `/api/` istekleri; `POST /api/v1/auth/login` (token almanın tek yolu). Bu yüzden API girişi artık PHP oturumu açmıyor.
  - Durum değiştiren GET rotaları (karar gereği 4b'de): `GET /logout` → `POST /logout`; menüdeki üç "Çıkış" bağlantısı CSRF'li forma (`partials/logout-form.php`) çevrildi, `GET /logout` artık hiçbir şey yapmadan girişe yönlendiriyor. `GET /setup` kaldırıldı (yalnızca yerel MySQL/SQLite kuran `database/install.php`'yi çalıştırıyordu; dosya 5. aşamada silinir). `routes/web.php`'de durum değiştiren başka GET rotası yok. Kural `.claude/rules/php-backend.md`'ye eklendi.
  - Ölü formlar: `user/index.php`'deki `roles/permissions` ve `settings/smtp/store` formlarının rotası yok (404). Belirteç eklendi ama formlar çalışmıyor; 8. aşamada ele alınır.

## 5. Yerel veritabanı katmanının kaldırılması (risk: yüksek, API girişi buna bağlı)

`database/schema.sql` genel bir perakende şeması (brands, suppliers, customers, stock_counts, cash_movements, audit_logs, print_jobs); gerçek Supabase şemasıyla eşleşmiyor.
- [x] Supabase kapalıyken (yerel mod) raporlar ve iadeler `MockDataService`'ten, `Order` (`/orders`, `/account/orders`) SQLite'tan okuyor; iki kaynak farklı siparişler gösteriyor. SQLite siparişleri `received` durumuyla oluşuyor, `OrderStatus` bunu tanımadığı için durum değişmiyor ve iade açılamıyor. `Order`'ın PDO dalı kalkınca yerel mod tek kaynağa (mock) bağlanır. (4. aşama code-review)
  - Yapıldı: yerel modda `Order` mock `orders` tablosundan okur ve yazar (`OrderSummary` ile aynı kaynak). Yeni siparişler "Hazırlanıyor" ile başlar, iptalde stok geri eklenir. Öğrenci filtresi boş kimlikle gelirse hiçbir sipariş dönmez.
- [x] `ApiToken` Supabase'e taşınır (yeni numaralı betik veya Supabase Auth oturum token'ı). API girişi testle doğrulanır.
  - Karar (verildi): **Supabase Auth oturum token'ı** (yeni tablo/betik yok). `ApiToken` silindi. `ApiAuthService` giriş/yenileme/çıkış yapar, `AuthServer` arayüzü (`SupabaseAuthServer`) Supabase Auth'a bağlanır. Giriş yanıtına `refresh_token` ve `expires_in` eklendi, `expires_at` ISO 8601 oldu. Yeni uç `POST /api/v1/auth/refresh` (CSRF muafiyeti onaylandı, `CsrfGuard::EXEMPT_ROUTES`). Çıkış `scope=local`.
  - Doğrulama: çıkıştan sonra token'ın geçersiz olduğu gerçek Supabase'de `tests/supabase_auth_check.php` ile görüldü (Supabase `403` "Session from session_id claim in JWT does not exist"). Yenileme aynı oturumun eski token'ını kapatmıyor; o token süresi dolana kadar geçerli.
  - Karar gereği: yerel modda API token girişi `503` döner (`login`, `refresh` ve Bearer taşıyan korumalı istekler). Eski `cs_...` token'ları geçersiz (`docs/api.md`).
- [x] Bearer token'lı her API yazma isteğinde token iki kez sorgulanıyor (`CsrfGuard` ve `BaseApiController::getAuthUser`). ApiToken taşınırken doğrulanan kullanıcı istek boyunca bir kez bulunup iki yerde kullanılır. (4b code-review)
  - Yapıldı: `App\Services\BearerAuth` tek doğrulama noktası; sonuç istek boyunca saklanır. Bozuk veya süresi dolmuş JWT Supabase'e sorulmadan reddedilir; Supabase'e ulaşılamazsa token geçersiz sayılır. Geçersiz/süresi dolmuş/kapatılmış token CSRF muafiyeti sağlamaz (testli).
- [x] `Order` içindeki PDO dalı ve çalışma anında tablo oluşturan `ensureTableExists` kaldırılır
- [x] Bu iki adım bitince `app/Config/Database.php`, `database/schema.sql`, `database/seeders/`, `database/install.php`, `database.sqlite` silinir
- [x] `.env.example` içindeki `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME` ve `DB_PASSWORD` kaldırılır, README güncellenir
  - `DB_CONNECTION` kalır (`supabase` veya yerel mod için `mock`). `GET /api/health` yerel modda `database: "mock"` döner.
- [x] İki kopya ER diyagramı teke iner: `CampusStokDb.drawio` → `docs/er-diyagrami.drawio`, `database/schema.drawio` silinir
  - İki dosya aynı değildi: `database/schema.drawio` eski bir taslaktı (soru notları, alan modeli dışı "Kart Numarası" ve "Şifre" alanları). CLAUDE.md'nin tek doğru kaynak saydığı `CampusStokDb.drawio` taşındı; CLAUDE.md ve `.claude/rules/database.md` yolu güncellendi.
  - Not: `database/migrations/` boş ve takip edilmeyen bir klasör olarak duruyor; 8. aşamadaki boş klasör maddesine eklenebilir.
- 5. aşama code-review düzeltmeleri: Supabase Auth'a ulaşılamazsa Bearer istekleri `401` yerine `502` alır (`BearerAuth::status`); yerel modda Bearer'lı yazma istekleri de `503` alır (CSRF `403`'ü değil); API çıkışı PHP oturumunu her durumda kapatır; API girişi parolayı kırpar; `GET /api/v1/orders` KAdmin'i atandığı tüm kırtasiyelerle süzer, ataması yoksa boş liste döner (önceden tüm siparişler); belgelenmemiş `?search` kaldırıldı.
  - Ertelenen bulgular: `Order` dizisindeki `total_amount`/`final_amount` (ve Supabase dalında `id`/`siparis_id`) çift anahtarı ile uydurma `discount_amount`, "Misafir Kullanıcı", "Nakit" varsayılanları → 8. aşama. `Order`'daki `SupabaseClient::isEnabled()` dalları → 7. aşama (repository).

## 6. Öğrenci mağazasının (`/shop`) düzenlenmesi (K2 sonrası)

Akış: tarayıcı → PHP → Supabase. Bu aşama üç ayrı oturumda yapılır.

### 6a. Sunucu tarafı
- [x] `ShopController`'daki iş mantığı (sepet, stok kontrolü, sipariş oluşturma) Service katmanına taşınır; controller incelir
  - Yapıldı: `ShopService` (kırtasiye yetkisi, vitrin, sepet, sipariş verme, teslimat seçenekleri). `OrderService` `$_SESSION` okumaz, girdiyi `DomainException` ile doğrular. Kullanılmayan `POST /shop/orders` (eski form) korundu, `ShopService::replaceCartAndCheckout` üzerinden çalışır; silinmesi 8. aşamada değerlendirilebilir.
- [x] Sepetten siparişe geçiş ve stok düşme Supabase RPC'si ile atomik yapılır (003 numaralı betik kullanılıyor mu kontrol edilir; gerekirse yeni numaralı betik; betiği Supabase'de kullanıcı çalıştırır)
  - 003 kullanılıyordu ve sipariş + stok atomikti; sepet temizliği RPC dışındaydı ve RPC PHP'nin gönderdiği fiyata güveniyordu. `008_order_delivery_and_cart.sql` yeni `campusstock_create_student_order`: fiyat kilitli stok satırından, ara toplam doğrulanır (`CS_PRICE_CHANGED` → 409), kargo kaydı ve sepet temizliği aynı işlemde.
- [x] Fiyat ve stok her zaman sunucuda `stok` tablosundan okunur; istekte gelen fiyat kullanılmaz
  - İstekteki `unit_price`, `line_total`, `discount_amount` yok sayılır (testli). `Order::resolveKullaniciUuid` geçersiz öğrenci kimliğinde siparişi Supabase'deki ilk kullanıcıya yazıyordu; artık reddeder. `Order::getAll` öğrenci süzgeci UUID değilse süzgeci kaldırmak yerine boş liste döner.
- [x] Teslimat iki türlüdür (K2): Gel-Al korunur, kargo eklenir. Teslimat türü tek yerde sabit (enum) olarak tanımlanır ve şu an dağınık duran `'Gel-Al (Teslimde)'` gibi metinlerin yerini alır. Öğrenci sipariş verirken türü seçer. Kargo ücreti sunucuda belirlenir. Kargo seçilirse kargo kaydı, sipariş oluşturan RPC içinde atomik olarak yazılır. Supabase'de kargo tablosu veya gerekli kolon yoksa yeni numaralı betik önerilir ve yazmadan önce sorulur.
  - `kargo` tablosu Supabase'de vardı (ER ile aynı), yeni tablo/kolon yok. Teslimat türü kolonda tutulmaz: kargo kaydı olan sipariş kargolu. `App\Enums\DeliveryType` (ücret: 49,90 TL, 500 TL ve üstü ücretsiz; karar verildi) ve `App\Enums\PaymentMethod` (`pay_on_delivery`, `online_card_demo`; `cash_pickup` kalktı). Kargoda kart veya kapıda ödeme seçilebilir (karar verildi; `odeme_yontemi` = `Kapıda Ödeme`). Kargolu siparişin Gel-Al kodu yok. `kargo_firmasi`, `takip_no`, `tahmini_teslim`, `kargo_durumu` sipariş anında boş kalır; bunları KAdmin'in girmesi ayrı iş.
- 6a code-review düzeltmeleri: Gel-Al siparişi "Kargoya verildi" yapılamaz (`OrderStatusService`; 007 RPC'si bunu ayrıca kontrol etmez). Atanmamış yönetici (genel_admin kaydı ve kırtasiye ataması yok) Genel Admin'e değil, kırtasiyesiz KAdmin'e düşer (`User::managerRole`) ve hiçbir kırtasiyeyi yönetemez. 008: fiyatı NULL stok satırı reddedilir, ara toplam `is distinct from` ile karşılaştırılır. Sipariş yazıldıktan sonraki okuma/sepet temizleme hatası siparişi başarısız göstermez (loglanır). API'de metin olmayan `delivery_type` `422`.
  - Ertelenen bulgular: `Order::getAll`'daki uydurma "Nakit"/"Bekliyor"/"Misafir Kullanıcı"/"Şube #" → 8. aşama (zaten listede). Eski `POST /shop/orders` formu sepeti satır satır yazıp sonra sipariş veriyor (yarıda kalırsa sepet değişmiş kalır) → 8. aşamada silinmesi önerilir. Teslimat seçeneklerindeki tutar kaydedilmiş sepetten hesaplanır; sipariş anında fiyat değişirse gösterilenden farklı tutar alınabilir → 6c'de kontrol.
- [x] Yetki testleri: öğrenci başkasının sepetine ve siparişine erişemez
  - Testler: başka üniversitenin kırtasiyesi (sepet, sipariş, stok, vitrin 403), sepet yalıtımı, başkasının siparişi listede yok ve iade 404, istekte fiyat değiştirme, KAdmin başka kırtasiyenin siparişini/iadesini değiştiremez, öğrenci hiçbirini değiştiremez.
- [x] `PUT /api/v1/orders/{id}/status` hâlâ 403 dönüyor. `OrderStatusService` üzerinden açılır (aynı geçiş ve kırtasiye kuralları, Bearer token veya CSRF), testi yazılır, `docs/api.md` güncellenir. (4. aşama code-review)
  - Karar (verildi): KAdmin'e sipariş durumu ve iade kararı yetkisi verildi. Önceden `Auth::canWriteManagementData()` (`manage_catalog`, hiçbir rolde yok) herkes için false döndüğünden panelde `/orders/status` ve `/returns/status` KAdmin dahil herkese kapalıydı. Yetki tek yerde: `Role.php`'de `order_management` (Genel Admin, KAdmin) + `Actor::canManageOrders(storeId)` (rol yetkisi ve kırtasiye ataması). Panel, API ve görünümler (`Auth::canManageOrders`) bunu kullanır. Ürün kataloğu ve kırtasiye yazma işlemleri `canWriteManagementData` ile kapalı kalır.

### 6b. `shop/index.php`'nin bölünmesi (davranış değişmez)
- [x] 1229 satırlık view partial'lara bölünür (kırtasiye seçimi, ürün listesi, ürün kartı, sepet, sipariş özeti)
  - Yapıldı: `app/Views/shop/partials/` altında `topbar`, `hero`, `store-list`, `cart`, `cart-item`, `checkout-form`, `product-list`, `product-card`, `cart-fab`; `index.php` 66 satır. Eski ve yeni görünüm aynı örnek veriyle çizilip karşılaştırıldı: görünen metin aynı, fark yalnızca aşağıdaki eklemeler. Partial'a taşınırken bozulan çıkış formu yolu (`dirname(__DIR__)`) bu karşılaştırmayla bulunup düzeltildi.
- [x] Inline `<script>` `public/assets/js/shop.js` dosyasına, inline `<style>` CSS dosyasına taşınır
  - `public/assets/css/shop.css` ve ES modülü `public/assets/js/shop.js` (fonksiyonlar bölündü, global değişken yok). İki satır içi `style` özniteliği de sınıfa çevrildi. Layout'a sayfaya özel `$pageStyles` / `$pageModules` ve `api.js`'in kullandığı `<meta name="app-base">` eklendi (önceden yalnızca kayıt sayfasında vardı).
- [x] JS'teki doğrudan `fetch` çağrıları `api.js` üzerinden yapılır
  - Tek çağrı stok anlık görüntüsüydü: `api("shop/stock-snapshot?store_id=…", {oturumYonlendir: false})`. Oturum düşerse önceki gibi hata metni gösterilir, girişe yönlendirilmez. Ürün bölümü artık tam adres yerine `data-store-id` taşır.
- [x] Sesli Oku (K6) `/shop`'a eklenir: `partials/sesli-oku.php` ve `sesli-oku.js`
  - 6b code-review düzeltmeleri: `shop.js`'in içe aktardığı modüller (api.js, sesli-oku.js) import map ile sürümlü yüklenir; `shop.css`'teki çift `.shop-cart-fab`/`.shop-cart-count` tanımı teke indi; adı/adresi olmayan kırtasiyede uydurma metin yerine "—"; kart alanı testi öznitelik sırasından bağımsız.
  - Denetim ürün başlığının altında; görünen ürünlerin adı, fiyatı ("25,50 Türk lirası") ve stoğu (`data-sesli`) okunur. Süzgeçle gizlenen ürünler okunmaz. Stok yenilenince okunacak stok metni de güncellenir. Tarayıcıda Türkçe ses yoksa denetim gizli kalır. Elle deneme 6c'de.

### 6c. Uçtan uca kontrol
- [x] Öğrenci akışı denenir: kırtasiye seç → ürün ara → sepete ekle → adet değiştir → sipariş ver → `/account/orders`'da gör. Aynı sipariş KAdmin panelinde görülür ve durumu güncellenir.
  - Durum (6c, 2026-12-11): yerel modda (mock) testlerle uçtan uca doğrulandı. Supabase'de 008'den sonra hiç sipariş yazılmamış (son sipariş #10, 008'den önce); Supabase'de Gel-Al + kargo akışı ve KAdmin durum güncellemesi 009 çalıştırıldıktan sonra denenecek, yazılan kayıtlar salt okunur sorguyla kontrol edilecek.
  - Supabase MCP (salt okunur) ile kontrol: sipariş fonksiyonu hâlâ 008 imzasında (8 parametre), 009 uygulanmadı; `kargo.kargo_id` identity, `odeme.kart_sahibi` text ve `kart_son4` char(4) var, yani 009'un korumaları geçer. #10'dan sonra sipariş yok.
  - 009 çalıştırıldı (MCP ile doğrulandı: tek, 10 parametreli imza; yalnızca service_role çalıştırabilir). Gel-Al + teslimde sipariş Supabase'e yazıldı (#13). Demo kartlı sipariş yazılamadı (#11, #12 geri alındı): 003/008/009 demo kartta `odeme_durumu = 'Simülasyon'` yazıyordu, `odeme_durumu_check` buna izin vermiyor. `010_card_payment_status.sql` durumu `Ödendi` yapar; enum, örnek veri ve testler de güncellendi.
  - Supabase sonucu (2026-12-11): #13 Gel-Al + teslimde (10,00; kargo yok; Bekliyor) ve #14 kargo + demo kart (10,00 + 49,90 = 59,90; kargo kaydı 49,90; Ödendi; kart sahibi dolu, son 4 hane 4242) doğru yazıldı; satış hareketleri stoktan düştü. KAdmin #14'ü Kargoya verildi yaptı (Gel-Al #13 bu duruma alınamaz).
  - 011 sonrası (MCP ile doğrulandı): koruma trigger'ı etkin, `stok_hareket_uygula` işaretli ve satır kontrollü. Panelden stok girişi #52 `Giriş` +1 olarak `admin_hareket` alt tipiyle yazıldı, stok 19 → 20. Stok ile hareket toplamı arasındaki fark (24) 011'den sonra değişmedi; yeni uyuşmazlık yok.
- [x] Sipariş durumu kargo kaydına yansır (6c Supabase denemesinde bulundu: #14 Kargoya verildi, `kargo.kargo_durumu` boş).
  - `012_order_status_updates_shipment.sql`: `campusstock_update_order_status` aynı işlemde `kargo.kargo_durumu`'nu günceller. `kargo_durumu_check` "İptal edildi"yi kabul etmediği için iptal `Teslim edilemedi` yazılır (şema değişmez). Gel-Al'da kargo kaydı yok, adım atlanır; Gel-Al siparişi veritabanında da kargoya verilemez. #14 olduğu gibi kalır. Yeni kargo kaydı (sipariş anında) durum boş başlar; bu betik onu değiştirmez.
  - 012 çalıştırıldı (MCP ile doğrulandı: yeni fonksiyon, yalnızca service_role çalıştırabilir). KAdmin #14'ü Kargoya verildi → Teslim edildi yaptı: `siparis_durum` ve `kargo_durumu` ikisi de `Teslim edildi`. Kargoya verildi ve İptal dalları canlıda denenmedi; aynı güncelleme ifadesinde, testle denetleniyor.
- [x] Stok miktarı yalnızca `stok_hareket` ile değişir (6c Supabase denemesinde bulundu: stok doğrudan 0 → 20 yapıldı, hareket kaydı yok).
  - `011_stock_quantity_only_via_movements.sql`: `stok` üzerinde BEFORE UPDATE koruması, doğrudan miktar (ve anahtar) değişikliğini hata ile reddeder (Table Editor dahil); `stok_hareket_uygula` yalnızca kendi güncellemesi süresince işlem içi işaret açar. INSERT 0 ile başlar (mevcut `stok_baslangic_sifir`). Stok satırı olmayan ürüne hareket artık reddedilir. Uygulamada `stok` tablosuna yazan üç çağrı miktar göndermez (upsert'lerdeki `mevcut_miktar => 0` kaldırıldı; çakışmada stoğu sıfırlayabilirdi), testli. Kural CLAUDE.md'de.
  - **Bilinen durum, düzeltilmeyecek:** 011 öncesi doğrudan yapılan düzenlemeler yüzünden eski kayıtlarda hareket geçmişi ile stok uyuşmuyor. 2026-12-11 itibarıyla Cumhuriyet Kırtasiye (4) × Kalem (2): `stok.mevcut_miktar` 19, hareket toplamı −5. Kayıtlar olduğu gibi kalır; stok miktarının tek doğru kaynağı `stok.mevcut_miktar`, hareket toplamından stok hesaplanmaz.
  - Kontrol edildi: stok raporları ve panel miktarı `stok` tablosundan okur (`Product::getAll`, `getInventoryValue`, `getCriticalStock`, stok anlık görüntüsü; `ReportController` envanter değeri ve CSV). Hareketler yalnızca liste ve aylık hareket sayısı için kullanılır (`DashboardController`, `ReportController`); hareket toplamından miktar hesaplanmaz. Not: `StockMovement` Supabase eşlemesinde `prev_stock`/`next_stock` sabit 0 (uydurma değer, görünümde kullanılmıyor) → 8. aşamada model anahtarlarıyla birlikte kalkar.
- [x] Erişilebilirlik kontrolü: etiketler, `alt` metinleri, klavyeyle kullanım, Sesli Oku (K6). Öğrenci akışı hem Gel-Al hem kargo ile denenir (K2).
  - Kodda yapıldı (testli): her görünür alanın etiketi var (arama kutusuna `for` eklendi); ödeme seçenekleri `fieldset`/`legend` içinde; seçili kırtasiye `aria-current`; ürün ve sepet görsellerinde `alt=""` (ad hemen yanında metin olarak var, ekran okuyucu iki kez okumuyordu); sayfa içi bağlantıların hepsi var olan yere gider; stok durumu canlı bölgesi her 15 saniyede bir okunmaz (rutin metin sabit; son kontrol saati canlı bölgenin dışında ayrı bir satırda görünür). Kullanıcı tarayıcıda klavyeyle gezinmeyi ve Sesli Oku'yu Türkçe sesle denedi (2026-12-11), sorun yok.
- [x] README ve `docs/file-guide.md` güncellenir
- [x] Demo kartta kart sahibi ve son 4 hane sunucuya gitmiyor (alanların `name`'i yok), bu yüzden `odeme.kart_sahibi` / `kart_son4` boş kalıyor. Kart sahibi alanına `name`, JS ile yalnızca son 4 haneyi taşıyan gizli alan eklenir ve 008'in yerine geçen yeni bir RPC sürümü bunları yazar (tam numara ve CVV yine gönderilmez). (6b code-review, önceden vardı)
  - Yapıldı: `009_order_card_details.sql` (008 imzasını kaldırır, `p_card_holder`/`p_card_last4` ekler; demo kartta zorunlu, teslimde ödemede null). Formda `card_holder` ve gizli `card_last4`; JS kart numarasından yalnızca son 4 rakamı yazar. Kurallar `OrderService::cardDetails`'te de var.
  - 6c code-review düzeltmeleri: 009'da kart parametrelerinin varsayılanı null ve uygulama bunları yalnızca kartla ödemede gönderir (009'dan önce yayınlansa da teslimde ödeme 008 imzasıyla çalışır; kartla ödeme 009'a kadar hata verir). 009'a `odeme` kolonları için koruma eklendi. Kart numarası en az 4 rakam ister; seçili olmayan demo alanları devre dışıdır.
- [x] Üniversitesi olmayan veya kırtasiyesi bulunmayan öğrencide karşılama bölümündeki "Kırtasiyeni seç" bağlantısı var olmayan `#store-select-heading`'e gidiyor; erişilebilirlik kontrolünde düzeltilir. (6b code-review, önceden vardı)
  - Yapıldı: kırtasiye yoksa bağlantı gösterilmez. Üniversitesi olmayan öğrenci görünüme hiç gelmez (`ShopController` `/account/university`'ye yönlendirir), bu yüzden ayrı bir "Üniversiteni seç" dalı eklenmedi. Karşılamadaki "gel-al olarak tamamla" metni "Gel-Al veya kargoyla teslim al" oldu.

- [x] 6c code-review (010–012) düzeltmeleri: `013_review_fixes_payment_shipment_stock.sql` (yalnızca fonksiyonlar).
  - Sipariş durumu ödemeye yansır: teslim edilen ve `Bekliyor` olan ödeme `Ödendi`, iptal edilen ve `Ödendi` olan (demo kart) ödeme `İade edildi`. İptal edilen teslimde ödemeli sipariş `Bekliyor` kalır. Kural uygulamada `PaymentMethod::statusAfterOrderChange`'te (yerel mod aynı kuralı uygular).
  - Yeni kargo kaydı `kargo_durumu = 'Hazırlanıyor'` ile başlar.
  - Stok koruması: işaret yalnızca `stok_hareket` trigger'ı içinde geçerli (`pg_trigger_depth() > 1`); SQL Editor'da işareti elle açıp doğrudan UPDATE de reddedilir.
  - Uygulama: ürün güncellemesinde stok satırı yokken yalnızca miktar gelirse ürün alanları yazılmadan önce "önce satış fiyatını girin" ile reddedilir. Kart numarası deseni iç içe niceleyicisiz (`[ ]*([0-9][ ]*){4,}`).
  - Yanlış alarm: "009 yerinde değiştirildi" — 009'daki `default null` ve koruma değişiklikleri kullanıcı 009'u çalıştırmadan önce yapıldı; Supabase'deki fonksiyon dosyayla aynı.
  - 013 çalıştırıldı (MCP ile doğrulandı, 2026-12-11): üç fonksiyon yeni halinde, tek sipariş fonksiyonu var, `authenticated` çalıştıramaz.

## 7. Mimari

- [x] `app/Repositories/` altında her varlık için bir arayüz ve Supabase uygulaması yazılır. Modellerdeki `SupabaseClient::isEnabled()` dalları buraya taşınır (7. aşama başında, 2026-12-11: modellerde 48, controller'larda 4, servislerde 2, view'larda 5 ve helper'larda 1 çağrı vardı). Aşama sonunda 0; `isEnabled()` metodu da kalktı.
  - [x] Product (kalıp): `ProductRepository`, `SupabaseProductRepository`, tek erişim noktası `Repositories`; testlerde `tests/Repositories/InMemoryProductRepository`, ortak tohum veri `tests/Repositories/InMemoryData`.
  - [x] Category. `GET /api/v1/categories?tree=true` 500 dönüyordu (var olmayan `getTree`); parametre kaldırıldı, yanıtta `kategori_id`/`kategori_adi` tekrarı yok.
  - [x] University, Store. API yanıtlarında (`/api/v1/universities`, `/api/v1/stores`) Türkçe tekrar anahtarlar yok.
  - [x] StockMovement. Stok hareketi her iki tarafta `StockMovement::record` ile yazılır; bellek içi uygulama trigger gibi stok satırını da günceller. Hareket satırından uydurma `prev_stock`/`next_stock`/`reference_type` ve Türkçe tekrarlar kalktı (8. aşamadaki not karşılandı).
  - [x] Cart. Oturumdaki `campus_mock_carts` kalktı; Supabase'de sepet kaydı yokken adet güncellemesi sepeti açar (önceden hata veriyordu).
  - [x] Order, OrderSummary ve OrderService'in yerel sipariş dalı: tek `OrderRepository`. Bellek içi uygulama RPC kurallarını (fiyat kontrolü, stok, ödeme, kargo, sepet temizliği, iptalde stok iadesi) tek adımda uygular. Supabase okumaları `siparis_toplam`, `kullanici`, `odeme`, `kargo`, `urun` ve `siparis_detay`'ı artık tüm tablo yerine sipariş/kişi kimlikleriyle süzerek okur (1000 satır sınırının `OrderSummary::getProductTotals` yarısı da bununla çözüldü). Sipariş yanıtında `siparis_id` tekrarı yok.
  - [x] ReturnRequest. Tutar veritabanında sipariş satırından hesaplanır; ReturnService yalnızca öğrenci, sipariş, ürün ve neden gönderir.
  - [x] User, Customer ve `Auth::storeIds`: tek `UserRepository` (yöneticiler, üyeler, Supabase Auth girişi, hesap açma ve geri alma). Kullanıcı adıyla giriş, yerel parola hash'i ve boş `updateLastLogin` kalktı; giriş yalnızca e-postayla. KAdmin kırtasiye doğrulaması iki dalda aynı mesajı verir. Kullanıcı silinirken Auth hesabı silinemezse artık loglanır (önceden sessizce yutuluyordu). AccountController'daki e-posta değişikliği yerel mod dalı kalktı.
- [x] `MockDataService` çalışma zamanından çıkar, yalnızca testlerde kullanılan bellek içi repository olur (K7: yerel mod kalkar)
  - Yapıldı: `MockDataService` silindi. `index.php`, `SUPABASE_URL` veya `SUPABASE_SERVICE_KEY` eksikse oturum ve rotalardan önce 503 ve eksik ayarın adını gösteren bir sayfa döndürür (`SupabaseClient::missingSettings`, değer yazmaz). `DB_CONNECTION` okunmaz ve `.env.example`'dan kalktı. Bearer girişindeki yerel mod yolu (`BearerAuth::DISABLED`, `MESSAGE_DISABLED`, `isAvailable`, API'deki 503) kaldırıldı. Giriş formu yalnızca e-posta; view'lardaki Supabase dalları kalktı. `GET /api/health` her zaman `database: "supabase"`. CLAUDE.md, `.claude/rules/php-backend.md`, README (demo hesaplar dahil), `docs/api.md`, `docs/file-guide.md`, `docs/requirements.md` güncellendi.
- [ ] Controller'lardaki iş mantığı Service katmanına taşınır. Yetki kontrolü tek yerde yapılır. → **8. aşamaya taşındı** (kullanıcı kararı, 2026-12-11): 8. aşama prompt'unun 4. adımıyla aynı iş.
  - `AccountController::requestEmailChange` hâlâ `SupabaseClient`'ı doğrudan çağırıyor (Supabase Auth ile yeniden doğrulama ve e-posta değişikliği); bir servise taşınır.
  - [x] Panelden şifresiz açılan hesaba sabit ilk şifre `Campus123!` veriliyordu (formdaki ipucu yanlışlıkla `admin123` diyordu). Karar (2026-12-11): şifre zorunlu. Yeni hesapta kayıt formuyla aynı kural (`User::PASSWORD_RULE`: 8–72 karakter, harf ve rakam); düzenlemede boş şifre mevcut şifreyi korur, dolu ise aynı kural uygulanır.
- [x] **KAdmin stok giriş/çıkışı (Admin hareket) tek yetki modeline bağlanır.** (6a'da istendi; 7. aşamadaki "Yetki kontrolü tek yerde yapılır" maddesiyle birlikte yapılır.) Durum: panelde zaten var (`POST /products/stock-in`, `/products/stock-out`; `StockController` `Auth::requireRole('kadmin')` + `stocks`; Supabase'de `campusstock_record_admin_stock_movement`, 003/006). Eksikler: yetki `Actor`'da `canManageOrders` gibi tek kontrolle (rol yetkisi + kırtasiye ataması) tanımlanmıyor, controller'da dağınık; `POST /api/v1/products/adjust-stock` `denyManagementWrite` ile kapalı; Genel Admin'in stok hareketi yapıp yapmayacağı karar ister. Ürün kataloğu (ürün adı, kategori) Genel Admin'de kalır.
  - Yapıldı: yetki `Actor::canAdjustStock` (KAdmin + `stocks` yetkisi + kırtasiye ataması) tek kontrolde; `StockController` stok giriş ve çıkışı tek metotta bu kontrolü kullanır, görünümler `Auth::canAdjustStoreStock` ile aynı kararı okur. Genel Admin `403` alır (önceden de alıyordu). `POST /api/v1/products/adjust-stock` kapalı kalır (`403`); API'den stok hareketi açılması ayrı bir karar ister.
- [x] Supabase 1000 satır sınırı: `ReturnRequest::getAll` (`siparis` kırtasiye eşlemesi) ve `OrderSummary::getProductTotals` (`siparis_detay`) tüm tabloyu sayfalamadan okuyordu; tablo 1000 satırı geçince kayıt kaybolur. Repository katmanında sayfalama veya `in.(...)` ile süzme yapılır. (4. aşama code-review)
  - Yapıldı (7. aşama): `SupabaseClient::selectIn` kimlik listesini 100'lük parçalarla okur (kimlik başına çok satır varsa sıralı ve sayfalı), `selectAllPages` tabloyu 1000'lik sayfalarla okur. `iade` sayfalı; sipariş, ürün, kullanıcı, ödeme, kargo, toplam ve kalemler yalnızca ilgili kimliklerle okunur.
- [x] ~~Stok sayımı yarışı~~: kapsam dışı (K9). Sayım yolu `Product::update`'ten kaldırıldı; güncelleme miktarı yok sayar ve hareket yazmaz (testli). 014 yazılmadı.
- [ ] Saat dilimi: tarih sınırları Supabase'e saat dilimi olmadan (`tarih.gte.2026-12-11`) gidiyor, Postgres bunu UTC gece yarısı sayıyor. Uygulama saat dilimi **Europe/Istanbul** kabul edilir; sınırlar bu dilimde `DateTimeImmutable` ile kurulup ofsetli (ATOM, ör. `2026-12-11T00:00:00+03:00`) gönderilir. Gece yarısına yakın siparişler için test yazılır. (4. aşama code-review)

## 8. Kod kalitesi

- [ ] K4'e göre adlandırma birleştirilir. Modeller tek anahtar seti döndürür.
- [ ] Uydurulan varsayılanlar kaldırılır: `Order::getAll` boş sipariş durumuna "Hazırlanıyor", boş ödemeye "Nakit"/"Bekliyor" yazıyor. Bilinmeyen alan `null` döner, görünümde "—" gösterilir; `/orders/detail` bilinmeyen durumu "son durumda" diye göstermez, ayrı belirtir. (4. aşama code-review)
  - 7. aşamada repository'lere aynen taşınan uydurma varsayılanlar: Product (`store_id` 1, "Genel Kırtasiye", `status` "active"), Category (`description` ''), University ve Store (`is_active` 1, türetilmiş `code`, çalışma saati varsayılanları, "Bağımsız Şube"), Order ("Misafir Kullanıcı", "Nakit", "Bekliyor", "Hazırlanıyor", bugünün tarihi), User profili (`status` "active", boş `phone`). Her zaman boş dizi döndüren, kullanılmayan `StockMovement::getPendingMovements` 7. aşamada silindi.
- [ ] Tüm PHP dosyalarına `declare(strict_types=1)` ve tipler eklenir (şu an 106 dosyanın 17'sinde var)
- [ ] 300 satırı geçen view'lar partial'lara bölünür; inline `<script>` ve `<style>` dosyalara taşınır
- [ ] `user/index.php`'deki rotası olmayan `roles/permissions` (rol yetkileri) ve `settings/smtp/store` (SMTP ayarı) formları ya rotaya bağlanır ya silinir (4b'de fark edildi).
- [ ] Boş klasörler (`app/Middleware/`, `docs/lighthouse/`) ya kullanılır ya silinir. Artık dolu olan klasörlerdeki gereksiz `.gitkeep` dosyaları kaldırılır.

## 9. Araçlar ve belgeler

- [ ] Composer dev bağımlılıkları: PHPUnit, PHPStan, PHP-CS-Fixer. Mevcut test betiği PHPUnit'e taşınır.
- [ ] GitHub Actions: her push'ta lint, PHPStan ve testler
- [ ] README, `docs/api.md`, `docs/file-guide.md` ve `docs/requirements.md` son duruma göre güncellenir
  - `docs/api.md` kapalı yazma uçlarını (`denyManagementWrite`: ürün, kategori, üniversite yazmaları ve diğerleri) çalışıyormuş gibi anlatıyor; 7. aşamada yalnızca ürün bölümüne (2.3–2.6) not düşüldü.
