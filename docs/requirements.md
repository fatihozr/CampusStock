# 📋 CampusStock — Gereksinim Analizi & Vize Sunum Dokümanı

> Bu doküman, **İnternet Programlama** dersi `Vize Uygulama.pdf` (16 slaytlık yapı) ve `Proje değerlendirme ölçütleri (1).pdf` (100 puanlık rubrik) esas alınarak hazırlanmıştır.

---

## 1. Proje Ekibi & GitHub Adresi
* **Depo Sahibi & Tasarım:** Fatih Özer (`fatihozr`)
* **Geliştirme & Backend / Mimari:** Ahmet Burak İşleyen (`zeldasprt`)
* **GitHub Deposu:** https://github.com/fatihozr/CampusStock
* **Ana dal:** `main`. Her push ve pull request'te GitHub Actions (`.github/workflows/ci.yml`) PHP 8.2 ve 8.6 üzerinde söz dizimi ve test kontrollerini, PHP 8.2 üzerinde ayrıca biçim (PHP-CS-Fixer) ve statik analiz (PHPStan) kontrollerini çalıştırır.

---

## 2. Proje Adı, Amacı ve Özeti
* **Proje Adı:** **CampusStock** — Üniversiteye Özel Kırtasiye Sipariş ve Stok Yönetim Platformu
* **Projenin Amacı:** Üniversite öğrencilerinin yalnızca kendi üniversitelerindeki kampüs kırtasiyelerinden ürün seçip sipariş verebilmesini, kırtasiye yöneticilerinin ise stok takibi, kategori yönetimi, sipariş durumu ve iade süreçlerini tek bir web yönetim panelinden yönetebilmesini sağlamak.
* **Proje Özeti:** PHP 8.2+ (MVC & RESTful API) tabanlı, tek yönlendiricili (`routes/web.php`), Supabase (REST API + Auth) veri katmanına sahip (yalnızca Supabase ile çalışır), Bootstrap 5.3 + Vanilla JS arayüzlü tam kapsamlı bir kırtasiye yönetim platformudur.

---

## 3. Kullanılan Teknolojiler
* **Backend:** PHP 8.2+, PSR-4 Autoloading, MVC + Service Layer (`OrderService`, `OrderStatusService`, `ReturnService`) + Repository katmanı (`app/Repositories/`)
* **Frontend:** HTML5 (Semantik + WCAG 2.2 AA), CSS3 (Özel Tasarım Sistemi + Dark/Light Tema + `prefers-reduced-motion`), Vanilla JavaScript ES modülleri (`Fetch API`, `Chart.js`; formlar ve silme onayları Bootstrap modal ve tarayıcının `confirm` penceresiyle), Bootstrap 5.3
* **Kalite Araçları:** Composer betikleri (`composer check`): PHPUnit 11 (bellek içi repository'lerle, Supabase'e bağlanmadan), PHPStan seviye 5, PHP-CS-Fixer (PSR-12), tüm PHP dosyalarında `php -l`
* **Veritabanı Tasarımı:** `docs/er-diyagrami.drawio` ER Diyagramı (Supabase şeması)
* **Güvenlik:** Supabase Auth (şifreler uygulamada tutulmaz), CSRF Token (`App\Helpers\Csrf`), XSS koruması (`htmlspecialchars`), HttpOnly/SameSite çerezler, OWASP HTTP başlıkları (`App\Helpers\SecurityHeaders`: Content-Security-Policy, HTTPS'te HSTS), giriş denemesi sınırı (`App\Services\LoginThrottle`: aynı e-posta ve IP'den 15 dakikada 5 deneme; deneme şifreden önce dosya kilidiyle sayılır), Bearer Token API kimlik doğrulama. Şifremi unuttum akışı planlanıyor.

---

## 4. Veriye Dayalı Gereksinimler (10 Adet)
1. **Üniversite Verisi:** `id`, `ad`, `il`, `adres`, `telefon` bilgileri tutulmalıdır.
2. **Kırtasiye Şube Verisi:** `id`, `universite_id`, `ad`, `adres`, `telefon`, `vergi_no`, `calisma_saatleri` kaydedilmelidir.
3. **Kullanıcı & Yönetici Verisi:** `id`, `ad`, `soyad`, `email`, `telefon`, `rol` ve adres alt alanları (`il`, `ilce`, `sokak`, `mahalle`, `zip_code`) saklanmalıdır. Şifre Supabase Auth'ta tutulur.
4. **Kategori Verisi:** Kırtasiye ürünlerini gruplamak için `kategori_id` ve `kategori_adi` tutulmalıdır; ürün sayısı ürünlerden hesaplanır.
5. **Ürün & Stok Verisi:** Ürün için `urun_id`, `kategori_id`, `urun_adi`, `aciklama`, `gorsel_url`; stok (kırtasiye × ürün) için `fiyat` ve `mevcut_miktar` saklanmalıdır.
6. **Stok Hareket Verisi:** Kırtasiye × ürün için her değişiklikte `tarih`, `miktar`, `hareket_tipi` (sipariş hareketi veya admin giriş/çıkışı) ve `aciklama` tutulmalıdır. Stok miktarı yalnızca bu kayıtla değişir.
7. **Sepet Verisi:** Öğrenci başına tek sepet (`sepet_id`, `kullanici_id`, `olusturma_tarihi`) ve kırtasiye × ürün adetleri (`sepet_urun`: `urun_id`, `kirtasiye_id`, `adet`) saklanmalıdır; tutar stok fiyatından sunucuda hesaplanır.
8. **Sipariş & Sipariş Detayı Verisi:** `siparis_id`, `kullanici_id`, `kirtasiye_id`, `tarih`, `siparis_durum`; kalemlerde `adet`, `birim_fiyat`, `puan` ve `yorum` tutulmalıdır. Toplam tutar kalemlerden hesaplanır.
9. **Ödeme & Kargo Verisi:** `odeme_yontemi`, `odeme_durumu`, `odeme_tutar`, `kart_sahibi`, `kart_son4` (tam kart numarası ve CVV saklanmaz), `kargo_firmasi`, `takip_no`, `tahmini_teslim`, `kargo_durumu`, `kargo_ucreti` takip edilmelidir.
10. **İade Verisi:** `iade_id`, `siparis_id`, `urun_id`, `iade_nedeni`, `iade_tarihi`, `iade_durumu`, `iade_tutari` kayıt altına alınmalıdır.

---

## 5. İşleve Dayalı Gereksinimler (10 Adet)
1. Ziyaretçi oturum açmadan ana sayfada (`/`) sitenin ne işe yaradığını, nasıl çalıştığını, rolleri ve kırtasiyesi olan kampüsleri (kırtasiye adı, adresi, çalışma saatleri) görebilmeli; buradan kayda, girişe ve kırtasiye başvurusuna geçebilmelidir. Kullanıcılar güvenli giriş/çıkış yapabilmeli ve rolüne göre yetkilendirilmelidir. Girişten sonra öğrenci doğrudan mağazaya (`/shop`), KAdmin ve Genel Admin yönetim panosuna (`/dashboard`) gider; öğrencinin ayrı bir panosu yoktur. Öğrenci sayfalarında üstte Mağaza, Siparişlerim ve hesap menüsü (Üniversitem, Kırtasiye başvurusu, E-posta ayarları, Çıkış) bulunur.
2. Genel Admin kategori, üniversite, kırtasiye ve katalog ürünü ekleyip düzenleyebilmeli; geçmişi olmayan ürünü, ürünü olmayan kategoriyi, kırtasiyesi ve öğrencisi olmayan üniversiteyi, stoğu, siparişi ve yöneticisi olmayan kırtasiyeyi silebilmeli (bağlı veri varsa silme reddedilir ve nedeni söylenir); KAdmin katalogdaki ürünü kırtasiyesine ekleyip fiyatını belirleyebilmeli, katalogda olmayan ürünü ekleyebilmeli ve stok giriş/çıkışı yapabilmelidir.
3. Arama kutusu ile ürün saniyeler içinde bulunabilmelidir.
4. Kritik stok seviyesinin altına düşen ürünler sistem tarafından otomatik işaretlenip bildirim üretmelidir. Stok hareketleri (`/products/movements`, `GET /api/v1/stock-movements`) kırtasiye (yalnızca Genel Admin), ürün, giriş/çıkış, hareket türü ve tarih aralığına göre süzülebilmeli ve sayfa sayfa (25 kayıt) listelenmelidir; KAdmin yalnızca kendi kırtasiyesinin hareketlerini görür.
5. Öğrenci mağazada (`/shop`) kendi üniversitesindeki bütün kırtasiyelerin stoktaki ürünlerini tek listede görmelidir. Her üründe kampüste stokta olan en düşük fiyat ve o fiyatı veren kırtasiye gösterilmelidir. Ürün detayında (`/shop/products/{id}`) ürünü stokta tutan kırtasiyeler fiyata göre artan sırada, fiyat ve stokla listelenmelidir. Sepet öğrenci başına tektir ve kırtasiyeye göre gruplanır. Fiyat, miktar, grup ve sepet toplamı Supabase stok kayıtlarından sunucuda hesaplanmalıdır. Ürün eklemek ve adet değiştirmek sayfayı yenilemeden yapılmalıdır (`/api/v1/cart/*`; JavaScript yoksa `/shop/cart/*` formları). Görünen ürünlerin adı, fiyatı ve stoğu Sesli Oku düğmesiyle tarayıcının Türkçe sesiyle dinlenebilmelidir.
6. Öğrenci sepetteki bütün kırtasiyelerin ürünlerini tek onayla sipariş edebilmelidir: her kırtasiye için ayrı sipariş oluşur ve ya hepsi oluşur ya hiçbiri. Kargo ücreti her kırtasiyenin siparişi için ayrı hesaplanır. Sipariş verildiğinde ürün stoğu düşmeli ve stok hareketi kaydedilmelidir; sipariş durumu yalnızca izinli geçişlerle değişmelidir. Gel-Al siparişinin teslim kodu (`CS-0012-7K3P-M4QX`) yalnızca öğrenciye gösterilir; kırtasiye siparişi bu kodla bulur ve yalnızca kodla teslim edebilir (`/orders/pickup`). Kod, sunucudaki gizli anahtarla imzalanır (8 karakterlik imza); sipariş numarasından tahmin edilemez ve adreste (URL) taşınmaz. Kargolu sipariş önce kargoya verilir, sonra teslim edilir; kargoya verilmeden teslim edilemez. Kargolu sipariş yalnızca kargo firması (listeden) ve takip numarasıyla, isteğe bağlı tahmini teslim tarihiyle kargoya verilir; bilgi ve durum tek veritabanı işleminde yazılır. Öğrenci "Siparişlerim" (`/account/orders`) sayfasında her siparişin içeriğini (ürün, adet, tutar), adımlarını (Gel-Al: Sipariş alındı → Hazırlanıyor → Teslim edildi; kargo: araya Kargoda girer), Gel-Al teslim kodunu ya da kargo firması, takip numarası ve tahmini teslimi görür. Kargolu siparişin detayında (`/orders/detail`) kırtasiye, paketi gönderebilmek için öğrencinin telefonunu ve profilindeki teslimat adresini görür; Gel-Al siparişinde bu bilgiler gösterilmez. Şemada siparişe özel adres tutulmadığından öğrencinin güncel profil adresi kullanılır. Adımların tarihi gösterilmez: veritabanında durum geçmişi tutulmuyor.
7. Öğrenci teslim edilmiş siparişindeki bir ürün satırı için iade talebi açabilmeli; kırtasiye onayladığında ürün stoğu geri yüklenmelidir. Aynı satıra 1-5 puan ve isteğe bağlı yorum (en fazla 500 karakter) verebilmeli, değiştirebilmeli ve silebilmelidir. Ürün sayfası ortalama puanı, puan sayısını ve en yeni 10 yorumu gösterir; yorumu yazanın yalnızca adı ve soyadının baş harfi görünür.
8. Üniversite ve kampüs kırtasiye şubeleri yönetim panelinden eklenip listelenebilmeli, düzenlenebilmeli ve bağlı verisi yoksa silinebilmelidir. Öğrenci kendi üniversitesinde kırtasiye açmak için başvurabilmeli, bekleyen başvurusunu geri çekebilmelidir. Genel Admin başvuruyu onaylayınca kırtasiye açılmalı ve öğrencinin hesabı aynı e-posta ve şifreyle o kırtasiyenin yöneticisi (KAdmin) olmalıdır; reddederken yazdığı gerekçe öğrenciye gösterilmelidir. Bir yönetici yalnızca bir kırtasiyeyi, bir kırtasiye yalnızca bir yöneticiyi alır. Başvurular şimdilik sunucuda geçici bir dosyada tutulur; Supabase'de başvuru tablosu planlanıyor.
9. Üye kayıtları adres detaylarıyla (il, ilçe, mahalle, sokak, zip) panelde listelenebilmeli; kullanıcılar Genel Admin tarafından eklenip düzenlenebilmelidir.
10. Harici frontend/mobil istemciler için RESTful JSON API (`GET`, `POST`, `PUT`, `DELETE`) ve CORS desteği sunulmalıdır: giriş, token yenileme ve kayıt (`/api/v1/auth/*`), üniversite, kırtasiye, kategori, ürün, sepet, sipariş, iade, puan, kırtasiye başvurusu, stok hareketi, üye ve rapor kaynakları. Sunucunun çalıştığı `GET /api/health` ile denetlenir. Uçların tam listesi `docs/api.md`'dedir.

---

## 6. Örnek Fonksiyonlar (5 Adet)
1. `OrderService::createOrders()` — Sepetteki her kırtasiye için ayrı siparişi Supabase stok fiyatlarıyla oluşturur; hepsi tek işlemde yazılır, biri reddedilirse hiçbiri oluşmaz. `ShopService::catalog()` kampüsteki en düşük fiyatı, `ShopService::productOffers()` ürünün satıcılarını fiyata göre artan sırada verir.
2. `OrderStatusService::changeStatus()` / `deliverPickup()` — Sipariş durumunu izinli geçişlere göre değiştirir; iptalde stoğu geri ekler. Gel-Al siparişi yalnızca imzalı teslim koduyla (`PickupCode`) teslim edilir.
3. `ReturnService::createRequest()` / `approve()` — Öğrencinin iade talebini doğrular; onayda stoğu atomik olarak geri ekler.
4. `Product::adjustStock()` — Stok değişikliğini `StockMovement` kaydıyla yapar; miktar yalnızca bu hareketle değişir.
5. `Auth::hasPermission()` / `Csrf::verify()` — Kullanıcının rol yetkisini ve form güvenliğini doğrular.

---

## 7. Örnek Kullanıcı Senaryoları (11 Adet)
1. **Gel-Al teslimi:** Öğrenci kasada "Siparişlerim" sayfasındaki teslim kodunu söyler. KAdmin menüden **Teslim Kodu** sayfasını açar, kodu yazar; siparişin öğrencisini ve ürünlerini görür, **Teslim et** der. Sipariş "Teslim edildi", teslimde ödenecekse ödeme "Ödendi" olur. Kod yanlışsa ya da başka kırtasiyenin siparişiyse "bulunamadı" uyarısı çıkar.
1b. **Sipariş takibi:** Öğrenci "Siparişlerim" sayfasını açar. Kargolu siparişinin "Kargoda" adımında olduğunu, kargo firmasını ve takip numarasını görür; Gel-Al siparişinde kasada söyleyeceği teslim kodu yazar. İptal edilen siparişte adımlar yerine "Bu sipariş iptal edildi." uyarısı vardır.
1c. **Puan ve yorum:** Öğrenci teslim aldığı siparişte ürün satırındaki **Puan ver** düğmesine basar, 1-5 arası puanı seçer, isterse yorum yazar ve kaydeder. Satırda yıldızlar ve yorumu görünür; sonra **Değerlendirmeyi düzenle** ile değiştirebilir ya da silebilir. Ürün sayfasında ortalama puan ve yorumlar "Ali K." biçiminde yazarla listelenir. Teslim edilmemiş siparişte puan verilemez.
2. **Kritik Stok Uyarısı & Girişi:** Yönetici üst bardaki bildirim zilinde kritik stok uyarısını görür, `/products?tab=critical` sayfasına gider ve "Stok Girişi" modalından stok ekler.
3. **Öğrenci iadesi:** Öğrenci `/account/orders` sayfasında teslim edilmiş siparişin ürün satırından iade talebi açar; KAdmin `/returns` sayfasından talebi onaylar ve ürün stoğa geri döner.
4. **Kampüs Şubesi Ekleme:** Genel Admin `/stores` sayfasından yeni üniversite ve kırtasiye şubesi tanımlar.
5. **Yeni ürün:** KAdmin `/products/catalog` sayfasında ürünü arar; varsa fiyat ve açılış stoğuyla kırtasiyesine ekler, yoksa `/products/create` ile adını, kategorisini, görselini, fiyatını ve stoğunu girer. Ürün o kırtasiyede satışa açılır; hatalı girdide form alan alan uyarır.
6. **Harici Frontend API Girişi:** React/mobil istemci `POST /api/v1/auth/login` ile Bearer token alır ve `GET /api/v1/stores/1/products` ile ürünleri çeker.
7. **Fiyat karşılaştırma ve sepet:** Öğrenci `/shop` sayfasını açar ve kampüsündeki bütün ürünleri görür. Öğrenci girişten sonra doğrudan bu sayfaya gelir. Her kartta kampüsteki en ucuz fiyat, o fiyatı veren kırtasiye ve ürünün kaç kırtasiyede satıldığı ("3 kırtasiyede", bağlantı değil düz metin) vardır. Kartın herhangi bir yerine basınca (klavyede Tab ile karta gelip Enter) ürün detayı açılır; ürünü satan kırtasiyeler en ucuzdan başlayarak fiyat ve stokla listelenir; öğrenci istediği kırtasiyenin satırında adedi **− 1 +** ile seçip **Sepete ekle** der. Kartta da adet önce seçilir; karttaki **Sepete ekle** seçilen adedi en ucuz kırtasiyeden ekler, kartta "Sepette: N adet" yazar ve sayfa yenilenmez. Adet seçici ve düğmeler kartın detay bağlantısını tetiklemez. Sağdaki sepet şeridinde (telefonda sağ alttaki düğmeyle açılan panelde) kalemler kırtasiyeye göre gruplanır; − ve + basıldığı anda adet ve tutar güncellenir, istek son basıştan kısa süre sonra tek seferde gönderilir. İstek başarısız olursa adet eski değerine döner; bekleyen değişiklik varken sipariş verilemez. Stoktan fazla eklemek istenirse "Yetersiz stok" uyarısı çıkar. **Siparişi tamamla** teslimat ve ödeme penceresini açar; onaydan sonra `/account/orders` sayfasında her kırtasiye için ayrı bir sipariş görünür. Bir kırtasiyenin fiyatı o sırada değişmişse hiçbir sipariş oluşmaz ve öğrenci sepeti kontrol etmesi için uyarılır.
8. **Kırtasiye başvurusu:** Öğrenci üst çubuktaki hesap menüsünden **Kırtasiye başvurusu** sayfasına (`/store-application`) gider; kırtasiye adını, adresini, telefonunu, vergi numarasını ve çalışma saatlerini girer; hatalı alanlar formda tek tek işaretlenir. Genel Admin **Kırtasiye Başvuruları** sayfasında (`/store-applications`) başvuruyu görür ve onaylar. Kırtasiye öğrencinin üniversitesinde açılır; öğrenci çıkış yapıp aynı bilgilerle girdiğinde kırtasiye paneline yönlenir ve üye listesinde artık görünmez. Reddedilen başvuruda öğrenci gerekçeyi kendi sayfasında görür.
9. **İlk ziyaret:** Ziyaretçi site adresini açar; ana sayfada (`/`) adımları ve kırtasiyesi olan bütün kampüsleri kırtasiyeleriyle görür, **Öğrenci olarak kayıt ol** ile kayıt sayfasına geçer. Oturumu açık öğrenci aynı sayfada **Mağazaya git**, yönetici **Panele git** bağlantısını görür. Kırtasiye listesi yüklenemezse sayfa yine açılır ve kısa bir uyarı gösterilir.
10. **Kayıt ve aydınlatma metni:** Ziyaretçi kayıt formunu doldurur; gönder düğmesinin üstündeki **aydınlatma metnini okudum** kutusu işaretlenmeden form gönderilmez ve kutunun altında "Aydınlatma metni onayı zorunludur." yazar. Bağlantı metni (`/kvkk`) yeni sekmede açar; hangi verilerin neden tutulduğu, kimlere aktarıldığı ve KVKK m.11 hakları yazar. Form değiştirilip onaysız gönderilse de sunucu kaydı `422` ile reddeder.
11. **Hatalı giriş denemesi:** Biri aynı bilgisayardan (aynı IP) aynı e-postayla 15 dakika içinde 5 kez yanlış şifre girer. 6. denemede şifre Supabase'e gönderilmeden "Çok fazla hatalı giriş denemesi. Lütfen N dakika sonra tekrar deneyin." mesajı çıkar; API istemcisi `429`, "daha sonra tekrar deneyin" mesajı, `Retry-After` başlığı ve `errors.retry_after` (saniye) alır. Öğrenci kendi bilgisayarından (başka IP) girişini sürdürebilir.

---

## 8. Kullanıcı Rolleri ve Yetkiler
* **Genel Admin (`admin`):** Tüm üniversiteler, kırtasiyeler, kullanıcılar, roller, raporlar ve stok işlemleri üzerinde tam yetki. Kırtasiye başvurularını onaylar veya gerekçesiyle reddeder. Panosunda (`/dashboard`) kırtasiyeleri seçtiği ay ve üniversiteye göre karşılaştırır: satıştaki ürün, kritik stok, sipariş sayısı, ciro (iptaller hariç) ve bekleyen iade; tablo ve ciro grafiği.
* **Kırtasiye Yöneticisi (`kadmin`):** Tek bir kırtasiyeye bağlıdır; o kırtasiyenin ürünlerini, stok giriş/çıkışlarını, siparişlerini (durum güncelleme) ve iade taleplerini yönetir. Kargolu siparişte öğrencinin telefonunu ve teslimat adresini görür. Ürünün ad, açıklama ve görselini yalnızca tek satıcısı kendi kırtasiyesiyken değiştirir; başka kırtasiye de satıyorsa bu yetki Genel Admin'dedir. Panosunda (`/dashboard`) bugünkü siparişleri (hazırlanması gerekenler önce), seçtiği ayın en çok satan 5 ürününü ve kritik stokları görür; kritik stoktaki "Stok gir" bağlantısı ürünün stok giriş penceresini açar.
* **Üye / Öğrenci (`uye`):** Kendi üniversitesindeki kırtasiyeleri görüntüler, sepet oluşturur, sipariş verir ve iade talebi açar. Kendi üniversitesinde kırtasiye açmak için başvurabilir; başvurusu onaylanınca hesabı KAdmin olur. Teslim aldığı ürünlere puan verir ve yorum yazar.

---

## 9. İstemci Mimarisi, Backend İletişimi ve Doğrulama
* **Routing:** Web ve `/api/v1/*` rotaları `routes/web.php`'de tanımlanır ve `app/Config/Router.php` üzerinden yönetilir.
* **Backend İletişimi:** İstemci `fetch()` ile JSON gönderir; sunucu standart HTTP durum kodları (`200`, `201`, `400`, `401`, `403`, `404`, `405`, `409`, `422`, giriş sınırında `429`) ve UTF-8 JSON yanıtı döner.
* **Doğrulama:** İstemci tarafında HTML5 + Bootstrap `.needs-validation`, sunucu tarafında ise CSRF token, zorunlu alan kontrolü, sayısal sınır ve tip doğrulaması yapılır.

---

## 10. Backend UML Sınıf ve Fonksiyon Diyagramı

Aşağıdaki UML sınıf diyagramları, CampusStock backend'inde **sık kullanılan** çekirdek sınıfları ve **ana** public metot imzalarını özetler (**Core/Config/Helpers**, **Services**, **Models**, **Controllers**). Tam liste `app/` altındaki kaynak kodda ve uçlar `docs/api.md`'dedir; repository arayüzleri ve API denetleyicileri diyagrama alınmamıştır.

### 10.1 Çekirdek Altyapı, Güvenlik & Servis Katmanı (Core, Helpers, Services)

```mermaid
classDiagram
    class App {
        -array config
        +init() void
        +get(string key, mixed default) mixed
        -loadEnv() void
    }

    class Router {
        +get(string path, array|callable handler)$ void
        +post(string path, array|callable handler)$ void
        +put(string path, array|callable handler)$ void
        +delete(string path, array|callable handler)$ void
        +options(string path, array|callable handler)$ void
        +any(string path, array|callable handler)$ void
        +dispatch()$ void
    }

    class Auth {
        +init()$ void
        +check()$ bool
        +user()$ array
        +login(array user)$ void
        +logout()$ void
        +requireAuth()$ void
        +requireLogin()$ void
        +homePath()$ string
        +requireGuest()$ void
        +hasPermission(string module)$ bool
        +isAdmin()$ bool
        +isManager()$ bool
        +canManageCatalog()$ bool
        +canManageOrders(int storeId)$ bool
        +canAdjustStoreStock(int storeId)$ bool
        +hasRole(string|array roles)$ bool
        +requirePermission(string module)$ void
        +requireRole(string|array roles)$ void
    }

    class Csrf {
        +token()$ string
        +field()$ string
        +verify(string token)$ bool
    }

    class SecurityHeaders {
        +nonce()$ string
        +headers(bool https, string imageOrigin)$ array
        +originOf(string url)$ string
        +send(bool https, string appOrigin, string storageOrigin)$ void
    }

    class LoginThrottle {
        +MAX_ATTEMPTS = 5
        +WINDOW_SECONDS = 900
        +fromEnvironment()$ LoginThrottle
        +clientIp(array server, bool trustProxy)$ string
        +isServiceOutage(Throwable e)$ bool
        +attempt(string email, string ip) int
        +release(string email, string ip) void
        +clear(string email, string ip) void
    }

    class ReturnService {
        +createRequest(Actor actor, int orderId, int productId, string reason) int
        +decide(Actor actor, int returnId, string decision) ReturnStatus
        +approve(Actor actor, int returnId) void
        +reject(Actor actor, int returnId) void
    }

    class OrderStatusService {
        +changeStatus(Actor actor, int orderId, string newStatus) OrderStatus
        +panelOptions(array order) array
        +findPickup(Actor actor, string code) array
        +deliverPickup(Actor actor, string code) array
        +ship(Actor actor, int orderId, array input) array
    }

    class PickupCode {
        +missingSettings()$ array
        +for(int orderId)$ string
        +orderIdFrom(string code)$ int
    }

    class ReviewService {
        +save(Actor actor, int orderId, int productId, array input) array
        +delete(Actor actor, int orderId, int productId) void
        +forProduct(int productId) array
    }

    class OrderService {
        +createOrder(int studentId, array data) array
        +createOrders(int studentId, array data) array
    }

    class ProductCatalogService {
        +createProduct(Actor actor, int storeId, array input, array image) array
        +updateProduct(Actor actor, int storeId, int id, array input, array image) array
        +deleteProduct(Actor actor, int id) void
        +addToStore(Actor actor, int storeId, int productId, array input) array
        +updatePrice(Actor actor, int storeId, int productId, array input) array
        +canEdit(Actor actor, int storeId, int productId) bool
        +canDelete(Actor actor) bool
        +catalogForStore(Actor actor, int storeId, string search) array
    }

    ReturnService --> Order : kullanir
    OrderStatusService --> Order : kullanir
    Order --> PickupCode : kullanir
    ReviewService --> Order : kullanir
    ProductCatalogService --> Product : kullanir
```

### 10.2 Veri Modelleri Katmanı (Models)

```mermaid
classDiagram
    class Product {
        +getAll(array filters) array
        +find(int id, int storeId) array
        +getCriticalStock(int limit, int storeId) array
        +getCriticalStockCount(int storeId) int
        +adjustStock(int productId, float quantityChange, string type) bool
        +decreaseStock(int productId, float quantity) bool
        +increaseStock(int productId, float quantity) bool
        +getStoreStockSnapshot(int storeId) array
        +getInventoryValue(int storeId) float
        +count(array filters) int
        +stockRows(array storeIds) array
    }

    class Category {
        +getAll() array
        +find(int id) array
        +create(string name) int
        +update(int id, string name) array
        +delete(int id) void
    }

    class University {
        +getAll() array
        +find(int id) array
        +create(array data) array
        +update(int id, array data) array
        +delete(int id) void
    }

    class Store {
        +getAll(int universityId) array
        +find(int id) array
        +create(array data) array
        +update(int id, array data) array
        +delete(int id) void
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
        +createOrders(array orders) array
        +findById(int id) array
        +findByOrderNo(string orderNo) array
        +findByPickupCode(string code) array
        +getOrderItems(int orderId) array
        +withItems(array orders) array
        +getAll(array filters) array
        +changeStatus(int id, OrderStatus next, string managerId) void
        +ship(int id, string carrier, string trackingNo, string estimatedDelivery, string managerId) void
        +saveReview(int orderId, int productId, int rating, string comment) void
        +deleteReview(int orderId, int productId) void
        +productReviews(int productId) array
        +orderNo(int id)$ string
    }

    class StockMovement {
        +getRecent(int limit) array
        +getAll(array filters) array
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
        +status() string
        +forget(string token) void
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
        +register() void
        +handleLogin() void
        +logout() void
    }

    class DashboardController {
        +index() void
        +globalSearch() void
    }

    class StockController {
        +index() void
        +detail() void
        +stockIn() void
        +stockOut() void
        +movements() void
    }

    class OrderController {
        +index() void
        +detail() void
        +updateStatus() void
        +pickup() void
        +findPickup() void
        +deliverPickup() void
        +ship() void
    }

    class ReturnController {
        +index() void
        +updateStatus() void
    }

    class StoreController {
        +index() void
        +storeUniversity() void
        +storeBranch() void
        +updateUniversity() void
        +updateBranch() void
        +deleteUniversity() void
        +deleteBranch() void
    }

    class CategoryController {
        +index() void
        +store() void
        +update() void
        +delete() void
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
