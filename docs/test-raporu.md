# Test raporu

Testler PHPUnit ile çalışır ve Supabase'e bağlanmaz (`tests/Repositories/` altındaki bellek içi depolar). Tüm kontroller: `composer check`.

## Son sonuç (17.12.2026)

| Kontrol | Sonuç |
|---|---|
| Söz dizimi (`composer lint`) | 248 dosya temiz |
| Biçim (`composer cs`, PSR-12) | Düzeltilecek dosya yok |
| Statik analiz (`composer stan`, seviye 5) | Hata yok |
| Testler (`composer test`) | 310 test, 1101 doğrulama, hepsi geçti |

Dört kontrol `vendor/bin` altındaki araçlarla tek tek çalıştırıldı (`composer check` ile aynı adımlar). Yerel PHP 8.4'tür; proje 8.2+ hedefler. CI sonucu ayrıca kontrol edilmelidir.

Önceki sonuç (13.12.2026): 244 dosya, 298 test, 994 doğrulama. Aradaki 6 test bu turdaki panel düzeltmeleri içindir (Genel Admin'e kapalı teslim kodu, Üyeler sayfası, birleşik hareket filtresi, panel teması).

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

## Mağaza ve sepet senaryoları (`tests/Feature/CartApiTest.php`, `tests/Feature/ShopViewTest.php`, `tests/Feature/CartTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Ürünü sepete ekleme, aynı ürünü tekrar ekleme | `201`, adet 1 → 2 |
| Başarılı | Adedi 5 yapma, 0 yapma, ürünü çıkarma | `200`; toplam, teslimat tutarları ve `can_checkout` yanıtta |
| Hatalı girdi | Stoktan fazla adet | `422`, "Yetersiz stok" mesajı, sepete yazılmaz |
| Hatalı girdi | Eksik ürün, metin adet, eksi adet, kırtasiye yok, yolda geçersiz kimlik | `422` alan hatalarıyla, yolda `400` |
| Yetkisiz | Başka üniversitenin kırtasiyesi | `403` |
| Yetkisiz | Oturumsuz; KAdmin ve Genel Admin | `401`; `403` |
| Ekran | Afiş kaldırıldı; sepet şeridi, kalem şablonu ve sipariş penceresi çiziliyor | PHP uyarısı yok, gerekli kimlikler var |
| Ekran | Sepetteki ürünün kartında − adet +, olmayanda "Sepete ekle"; stok sınırında + kapalı | Formlar JS olmadan da `/shop/cart/*`'e gider |
| Ekran | `shop.js` sepeti yalnızca `api.js` ile değiştirir | `fetch` ve sayfa yenileme yok |
| Başarılı | İki kırtasiyeden ürün eklenir | Tek sepet, kırtasiyeye göre iki grup; kargo ücreti kırtasiye başına toplanır |
| Hatalı girdi | Ürünü satmayan kırtasiyeden ekleme; kalem silmede kırtasiye yok | `422` |
| Ekran | Gruplu sepet şeridi, kalem anahtarı ürün:kırtasiye; ürün detay sayfası ve boş durumu | PHP uyarısı yok, satıcılar verilen sırada, en ucuzda "En uygun" |

## Fiyat karşılaştırma ve çok kırtasiyeli sipariş (`tests/Feature/MultiStoreShopTest.php`, `tests/Feature/CartApiTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Kartta en düşük fiyat | Stokta olan en ucuz kırtasiye; stoğu 0 olan ve başka üniversitedeki kırtasiye hesaba girmez |
| Başarılı | Fiyat eşitliği | Stoğu çok olan kırtasiye önce |
| Başarılı | Ürün detayı ve `GET /api/v1/products/{id}/stores` | Satıcılar fiyata göre artan, fiyat ve stokla; stoğu 0 olan listede yok |
| Başarılı | Kırtasiye süzgeci (`/shop?store_id=`) | Yalnızca o kırtasiyenin ürünleri ve fiyatı; stok yenilemesi de aynı süzgeçle |
| Başarılı | İki kırtasiyeli sepetten tek onay (`POST /api/v1/cart/checkout`) | `201`, iki sipariş, her biri kendi fiyatı ve kargo ücretiyle; sepet boşalır, iki stok da düşer |
| Hatalı durum | İkinci kırtasiyenin siparişinde fiyat değişmiş | `409`; ilk sipariş, stok düşüşü ve sepet temizliği geri alınır (hepsi ya da hiçbiri) |
| Hatalı durum | Bir gruptaki kalem stok üstünde | `422`, hiçbir sipariş yok, sepet olduğu gibi |
| Hatalı girdi | Boş sepet, geçersiz teslimat türü; bilinmeyen ürün; yolda harfli kimlik | `422`; `404`; `400` |
| Yetkisiz | Başka üniversitenin kırtasiyesine süzme veya stok görme; yöneticinin satıcı listesi veya sipariş isteği; oturumsuz | `403`; oturumsuz `401` |
| Kural | Başka üniversitedeki kırtasiyeden kalan sepet satırı | Gösterilmez ve siparişe girmez |
| Veritabanı | 017 betiği | Tek fonksiyon, her kırtasiye için 009 fonksiyonunu çağırır, üniversite denetler; yalnızca `service_role` çalıştırır; tablo değiştirmez |

## Kırtasiye başvurusu senaryoları (`tests/Feature/StoreApplicationTest.php`, `tests/Feature/UserAccountTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Öğrenci başvurur, Genel Admin onaylar | Kırtasiye öğrencinin üniversitesinde açılır; aynı e-posta ve şifreyle giriş KAdmin olur; üye listesinde görünmez |
| Başarılı | Genel Admin gerekçeyle reddeder | Öğrenci gerekçeyi görür, hesap öğrenci kalır |
| Başarılı | Geçici dosya deposu | Kaydeder, okur, günceller, siler; dosya yoksa boş liste |
| Hatalı girdi | Boş ad, adres, telefon; harfli vergi no; 25:00 saati; kapanış açılıştan önce | `422`, alan alan mesaj, kayıt yok |
| Hatalı girdi | Kullanılan vergi no, ikinci bekleyen başvuru, aynı vergi noyla bekleyen başvuru | `409` |
| Hatalı girdi | Gerekçesiz ret, geçersiz durum, profili veya üniversitesi olmayan öğrenci | `422` |
| Yetkisiz | KAdmin veya Genel Admin başvurusu, öğrencinin onayı, KAdmin'in reddi, oturumsuz liste | `403` (API'de oturumsuz `401`) |
| Yetkisiz | Başkasının başvurusunu görme veya geri çekme | `404` |
| Kural | Sonuçlanmış başvuruyu yeniden onaylama veya geri çekme | `409` |
| API | `GET`, `POST`, `PUT`, `DELETE` ve geçersiz yol kimliği | `200`, `201`, `200`, `200`, `400` |
| Ekran | Başvuru formu ve Genel Admin listesi; menü bağlantıları | Her alanın etiketi ve hata yeri var, çıktı kaçışlı, PHP uyarısı yok |
| Kural | Yönetici formu (`UserAccountTest`) | Tek kırtasiye seçilir; birden fazla kırtasiye ve yöneticisi olan kırtasiye reddedilir |

## Ana sayfa, iskelet ve ortak bileşenler (`tests/Feature/HomePageTest.php`, `tests/Feature/LayoutTest.php`, `tests/Feature/ComponentsTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Ana sayfa verisi | Yalnızca kırtasiyesi olan üniversiteler, Türkçe sırayla; kırtasiyede yalnızca ad, adres, saat (vergi no ve telefon yok) |
| Başarılı | `GET /` | Oturum istemez, `HomeController::index`'e gider |
| Ekran | Ziyaretçi ve oturum açmış kullanıcı | Ziyaretçi giriş/kayıt, öğrenci "Mağazaya git" (`/shop`), yönetici "Panele git" (`/dashboard`) görür; tek `<h1>`; adlar kaçışlı |
| Hatalı durum | Kırtasiye yok / Supabase hatası | Boş durum; hata olursa sayfa açılır, kısa uyarı çıkar, teknik ayrıntı yalnızca loga yazılır |
| Kural | Tek iskelet | `<!DOCTYPE>` yalnızca `partials/header.php` ve bağımsız hata sayfalarında |
| Güvenlik | CDN dosyaları | Her jsdelivr dosyası sabit sürümlü, `sha384` bütünlük kontrollü ve `crossorigin`; Chart.js yalnızca panoda |
| Ekran | Flash, sayfa başlığı, boş durum, durum rozeti | Değerler kaçışlı; hata `role="alert"`, başarı `role="status"`; rozet rengi duruma göre; boş durumda "—" |
| Kural | Kopya yok | Hiçbir sayfa flash mesajını kendisi basmaz; durum rozetleri ortak bileşenden gelir |
| Başarılı | `GET /robots.txt`, `GET /sitemap.xml` | `HomeController`'ın herkese açık rotaları; kökte statik kopya ve `.htaccess`/`router.php` izin kaydı yok |
| Başarılı | `APP_URL=https://campusstock.onrender.com` | robots.txt `Disallow: /api/` ve tam adresli `Sitemap`; site haritası geçerli XML, yalnızca `/`, `/login`, `/register`, `/kvkk`; `localhost` ve `dashboard` geçmez |
| Hatalı durum | `APP_URL` boş | robots.txt `Sitemap` satırı yazmaz; sitemap.xml **404** ve boş gövde (adres uydurulmaz) |

375 px ve 1280 px ekran görüntüleriyle elle bakıldı: ana sayfada yatay kaydırma yok, menü düğmeleri tek satırda.

## Öğrencinin başlangıç sayfası ve üst çubuk (`tests/Feature/StudentLandingTest.php`, `tests/Feature/ShopViewTest.php`, `tests/Feature/PanelViewsTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Girişten sonraki başlangıç sayfası | Öğrenci `/shop`, KAdmin ve Genel Admin `/dashboard` (`Auth::homePath()`) |
| Kural | Giriş, oturum açıkken giriş sayfası, yetkisiz sayfa, üniversite seçimi | Hepsi başlangıç sayfasına gider; kodda öğrenciyi `/dashboard`'a gönderen yönlendirme kalmadı |
| Yetkisiz | Öğrenci `/dashboard` açar | Mağazaya yönlenir; öğrenci panosu (`dashboard/student.php`) yok; öğrencinin `dashboard` izni yok |
| Ekran | Öğrenci sayfaları (mağaza, ürün detayı, siparişler, üniversite, e-posta, başvuru) | Üst çubuk var, kenar menü ve panoya bağlantı yok; bulunulan sayfa `aria-current="page"`; ad kaçışlı; çıkış CSRF'li form |
| Ekran | Yönetici aynı sayfayı (`/account/email`) açar | Panel düzeni: kenar menü var, öğrenci üst çubuğu yok |
| Hata düzeltmesi | Yönetim paneli telefonda (≤ 991 px) | Burger düğmesi `aria-controls="sidebar"` ve `aria-expanded` taşır; `app.js` kenar menüyü çekmece olarak açar (`#sidebar.show`); kapat düğmesi, karartma ve Esc kapatır; daraltma (yalnız ikonlar) yalnızca ≥ 992 px'te. Önceden düğme yalnızca masaüstü daraltma sınıfını değiştiriyordu, menü ekran dışında kalıyordu |
| Ekran | Ürün kartı | Kartın tek bağlantısı ad (stretched-link); satıcı sayısı bağlantısız "N kırtasiyede"; sepet formu bağlantının dışında ve üstünde (`z-index`); sayfada ve `shop.js`'te "en düşük" ve "karşılaştır" yok |

**Tarayıcıda elle denetim (13.12.2026).** Uygulama bellek içi test verisiyle yerelde çalıştırıldı (Supabase'e yazılmadı), Edge ile 28 madde denendi, hepsi geçti:

- Kartta görselin ve metnin üstüne tıklamak ürün detayını açtı; "Sepete ekle" ve "+" tıklaması sayfayı değiştirmedi, kartta − 1 + göründü, adet 2 oldu.
- Tab ile karttaki bağlantıya gelindi; odak çerçevesi bütün kartın çevresinde göründü; Enter ürün detayını açtı.
- "2 kırtasiyede" ve "1 kırtasiyede" düz metin olarak göründü; süzgeç "Bütün kırtasiyeler"; mağazada ve ürün detayında "en düşük" yok.
- Öğrenci `/dashboard` → `/shop`; oturum açıkken `/login` öğrenciyi `/shop`'a, KAdmin'i `/dashboard`'a götürdü; KAdmin panosu ve kenar menüsü yerinde.
- 375 px'te mağaza, ürün detayı, siparişler ve başvuru sayfasında yatay kaydırma yok; üst çubukta yalnız ikonlar.
- Tarayıcı konsolunda JS hatası yok.

**Yönetim menüsü, telefon taklidiyle denetim (17.12.2026).** Panel iskeleti bellek içi test verisiyle Genel Admin olarak çizildi (Supabase'e bağlanılmadı); Edge DevTools protokolüyle gerçek 375 px, dokunmatik:

- Kapalıyken yatay kaydırma yok (`scrollWidth` 375); üst çubukta menü, tema, bildirim ve profil düğmelerinin hepsi ekranda.
- Burger düğmesi menüyü açtı (`aria-expanded="true"`, karartma görünür); kayma bitince odak "Menüyü kapat" düğmesine geçti; marka adı kesilmeden sığdı.
- Karartmaya dokunmak, kapat düğmesi ve Esc menüyü kapattı; üçünde de odak burger düğmesine döndü.
- 1280 px'te kenar menü eskisi gibi tam açık; düğme menüyü ikonlara daraltıyor.
- Daraltılmış masaüstü menüsünde "İade Talepleri" ve "Kritik Stoklar"ın ikonu artık görünüyor (ikon gizlenmeyen `.nav-label` kabında, yalnızca metin gizlenir).

## Adet seçimi, anında güncellenen sepet ve hesap menüsü (`tests/Feature/ShopViewTest.php`, `tests/Feature/StudentLandingTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Ekran | Kart ve satıcı satırı | Sepete eklemeden önce `− 1 +` adet seçici ve "Sepete ekle"; en çok "stok − sepetteki" seçilebilir; stok yoksa seçici ve düğme kapalı |
| Kural | Sepet şeridinde − / + | Adet ve tutar anında değişir; istek 400 ms bekleyip tek PUT olarak gider; bekleyen istek varken sipariş düğmesi kapalı ve form gönderilmez |
| Hata | İstek başarısız | Adet sunucunun son onayladığı değere döner, uyarı gösterilir |
| Kural | `SupabaseCartRepository::setQuantity` | Satır tek upsert isteğiyle yazılır (önce okuyup sonra güncelleme yok); sepet kimliği aynı istekte bir kez okunur |
| Ekran | Hesap menüsü | Baş harfli avatar, ad (kaçışlı) ve e-posta; öğe sırası aynı; "Kırtasiye başvurusu" ayrı grupta; "Çıkış yap" en altta |

**Tarayıcıda elle denetim (13.12.2026).** Bellek içi veriyle yerelde, Edge ile 20 madde denendi, hepsi geçti:

- Kartta + iki kez, − bir kez: seçim 2 oldu, sayfa değişmedi, sepete istek gitmedi; "Sepete ekle" 2 adet ekledi (istek gövdesinde `quantity: 2`), seçim 1'e döndü, kartta "Sepette: 2 adet".
- Şeritte üç hızlı +: adet hemen 5 oldu, sipariş düğmesi kapandı; bekleme bitene kadar istek yok, sonra tek PUT (`quantity: 5`); satır yeniden kurulmadı (aynı DOM öğesi).
- İstek ağda düşürüldü: adet önce 4 göründü, sonra 5'e döndü ve "Bağlantı kurulamadı" uyarısı çıktı.
- Ürünü çıkarınca satır kalktı, boş sepet göründü, klavye odağı "Sepetim" başlığına geçti.
- Ürün detayında satıcı satırından 2 adet eklendi; kalan seçim sınırı stoğa göre 2 oldu.
- Menü 260 px genişlikte, 12 px köşeli, düğmenin 8 px altında; açık düğme "Mağaza" ile aynı açık yeşil; satır hover'ı açık yeşil, "Çıkış yap" hover'ı açık kırmızı.
- 375 px'te yatay kaydırma yok; konsolda JS hatası yok.
- Adet seçici ve "Sepete ekle" 320–1920 px arasında 14 genişlikte ölçüldü: kart dar kaldığında (içerik 280 px altı) seçici üstte, düğme altta tam genişlikte; hiçbir genişlikte taşma yok. Telefonda düğme ve seçici 44 px.


## Testlerin kapsamadıkları

- `015` betiğindeki veritabanı fonksiyonları ve Supabase Storage yüklemesi gerçek Supabase'de elle denenmelidir.
- `016` betiğindeki onay fonksiyonu gerçek Supabase'de elle denenmelidir; testler onu bellek içi depoyla taklit eder.
- Tarayıcı doğrulaması (`product-form.js`) için otomatik test yoktur.
- `018` betiği (`campusstock_ship_order`) gerçek Supabase'de elle denenmelidir; testler kuralı bellek içi depoyla taklit eder ve betiğin kaynağını denetler.
- `APP_KEY` olmadan uygulamanın 503 vermesi `index.php` kaynağı denetlenerek sınanır; gerçek sunucuda elle denenmelidir.
- Mağazadaki tarayıcı davranışı (sayfanın kaymaması, sepet şeridinin telefonda panel olarak açılması, odak) elle denenmelidir; `shop.js` için yalnızca söz dizimi denetimi (`node --check`) yapıldı.

## Kategori, üniversite ve kırtasiye silme (`tests/Feature/CatalogWriteTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Genel Admin boş kategoriyi, boş kırtasiyeyi, kırtasiyesi silinen üniversiteyi siler | Kayıt kalkar; API `200`, `data.id` |
| Kural | Ürünü olan kategori, kırtasiyesi olan üniversite, stoğu ve yöneticisi olan kırtasiye | `409`, nedeni mesajda, kayıt durur |
| Hatalı girdi | Olmayan kayıt, yolda sayı olmayan kimlik | `404`, `400` |
| Yetkisiz | KAdmin, öğrenci | `403`; API'de oturumsuz `401` |
| Rota | `POST /categories/delete`, `/universities/delete`, `/stores/delete`, üç `DELETE /api/v1/...` ucu | Kayıtlı |

## Stok hareketi filtreleme ve sayfalama (`tests/Feature/StockMovementFilterTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Ürün, giriş/çıkış, tür, tarih aralığı (bitiş günü dahil) ve bunların birlikte kullanımı | Yalnızca uyan hareketler, en yeni önce |
| Başarılı | Tek "Hareket" filtresi (`movement`): `out`, `in`, `Satış` | Yön veya tür olarak uygulanır (2, 2, 2 hareket); yanıtta yine `direction` / `type` döner |
| Kural | `movement` ile birlikte ayrı `direction` ve `type` | Ayrı alanların üzerine yazılmaz |
| Hatalı girdi | `movement=yukari` | `422`, `errors.movement`; sayfada "Filtre uygulanmadı." uyarısı, öteki alanlar korunur |
| Başarılı | 34 hareket | 1. sayfa 25, 2. sayfa 9 kayıt, sayfalar çakışmaz; `page=9` son sayfaya (2) iner, sayfalama ters aralık çizmez |
| Hatalı girdi | Web sayfasında geçersiz tarih | Yalnızca o alan atılır; kırtasiye ve yön korunur, uyarı çıkar; tarayıcıda bitiş tarihi başlangıçtan önce seçilemez (`movements.js`) |
| Hatalı girdi | Bilinmeyen yön veya tür, `2026-02-30`, `13.12.2026`, ters aralık, `page=0`, sayı olmayan kimlik, dizi | `422`, hatalı alan adıyla |
| Yetkisiz | KAdmin başka kırtasiyeyi ister, öğrenci | `403`; API'de oturumsuz `401` |
| API | `GET /api/v1/stock-movements` | `200`, `total`, `per_page`, `filters` yanıtta |
| Ekran | Filtre formu, boş sonuç, hatalı filtre, sayfalama bileşeni | 5 alanın etiketi var (kırtasiye, ürün, hareket, başlangıç, bitiş); kırtasiye, ürün ve hareket normal açılır liste (`no-autocomplete`); düğme "Filtrele"; seçimler korunur, çıktı kaçışlı, boş durum ve uyarı çizilir, sayfalama filtreyi korur |

## Kırtasiye karşılaştırması (`tests/Feature/StoreComparisonTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Bu ay, bütün üniversiteler | Her kırtasiye için ürün, kritik stok, sipariş, ciro, bekleyen iade; ciroya göre sıralı |
| Kural | İptal edilen sipariş, başka aydaki sipariş | Ciroya ve sayıya girmez; seçilen ay (`2025-01`) yalnızca kendi siparişlerini sayar |
| Başarılı | Üniversite süzgeci | Yalnızca o üniversitenin kırtasiyeleri; kırtasiyesi yoksa boş durum |
| Hatalı girdi | `2026-13`, `13.2026`, `abc`, `0` | `month` / `university_id` alan hatası; pano bu ayı uyarıyla gösterir |
| Ekran | Pano | Etiketli süzgeç, tablo, `role="img"` grafik; PHP uyarısı yok |

## KAdmin panosu (`tests/Feature/StoreDashboardTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Bugünkü siparişler | Yalnızca o kırtasiyenin bugünkü siparişleri; "Hazırlanıyor" önce |
| Kural | En çok satanlar | Seçilen ayın iptal edilmemiş siparişleri, adede göre, en fazla 5; başka aydaki satış girmez |
| Hatalı girdi | Ürün satış toplamında `2026-13` | Hata, sorgu çalışmaz |
| Ekran | Pano ve boş pano | Sipariş bağlantısı, "Stok gir" bağlantısı (`#stockInModal`), boş durumlar; PHP uyarısı yok |

## Gel-Al teslim kodu (`tests/Feature/PickupDeliveryTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | KAdmin kendi kırtasiyesinin Gel-Al siparişini kodla bulur ve teslim eder | Sipariş "Teslim edildi", teslimde ödeme "Ödendi"; küçük harf ve boşluk kabul |
| Kural | Kod biçimi ve imza | `CS-0012-XXXX-XXXX` (8 karakter imza, ortadaki tiresiz yazım da kabul); eski `CS-0012` ve kısa kod, imzası yanlış kod, başka `APP_KEY` ile üretilmiş kod geçmez; kısa `APP_KEY` eksik ayar sayılır |
| Kural | Durum formu ve `PUT .../status` Gel-Al siparişini teslim etmek ister | `422`; formda "Teslim edildi" seçeneği yok, kod panelde görünmez |
| Hatalı girdi | Boş kod, 30 karakterden uzun kod, yanlış kod, kargolu siparişin kimliğiyle imzalanmış kod | `422`, `422`, `404`, `404`; sipariş değişmez |
| Yetkisiz | Başka kırtasiyenin KAdmin'i, öğrenci | `404` (siparişin varlığı söylenmez), `403`; API'de oturumsuz `401` |
| Yetkisiz | Genel Admin kodla bulur veya teslim eder | `403` "Teslim kodu yalnızca kırtasiye yöneticisi tarafından kullanılır."; sipariş değişmez. Panelde menüde "Teslim Kodu" yok, `/orders/pickup` uyarıyla Siparişler'e döner |
| API | `POST /api/v1/orders/pickup/lookup`, `POST /api/v1/orders/verify-pickup` (kod gövdede) | `200`; yanlış kod `404`; gövdesiz veya dizi kod `422` (`errors.pickup_code`); kodu adreste taşıyan rota yok; yönetici sipariş listesinde `pickup_code` yok, öğrencininkinde var |
| Ekran | `/orders/pickup`, `POST /orders/pickup/find` | Arama formu POST (kod adrese yazılmaz, `GET ?code=` yok sayılır); etiketli kod kutusu; bulunan siparişte CSRF'li "Teslim et" formu; yanlış veya boş kodda alan hatası, çıktı kaçışlı; teslim hatasında sayfa kodla yeniden çizilir; kodsuz boş durum |

## Üyeler sayfası (`tests/Feature/MemberAccountsTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Genel Admin `/customers` açar | Bütün hesaplar rolleriyle: önce öğrenciler (ada göre), sonra kırtasiye yöneticileri, en son Genel Admin; KAdmin satırında kırtasiye ve üniversitesi |
| Başarılı | Rol filtresi (`uye`, `kadmin`, `admin`) ve arama | 3, 1, 1 hesap; e-posta ve rol adında ("genel admin") arama; ikisi birlikte |
| Hatalı girdi | Bilinmeyen rol (`role=hacker`) | Filtre uygulanmaz, bütün hesaplar listelenir |
| Ekran | Rol filtresi seçili sayfa | Etiketli rol listesi seçili kalır, rol rozeti, "Filtrele" düğmesi; seçilmeyen roldeki hesap görünmez |
| Kural | `GET /api/v1/customers` | Değişmedi: yalnızca öğrencileri döner |

## Panel teması (`tests/Feature/PanelThemeTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Kural | Genel Admin ve KAdmin sayfaları | Kayıtlı tema çizimden önce `theme-init.js` ile uygulanır |
| Kural | Öğrenci, oturumsuz sayfa, Defter teması | `theme-init.js` eklenmez; bu sayfalar her zaman açık renklidir |

## Kargo bilgisiyle kargoya verme (`tests/Feature/ShipmentTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | KAdmin kendi kargolu siparişini firma, takip no ve tahmini teslimle kargoya verir | Sipariş ve kargo durumu "Kargoya verildi"; takip no büyük harfe çevrilir; bilgiler sipariş satırında okunur |
| Hatalı girdi | Boş form, listede olmayan firma, 4 karakterli, boşluklu, 31 karakterli takip no; `2026-02-30`, `13.12.2026`, dün, 61 gün sonrası | `422`, hatalı alan adıyla; sipariş değişmez |
| Kural | Durum formu veya API'de kargo alanı olmadan "Kargoya verildi", zaten kargodaki sipariş, Gel-Al sipariş, kargoya verilmemiş kargolu siparişi teslim | `422`; depo da bilgisiz kargoyu ve kargosuz teslimi reddeder (018 ile aynı kural) |
| Yetkisiz | Başka kırtasiyenin KAdmin'i, öğrenci | `404`, `403` |
| API | `PUT /api/v1/orders/{id}/status` kargo alanlarıyla / takip no olmadan / dizi firma ve 31 karakterli takip no | `200` ve kargo bilgisi / `422` `errors.tracking_no` / `422` `errors.carrier`, `errors.tracking_no` (Validator) |
| Ekran | Sipariş detayı | Etiketli, CSRF'li kargo formu; durum listesinde "Kargoya verildi" yok; hatalı gönderimde değer ve alan hatası (kaçışlı); kargodan sonra firma ve takip no görünür, form kalkar |

## Kargolu siparişte teslimat adresi (`tests/Feature/ShippingAddressTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Öğrenci kargolu sipariş verir, sipariş okunur | `shipping_address` öğrencinin profilindeki sokak, mahalle, ilçe, il ve posta koduyla gelir; `student_phone` dolu |
| Kural | Gel-Al siparişi | `shipping_address` `null`; detayda telefon ve adres satırı yok |
| Ekran | Kargolu sipariş detayı | "Telefon" satırında `tel:` bağlantısı, "Teslimat adresi" satırında adres; eksik telefon ve adreste "—" |
| Güvenlik | Adreste `<script>`, telefonda `<b>` | Kaçışlı basılır (`&lt;script&gt;`) |
| Yetkisiz | Başka kırtasiyenin KAdmin'i, öğrenci | Siparişi yönetemez (`canManageStore` false); detay sayfası "Sipariş bulunamadı" der |

## Öğrencinin sipariş takibi (`tests/Feature/StudentOrderTrackingTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Gel-Al ve kargo adımları, her durumda | Gel-Al 3, kargo 4 adım; şu anki adım `aria-current="step"` ve "(şu an)" metniyle; teslimde hepsi tamam |
| Başarılı | Hazırlanan Gel-Al siparişi, kargodaki sipariş | Teslim kodu görünür; kargoda firma, takip no, tahmini teslim |
| Başarılı | Teslim edilmemiş siparişin içeriği | Ürün, adet ve tutar görünür; iade ve puan formu yalnızca teslim edilmiş siparişte |
| Kural | Teslim edilmiş Gel-Al siparişi, başka öğrencinin siparişi | Kod gösterilmez; başkasının siparişi ve kodu hiç görünmez |
| Hatalı veri | Kargo bilgisi girilmemiş kargolu sipariş, `<` içeren takip no | "—"; çıktı kaçışlı |
| Ekran | İptal edilen sipariş, siparişi olmayan öğrenci | Adım yerine uyarı; boş durum ve mağaza bağlantısı |

## Ürün puanı ve yorumu (`tests/Feature/ReviewTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Başarılı | Öğrenci teslim edilen siparişteki ürüne puan ve yorum verir, değiştirir, siler | Satırda puan, kırpılmış yorum ve tarih; boş yorum `null`; silince üçü de `null`; ikinci silme `404` |
| Başarılı | Ürün sayfası verisi (12 puan) | Ortalama bir ondalık, sayı 12, en yeni 10 yorum; yazar "Ali K.", kırtasiye adıyla |
| Hatalı girdi | Puan `0`, `6`, `2.5`, metin, boş, JSON `true`, `3.0`, `"3.0"`; 501 karakterlik veya metin olmayan yorum | `422`, hatalı alan adıyla (`rating`, `comment`); kayıt değişmez |
| Kural | Teslim edilmemiş sipariş, siparişte olmayan ürün, iadesi onaylanan ürün | `422`, `404`, `422` (eski puan yalnızca silinir; Siparişlerim'de form gösterilmez) |
| Yetkisiz | Başka öğrencinin siparişi, KAdmin | `404` (siparişin varlığı söylenmez), `403`; API'de oturumsuz `401` |
| API | `PUT`/`DELETE /api/v1/orders/{id}/items/{productId}/review`, `GET /api/v1/products/{id}/reviews` | `200`; hatalı yol `400`; hatalı puan ve `true` `422` `errors.rating`; 501 karakterlik yorum `422` `errors.comment` |
| Ekran | Siparişlerim ve ürün sayfası | `fieldset`/`legend`'lı 5 seçenekli puan, etiketli yorum, CSRF; puandan sonra yıldızlar ve silme formu; yorumlar kaçışlı; puan yoksa boş durum; okunamadıysa uyarı |

## Güvenlik başlıkları (`tests/Feature/SecurityHeadersTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Kural | Content-Security-Policy | Betik yalnızca site, istek nonce'u ve jsDelivr'den; `unsafe-eval` ve satır içi betik izni yok; `object-src 'none'`, `frame-ancestors 'self'`, `form-action 'self'` |
| Kural | Ürün görseli kökeni | Yalnızca Supabase adresinin şema + alan adı; yol ve sorgudaki anahtar başlığa yazılmaz; bozuk adreste boş |
| Kural | HSTS | Yalnızca HTTPS'te `max-age=31536000; includeSubDomains`; `nosniff` ve `SAMEORIGIN` her zaman |
| Ekran | Importmap | Başlıktaki nonce'u taşır; nonce istek boyunca aynı |
| Elle | `php -S` ile `/login` | `Content-Security-Policy` başlığı geliyor, importmap nonce'u başlıktakiyle aynı, `/public/assets/js/app.js` 200 |

## Giriş denemesi sınırı (`tests/Feature/LoginThrottleTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Hatalı durum | Aynı e-posta ve IP'den 6. deneme | İlk 5 geçer; 6. en eski deneme pencereden çıkana kadar bekletilir ve sayılmaz; süre dolunca açılır |
| Kural | E-postayı büyük harf ve boşlukla yazmak | Aynı sayaç; sınır atlatılamaz |
| Kural | Başka IP, başka e-posta | Kilitten etkilenmez |
| Başarılı | Doğru şifre | Sayaç kilit altında boşaltılır; dosya adı SHA-256, içinde e-posta yok |
| Kural | İstemci IP'si | Varsayılan `REMOTE_ADDR`; `TRUST_PROXY` açıkken yalnızca `CF-Connecting-IP`; `True-Client-IP` ve `X-Forwarded-For` okunmaz; geçersiz değerde `REMOTE_ADDR` |
| Hatalı durum | Supabase'e ulaşılamıyor (5 kez) | Deneme geri alınır, kilit oluşmaz; web girişi istisnayı "şu anda yapılamıyor" diye gösterir |
| Kural | Hangi hata geri alınır | Şifrenin denetlenmediği hatalar: bağlantı, 408, Supabase'in kendi 429'u ve 5xx; diğer 4xx sayılır; sarılmış istisnada asıl kod belirler |
| Kural | Aynı anahtarda iki istek, biri geri alınır | Yalnızca geri alan isteğin denemesi silinir, diğeri sayılır |
| Hatalı durum | Sayaç klasörü yazılamıyor | Giriş engellenmez, durum loglanır (500 yok) |
| Kural | Süresi geçmiş sayaç dosyaları | Silinir; API'de bozuk e-posta dosya açmaz |
| API | Web ve API girişi | İkisi de şifreyi Supabase'e göndermeden önce sınırı sorar; API `429` ve `Retry-After` |
| Elle | `php -S` ile var olmayan hesaba 6 kez `POST /api/v1/auth/login` | 5 kez `401`, 6.'da `429` ve `Retry-After: 899` |
| Elle | Her istekte farklı `True-Client-IP` gönderilerek 6 deneme; bozuk e-posta | Sahte başlık işe yaramaz, 6.'da `429`; bozuk e-posta `422` ve sayaç açılmaz |

## Aydınlatma metni ve kayıt onayı (`tests/Feature/PrivacyNoticeTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Hatalı girdi | Onay yok, boş, `"0"`, `"false"`, `"evet"`, dizi | `422`, yalnızca `errors.privacy_consent`; hesap açılmaz |
| Başarılı | JSON `true` veya form değeri `"1"` | Hesap açılır |
| Ekran | `GET /kvkk` | Herkese açık, tek `h1`, PHP uyarısı yok; tam kart numarası ve CVV'nin saklanmadığı ve hukuki sebep yazıyor |
| Ekran | Kayıt formu ve ana sayfa | Zorunlu, etiketli onay kutusu; `/kvkk` bağlantısı; `register.js` onayı tarayıcıda da denetliyor |

## Çıktı kaçırma ve etiketler (`tests/Feature/LayoutTest.php`)

| Tür | Senaryo | Beklenen |
|---|---|---|
| Güvenlik | Görünümlerde `<?= base_url(` / `<?= asset(` | Hiç yok; adresler `e()` ile basılıyor (27 görünüm düzeltildi) |
| Ekran | Panel arama kutusu, stok filtreleri | Ekran okuyucu etiketi (`visually-hidden`) var |

## Temiz kurulum denemesi (13.12.2026, elle)

Depo GitHub'dan (`sertlestirme-teslim`) boş bir klasöre klonlandı ve README'deki adımlar sırayla izlendi (Windows, PHP 8.6).

| Adım | Sonuç |
|---|---|
| `.env.example` → `.env`, Supabase ayarları boş, `php -S 127.0.0.1:8010 router.php` | `/` ve `/api/health` `503`; sayfa eksik üç ayarın adını gösteriyor, değer yazmıyor |
| Gerçek Supabase ayarlarıyla aynı sunucu | `/`, `/login`, `/register`, `/kvkk`, `/api/health` `200`; oturumsuz `/shop` girişe yönlendiriyor; CSS ve JS dosyaları `200` |
| `composer install` | PHP'nin `zip` eklentisi kapalıyken duruyor; README'de Composer ve `zip` gereksinimi yoktu, eklendi |
| `zip` açıkken `composer install` ve `composer check` | Söz dizimi, biçim, PHPStan ve 288 testin hepsi geçti |
| `Dockerfile` | Composer aşaması `zip` içeren resmî `composer:2` imajında çalıştığı için aynı sorun yok (derlenmedi, okundu) |

## Panel formları (13.12.2026, elle / HTTP)

Bellek içi deneme sunucusu (`127.0.0.1:8020`, Supabase'e yazmadan). CSRF'li form POST; native `confirm` diyalogları atlandı. Önceki tarayıcı turunda Genel Admin girişi ve dashboard CSP doğrulandı.

| Rol | Denenen | Sonuç |
|---|---|---|
| Genel Admin | Kategori ekle / boş ad / ürünlü silme reddi; üniversite ekle-düzenle; kırtasiye ekle; mükerrer vergi no reddi; ürün ekle / boş ad; zayıf şifre reddi; kırtasiye başvuruları sayfası | Geçti |
| KAdmin | Stok listesi, +5 giriş, −2 çıkış, hareketler sayfası, fiyat güncelleme, sipariş listesi/detay, iadeler sayfası | Geçti |
| Öğrenci | Mağaza, sepete ekle, Gel-Al sipariş (SIP-00003), kargolu sipariş (SIP-00004) | Geçti |
| KAdmin | Gel-Al teslim koduyla sipariş bulma | Geçti |

Bazı düzenle/sil adımlarında HTML'den kayıt kimliği çıkarılamadığı için HTTP turunda atlandı; ekleme ve doğrulama reddi yolları çalışıyor. Fazla/eksi stok çıkışı ve yanlış teslim kodunda flash metni yakalanamadı (yönlendirme); sunucu yanıtı 302 ve liste bozulmadı.

## Genel Admin paneli düzeltmeleri (17.12.2026, elle / tarayıcı)

Yerel sunucu (`localhost:8010`) gerçek Supabase verisiyle, Genel Admin hesabıyla. Yalnızca okuyan işlemler denendi; veritabanına yazılmadı.

| Denenen | Sonuç |
|---|---|
| Üyeler (`/customers`) | Ortak panel düzeninde açılıyor; 9 hesabın hepsi listeleniyor (1 öğrenci, 7 kırtasiye yöneticisi, 1 Genel Admin). `role=admin` 1, `role=kadmin` 7, `role=uye` 1, `search=gebze` 2 hesap |
| Stok hareketleri, filtresiz / `movement=out` / `movement=Satış` / kırtasiye 7 + `movement=in` | 89 / 9 / 9 / 12 kayıt; seçilen hareket ve kırtasiye formda seçili kalıyor; kırtasiye ve ürün normal açılır liste |
| Stok hareketleri, `movement=yukari` | "Filtre uygulanmadı." uyarısı, liste filtresiz |
| Teslim kodu | Kenar menüde yok; `/orders/pickup` "Teslim kodu yalnızca kırtasiye yöneticisi tarafından kullanılır." uyarısıyla `/orders`'a dönüyor |
| Koyu tema, 13 panel sayfası (pano, siparişler, iadeler, ürünler, kategoriler, kırtasiyeler, başvurular, üyeler, yöneticiler, raporlar, e-posta ayarları, ürün detayı, stok hareketleri) | Otomatik taramada açık zeminde kalan alan ve koyu zeminde koyu yazı yok; pano grafiklerinin eksen yazıları okunuyor |
| Açık temaya dönüş | Pano bozulmadan açık renkte; konsolda hata yok |

## Testlerin kapsamadıkları (17.12.2026)

- KAdmin hesabıyla teslim kodu ve stok hareketi filtresi bu turda tarayıcıda denenmedi; otomatik testlerde ve önceki HTTP turunda (13.12.2026) geçti.
- Koyu tema 1366 px genişlikte tarandı; telefon genişliğinde koyu tema ayrıca bakılmalıdır.
- Kontrast oranları ölçülmedi; tarama yalnızca açık zemin ve koyu yazı kalıp kalmadığına baktı.

## Testlerin kapsamadıkları (7. aşama)

- `Dockerfile` bu bilgisayarda derlenmedi (Docker kurulu değil). İlk Render kurulumunda `/api/health` ve giriş elle denenmelidir.
- CSP'nin tarayıcıda hiçbir dosyayı engellemediği her sayfa türünde (ana sayfa, kayıt, mağaza, Siparişlerim, Chart.js panosu) konsoldan bir kez daha bakılmalıdır.
- 375 px genişlik ve klavyeyle kullanım bu aşamada ağırlıklı olarak statik tarandı; telefonda son bir geçiş önerilir.
- Büyük katalogda mağaza ve panel ürün listesi sayfalanmıyor (yol haritasında bilinen sınır).
- Giriş sınırının bilinen iki sınırı (code-review, bilerek bırakıldı):
  - Disk dolarsa sayaç dosyası yazılamaz; sınır o anahtar için sıfırdan saymaya başlar ve durum loglanır (fail-open). Disk dolduğunda zaten uygulamanın geri kalanı da çalışmaz.
  - `TRUST_PROXY=true` iken IP `CF-Connecting-IP` başlığından okunur. Sunucuya Cloudflare'i atlayarak doğrudan ulaşılabiliyorsa bu başlık sahte gönderilebilir. Bu yüzden ayar yalnızca Cloudflare arkasında açılır (Render). Daha sıkı çözüm, `REMOTE_ADDR`'ın Cloudflare IP aralıklarında olduğunu denetlemektir.
