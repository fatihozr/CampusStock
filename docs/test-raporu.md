# Test raporu

Testler PHPUnit ile Ã§alÄ±ÅŸÄ±r ve Supabase'e baÄŸlanmaz (`tests/Repositories/` altÄ±ndaki bellek iÃ§i depolar). TÃ¼m kontroller: `composer check`.

## Son sonuÃ§ (17.12.2026)

| Kontrol | SonuÃ§ |
|---|---|
| SÃ¶z dizimi (`composer lint`) | 248 dosya temiz |
| BiÃ§im (`composer cs`, PSR-12) | DÃ¼zeltilecek dosya yok |
| Statik analiz (`composer stan`, seviye 5) | Hata yok |
| Testler (`composer test`) | 308 test, hepsi geÃ§ti |

DÃ¶rt kontrol `vendor/bin` altÄ±ndaki araÃ§larla tek tek Ã§alÄ±ÅŸtÄ±rÄ±ldÄ± (`composer check` ile aynÄ± adÄ±mlar). Yerel PHP 8.4'tÃ¼r; proje 8.2+ hedefler. CI sonucu ayrÄ±ca kontrol edilmelidir.

Ã–nceki sonuÃ§ (13.12.2026): 244 dosya, 298 test, 994 doÄŸrulama. Aradaki 6 test bu turdaki panel dÃ¼zeltmeleri iÃ§indir (Genel Admin'e kapalÄ± teslim kodu, Ãœyeler sayfasÄ±, birleÅŸik hareket filtresi, panel temasÄ±).

## ÃœrÃ¼n yÃ¶netimi senaryolarÄ± (`tests/Feature/ProductManagementTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Genel Admin kataloÄŸa Ã¼rÃ¼n ekler | HiÃ§bir kÄ±rtasiyede satÄ±ÅŸta deÄŸil, kritik stok sayÄ±lmaz |
| BaÅŸarÄ±lÄ± | KAdmin fiyat ve aÃ§Ä±lÄ±ÅŸ stoÄŸuyla Ã¼rÃ¼n ekler | Stok satÄ±rÄ± ve `GiriÅŸ` hareketi oluÅŸur |
| BaÅŸarÄ±lÄ± | Katalogdan ekleme ve fiyat deÄŸiÅŸikliÄŸi | Fiyat gÃ¼ncellenir, stok deÄŸiÅŸmez |
| HatalÄ± girdi | BoÅŸ ad, olmayan kategori, eksi fiyat, kÃ¼suratlÄ± stok | `422`, alan alan mesaj, kayÄ±t yok |
| HatalÄ± girdi | AynÄ± adlÄ± Ã¼rÃ¼n (TÃ¼rkÃ§e I/Ä± dahil), zaten satÄ±ÅŸta olan Ã¼rÃ¼n | `409` |
| HatalÄ± girdi | GÃ¶rsel yerine metin dosyasÄ±, 2 MB Ã¼stÃ¼ | `422`, depoya yazÄ±lmaz |
| Yetkisiz | Ã–ÄŸrenci, oturumsuz, baÅŸka kÄ±rtasiyenin yÃ¶neticisi | `403` (API'de oturumsuz `401`) |
| Kural | ÃœrÃ¼nÃ¼ ikinci kÄ±rtasiye de satÄ±yor | KAdmin dÃ¼zenleyemez, Genel Admin dÃ¼zenler |
| Kural | SatÄ±ÅŸÄ± veya stok hareketi olan Ã¼rÃ¼nÃ¼ silme | `409`, kayÄ±t durur |
| API | `POST`, `PUT`, `DELETE` ve kÄ±rtasiye Ã¼rÃ¼n uÃ§larÄ± | `201`, `200`, `400`, `404` doÄŸru dÃ¶ner |
| Ekran | Form ve katalog sayfasÄ± | PHP uyarÄ±sÄ± yok, Ã§Ä±ktÄ± kaÃ§Ä±ÅŸlÄ±, alanlar role gÃ¶re |

## MaÄŸaza ve sepet senaryolarÄ± (`tests/Feature/CartApiTest.php`, `tests/Feature/ShopViewTest.php`, `tests/Feature/CartTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | ÃœrÃ¼nÃ¼ sepete ekleme, aynÄ± Ã¼rÃ¼nÃ¼ tekrar ekleme | `201`, adet 1 â†’ 2 |
| BaÅŸarÄ±lÄ± | Adedi 5 yapma, 0 yapma, Ã¼rÃ¼nÃ¼ Ã§Ä±karma | `200`; toplam, teslimat tutarlarÄ± ve `can_checkout` yanÄ±tta |
| HatalÄ± girdi | Stoktan fazla adet | `422`, "Yetersiz stok" mesajÄ±, sepete yazÄ±lmaz |
| HatalÄ± girdi | Eksik Ã¼rÃ¼n, metin adet, eksi adet, kÄ±rtasiye yok, yolda geÃ§ersiz kimlik | `422` alan hatalarÄ±yla, yolda `400` |
| Yetkisiz | BaÅŸka Ã¼niversitenin kÄ±rtasiyesi | `403` |
| Yetkisiz | Oturumsuz; KAdmin ve Genel Admin | `401`; `403` |
| Ekran | AfiÅŸ kaldÄ±rÄ±ldÄ±; sepet ÅŸeridi, kalem ÅŸablonu ve sipariÅŸ penceresi Ã§iziliyor | PHP uyarÄ±sÄ± yok, gerekli kimlikler var |
| Ekran | Sepetteki Ã¼rÃ¼nÃ¼n kartÄ±nda âˆ’ adet +, olmayanda "Sepete ekle"; stok sÄ±nÄ±rÄ±nda + kapalÄ± | Formlar JS olmadan da `/shop/cart/*`'e gider |
| Ekran | `shop.js` sepeti yalnÄ±zca `api.js` ile deÄŸiÅŸtirir | `fetch` ve sayfa yenileme yok |
| BaÅŸarÄ±lÄ± | Ä°ki kÄ±rtasiyeden Ã¼rÃ¼n eklenir | Tek sepet, kÄ±rtasiyeye gÃ¶re iki grup; kargo Ã¼creti kÄ±rtasiye baÅŸÄ±na toplanÄ±r |
| HatalÄ± girdi | ÃœrÃ¼nÃ¼ satmayan kÄ±rtasiyeden ekleme; kalem silmede kÄ±rtasiye yok | `422` |
| Ekran | Gruplu sepet ÅŸeridi, kalem anahtarÄ± Ã¼rÃ¼n:kÄ±rtasiye; Ã¼rÃ¼n detay sayfasÄ± ve boÅŸ durumu | PHP uyarÄ±sÄ± yok, satÄ±cÄ±lar verilen sÄ±rada, en ucuzda "En uygun" |

## Fiyat karÅŸÄ±laÅŸtÄ±rma ve Ã§ok kÄ±rtasiyeli sipariÅŸ (`tests/Feature/MultiStoreShopTest.php`, `tests/Feature/CartApiTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Kartta en dÃ¼ÅŸÃ¼k fiyat | Stokta olan en ucuz kÄ±rtasiye; stoÄŸu 0 olan ve baÅŸka Ã¼niversitedeki kÄ±rtasiye hesaba girmez |
| BaÅŸarÄ±lÄ± | Fiyat eÅŸitliÄŸi | StoÄŸu Ã§ok olan kÄ±rtasiye Ã¶nce |
| BaÅŸarÄ±lÄ± | ÃœrÃ¼n detayÄ± ve `GET /api/v1/products/{id}/stores` | SatÄ±cÄ±lar fiyata gÃ¶re artan, fiyat ve stokla; stoÄŸu 0 olan listede yok |
| BaÅŸarÄ±lÄ± | KÄ±rtasiye sÃ¼zgeci (`/shop?store_id=`) | YalnÄ±zca o kÄ±rtasiyenin Ã¼rÃ¼nleri ve fiyatÄ±; stok yenilemesi de aynÄ± sÃ¼zgeÃ§le |
| BaÅŸarÄ±lÄ± | Ä°ki kÄ±rtasiyeli sepetten tek onay (`POST /api/v1/cart/checkout`) | `201`, iki sipariÅŸ, her biri kendi fiyatÄ± ve kargo Ã¼cretiyle; sepet boÅŸalÄ±r, iki stok da dÃ¼ÅŸer |
| HatalÄ± durum | Ä°kinci kÄ±rtasiyenin sipariÅŸinde fiyat deÄŸiÅŸmiÅŸ | `409`; ilk sipariÅŸ, stok dÃ¼ÅŸÃ¼ÅŸÃ¼ ve sepet temizliÄŸi geri alÄ±nÄ±r (hepsi ya da hiÃ§biri) |
| HatalÄ± durum | Bir gruptaki kalem stok Ã¼stÃ¼nde | `422`, hiÃ§bir sipariÅŸ yok, sepet olduÄŸu gibi |
| HatalÄ± girdi | BoÅŸ sepet, geÃ§ersiz teslimat tÃ¼rÃ¼; bilinmeyen Ã¼rÃ¼n; yolda harfli kimlik | `422`; `404`; `400` |
| Yetkisiz | BaÅŸka Ã¼niversitenin kÄ±rtasiyesine sÃ¼zme veya stok gÃ¶rme; yÃ¶neticinin satÄ±cÄ± listesi veya sipariÅŸ isteÄŸi; oturumsuz | `403`; oturumsuz `401` |
| Kural | BaÅŸka Ã¼niversitedeki kÄ±rtasiyeden kalan sepet satÄ±rÄ± | GÃ¶sterilmez ve sipariÅŸe girmez |
| VeritabanÄ± | 017 betiÄŸi | Tek fonksiyon, her kÄ±rtasiye iÃ§in 009 fonksiyonunu Ã§aÄŸÄ±rÄ±r, Ã¼niversite denetler; yalnÄ±zca `service_role` Ã§alÄ±ÅŸtÄ±rÄ±r; tablo deÄŸiÅŸtirmez |

## KÄ±rtasiye baÅŸvurusu senaryolarÄ± (`tests/Feature/StoreApplicationTest.php`, `tests/Feature/UserAccountTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Ã–ÄŸrenci baÅŸvurur, Genel Admin onaylar | KÄ±rtasiye Ã¶ÄŸrencinin Ã¼niversitesinde aÃ§Ä±lÄ±r; aynÄ± e-posta ve ÅŸifreyle giriÅŸ KAdmin olur; Ã¼ye listesinde gÃ¶rÃ¼nmez |
| BaÅŸarÄ±lÄ± | Genel Admin gerekÃ§eyle reddeder | Ã–ÄŸrenci gerekÃ§eyi gÃ¶rÃ¼r, hesap Ã¶ÄŸrenci kalÄ±r |
| BaÅŸarÄ±lÄ± | GeÃ§ici dosya deposu | Kaydeder, okur, gÃ¼nceller, siler; dosya yoksa boÅŸ liste |
| HatalÄ± girdi | BoÅŸ ad, adres, telefon; harfli vergi no; 25:00 saati; kapanÄ±ÅŸ aÃ§Ä±lÄ±ÅŸtan Ã¶nce | `422`, alan alan mesaj, kayÄ±t yok |
| HatalÄ± girdi | KullanÄ±lan vergi no, ikinci bekleyen baÅŸvuru, aynÄ± vergi noyla bekleyen baÅŸvuru | `409` |
| HatalÄ± girdi | GerekÃ§esiz ret, geÃ§ersiz durum, profili veya Ã¼niversitesi olmayan Ã¶ÄŸrenci | `422` |
| Yetkisiz | KAdmin veya Genel Admin baÅŸvurusu, Ã¶ÄŸrencinin onayÄ±, KAdmin'in reddi, oturumsuz liste | `403` (API'de oturumsuz `401`) |
| Yetkisiz | BaÅŸkasÄ±nÄ±n baÅŸvurusunu gÃ¶rme veya geri Ã§ekme | `404` |
| Kural | SonuÃ§lanmÄ±ÅŸ baÅŸvuruyu yeniden onaylama veya geri Ã§ekme | `409` |
| API | `GET`, `POST`, `PUT`, `DELETE` ve geÃ§ersiz yol kimliÄŸi | `200`, `201`, `200`, `200`, `400` |
| Ekran | BaÅŸvuru formu ve Genel Admin listesi; menÃ¼ baÄŸlantÄ±larÄ± | Her alanÄ±n etiketi ve hata yeri var, Ã§Ä±ktÄ± kaÃ§Ä±ÅŸlÄ±, PHP uyarÄ±sÄ± yok |
| Kural | YÃ¶netici formu (`UserAccountTest`) | Tek kÄ±rtasiye seÃ§ilir; birden fazla kÄ±rtasiye ve yÃ¶neticisi olan kÄ±rtasiye reddedilir |

## Ana sayfa, iskelet ve ortak bileÅŸenler (`tests/Feature/HomePageTest.php`, `tests/Feature/LayoutTest.php`, `tests/Feature/ComponentsTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Ana sayfa verisi | YalnÄ±zca kÄ±rtasiyesi olan Ã¼niversiteler, TÃ¼rkÃ§e sÄ±rayla; kÄ±rtasiyede yalnÄ±zca ad, adres, saat (vergi no ve telefon yok) |
| BaÅŸarÄ±lÄ± | `GET /` | Oturum istemez, `HomeController::index`'e gider |
| Ekran | ZiyaretÃ§i ve oturum aÃ§mÄ±ÅŸ kullanÄ±cÄ± | ZiyaretÃ§i giriÅŸ/kayÄ±t, Ã¶ÄŸrenci "MaÄŸazaya git" (`/shop`), yÃ¶netici "Panele git" (`/dashboard`) gÃ¶rÃ¼r; tek `<h1>`; adlar kaÃ§Ä±ÅŸlÄ± |
| HatalÄ± durum | KÄ±rtasiye yok / Supabase hatasÄ± | BoÅŸ durum; hata olursa sayfa aÃ§Ä±lÄ±r, kÄ±sa uyarÄ± Ã§Ä±kar, teknik ayrÄ±ntÄ± yalnÄ±zca loga yazÄ±lÄ±r |
| Kural | Tek iskelet | `<!DOCTYPE>` yalnÄ±zca `partials/header.php` ve baÄŸÄ±msÄ±z hata sayfalarÄ±nda |
| GÃ¼venlik | CDN dosyalarÄ± | Her jsdelivr dosyasÄ± sabit sÃ¼rÃ¼mlÃ¼, `sha384` bÃ¼tÃ¼nlÃ¼k kontrollÃ¼ ve `crossorigin`; Chart.js yalnÄ±zca panoda |
| Ekran | Flash, sayfa baÅŸlÄ±ÄŸÄ±, boÅŸ durum, durum rozeti | DeÄŸerler kaÃ§Ä±ÅŸlÄ±; hata `role="alert"`, baÅŸarÄ± `role="status"`; rozet rengi duruma gÃ¶re; boÅŸ durumda "â€”" |
| Kural | Kopya yok | HiÃ§bir sayfa flash mesajÄ±nÄ± kendisi basmaz; durum rozetleri ortak bileÅŸenden gelir |
| BaÅŸarÄ±lÄ± | `GET /robots.txt`, `GET /sitemap.xml` | `HomeController`'Ä±n herkese aÃ§Ä±k rotalarÄ±; kÃ¶kte statik kopya ve `.htaccess`/`router.php` izin kaydÄ± yok |
| BaÅŸarÄ±lÄ± | `APP_URL=https://campusstock.onrender.com` | robots.txt `Disallow: /api/` ve tam adresli `Sitemap`; site haritasÄ± geÃ§erli XML, yalnÄ±zca `/`, `/login`, `/register`, `/kvkk`; `localhost` ve `dashboard` geÃ§mez |
| HatalÄ± durum | `APP_URL` boÅŸ | robots.txt `Sitemap` satÄ±rÄ± yazmaz; sitemap.xml **404** ve boÅŸ gÃ¶vde (adres uydurulmaz) |

375 px ve 1280 px ekran gÃ¶rÃ¼ntÃ¼leriyle elle bakÄ±ldÄ±: ana sayfada yatay kaydÄ±rma yok, menÃ¼ dÃ¼ÄŸmeleri tek satÄ±rda.

## Ã–ÄŸrencinin baÅŸlangÄ±Ã§ sayfasÄ± ve Ã¼st Ã§ubuk (`tests/Feature/StudentLandingTest.php`, `tests/Feature/ShopViewTest.php`, `tests/Feature/PanelViewsTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | GiriÅŸten sonraki baÅŸlangÄ±Ã§ sayfasÄ± | Ã–ÄŸrenci `/shop`, KAdmin ve Genel Admin `/dashboard` (`Auth::homePath()`) |
| Kural | GiriÅŸ, oturum aÃ§Ä±kken giriÅŸ sayfasÄ±, yetkisiz sayfa, Ã¼niversite seÃ§imi | Hepsi baÅŸlangÄ±Ã§ sayfasÄ±na gider; kodda Ã¶ÄŸrenciyi `/dashboard`'a gÃ¶nderen yÃ¶nlendirme kalmadÄ± |
| Yetkisiz | Ã–ÄŸrenci `/dashboard` aÃ§ar | MaÄŸazaya yÃ¶nlenir; Ã¶ÄŸrenci panosu (`dashboard/student.php`) yok; Ã¶ÄŸrencinin `dashboard` izni yok |
| Ekran | Ã–ÄŸrenci sayfalarÄ± (maÄŸaza, Ã¼rÃ¼n detayÄ±, sipariÅŸler, Ã¼niversite, e-posta, baÅŸvuru) | Ãœst Ã§ubuk var, kenar menÃ¼ ve panoya baÄŸlantÄ± yok; bulunulan sayfa `aria-current="page"`; ad kaÃ§Ä±ÅŸlÄ±; Ã§Ä±kÄ±ÅŸ CSRF'li form |
| Ekran | YÃ¶netici aynÄ± sayfayÄ± (`/account/email`) aÃ§ar | Panel dÃ¼zeni: kenar menÃ¼ var, Ã¶ÄŸrenci Ã¼st Ã§ubuÄŸu yok |
| Hata dÃ¼zeltmesi | YÃ¶netim paneli telefonda (â‰¤ 991 px) | Burger dÃ¼ÄŸmesi `aria-controls="sidebar"` ve `aria-expanded` taÅŸÄ±r; `app.js` kenar menÃ¼yÃ¼ Ã§ekmece olarak aÃ§ar (`#sidebar.show`); kapat dÃ¼ÄŸmesi, karartma ve Esc kapatÄ±r; daraltma (yalnÄ±z ikonlar) yalnÄ±zca â‰¥ 992 px'te. Ã–nceden dÃ¼ÄŸme yalnÄ±zca masaÃ¼stÃ¼ daraltma sÄ±nÄ±fÄ±nÄ± deÄŸiÅŸtiriyordu, menÃ¼ ekran dÄ±ÅŸÄ±nda kalÄ±yordu |
| Ekran | ÃœrÃ¼n kartÄ± | KartÄ±n tek baÄŸlantÄ±sÄ± ad (stretched-link); satÄ±cÄ± sayÄ±sÄ± baÄŸlantÄ±sÄ±z "N kÄ±rtasiyede"; sepet formu baÄŸlantÄ±nÄ±n dÄ±ÅŸÄ±nda ve Ã¼stÃ¼nde (`z-index`); sayfada ve `shop.js`'te "en dÃ¼ÅŸÃ¼k" ve "karÅŸÄ±laÅŸtÄ±r" yok |

**TarayÄ±cÄ±da elle denetim (13.12.2026).** Uygulama bellek iÃ§i test verisiyle yerelde Ã§alÄ±ÅŸtÄ±rÄ±ldÄ± (Supabase'e yazÄ±lmadÄ±), Edge ile 28 madde denendi, hepsi geÃ§ti:

- Kartta gÃ¶rselin ve metnin Ã¼stÃ¼ne tÄ±klamak Ã¼rÃ¼n detayÄ±nÄ± aÃ§tÄ±; "Sepete ekle" ve "+" tÄ±klamasÄ± sayfayÄ± deÄŸiÅŸtirmedi, kartta âˆ’ 1 + gÃ¶rÃ¼ndÃ¼, adet 2 oldu.
- Tab ile karttaki baÄŸlantÄ±ya gelindi; odak Ã§erÃ§evesi bÃ¼tÃ¼n kartÄ±n Ã§evresinde gÃ¶rÃ¼ndÃ¼; Enter Ã¼rÃ¼n detayÄ±nÄ± aÃ§tÄ±.
- "2 kÄ±rtasiyede" ve "1 kÄ±rtasiyede" dÃ¼z metin olarak gÃ¶rÃ¼ndÃ¼; sÃ¼zgeÃ§ "BÃ¼tÃ¼n kÄ±rtasiyeler"; maÄŸazada ve Ã¼rÃ¼n detayÄ±nda "en dÃ¼ÅŸÃ¼k" yok.
- Ã–ÄŸrenci `/dashboard` â†’ `/shop`; oturum aÃ§Ä±kken `/login` Ã¶ÄŸrenciyi `/shop`'a, KAdmin'i `/dashboard`'a gÃ¶tÃ¼rdÃ¼; KAdmin panosu ve kenar menÃ¼sÃ¼ yerinde.
- 375 px'te maÄŸaza, Ã¼rÃ¼n detayÄ±, sipariÅŸler ve baÅŸvuru sayfasÄ±nda yatay kaydÄ±rma yok; Ã¼st Ã§ubukta yalnÄ±z ikonlar.
- TarayÄ±cÄ± konsolunda JS hatasÄ± yok.

**YÃ¶netim menÃ¼sÃ¼, telefon taklidiyle denetim (17.12.2026).** Panel iskeleti bellek iÃ§i test verisiyle Genel Admin olarak Ã§izildi (Supabase'e baÄŸlanÄ±lmadÄ±); Edge DevTools protokolÃ¼yle gerÃ§ek 375 px, dokunmatik:

- KapalÄ±yken yatay kaydÄ±rma yok (`scrollWidth` 375); Ã¼st Ã§ubukta menÃ¼, tema, bildirim ve profil dÃ¼ÄŸmelerinin hepsi ekranda.
- Burger dÃ¼ÄŸmesi menÃ¼yÃ¼ aÃ§tÄ± (`aria-expanded="true"`, karartma gÃ¶rÃ¼nÃ¼r); kayma bitince odak "MenÃ¼yÃ¼ kapat" dÃ¼ÄŸmesine geÃ§ti; marka adÄ± kesilmeden sÄ±ÄŸdÄ±.
- Karartmaya dokunmak, kapat dÃ¼ÄŸmesi ve Esc menÃ¼yÃ¼ kapattÄ±; Ã¼Ã§Ã¼nde de odak burger dÃ¼ÄŸmesine dÃ¶ndÃ¼.
- 1280 px'te kenar menÃ¼ eskisi gibi tam aÃ§Ä±k; dÃ¼ÄŸme menÃ¼yÃ¼ ikonlara daraltÄ±yor.
- Bilinen, eskiden kalan kusur: daraltÄ±lmÄ±ÅŸ masaÃ¼stÃ¼ menÃ¼sÃ¼nde "Ä°ade Talepleri" ve "Kritik Stoklar"Ä±n ikonu gÃ¶rÃ¼nmÃ¼yor (ikon gizlenen `<span>`'Ä±n iÃ§inde).

## Adet seÃ§imi, anÄ±nda gÃ¼ncellenen sepet ve hesap menÃ¼sÃ¼ (`tests/Feature/ShopViewTest.php`, `tests/Feature/StudentLandingTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| Ekran | Kart ve satÄ±cÄ± satÄ±rÄ± | Sepete eklemeden Ã¶nce `âˆ’ 1 +` adet seÃ§ici ve "Sepete ekle"; en Ã§ok "stok âˆ’ sepetteki" seÃ§ilebilir; stok yoksa seÃ§ici ve dÃ¼ÄŸme kapalÄ± |
| Kural | Sepet ÅŸeridinde âˆ’ / + | Adet ve tutar anÄ±nda deÄŸiÅŸir; istek 400 ms bekleyip tek PUT olarak gider; bekleyen istek varken sipariÅŸ dÃ¼ÄŸmesi kapalÄ± ve form gÃ¶nderilmez |
| Hata | Ä°stek baÅŸarÄ±sÄ±z | Adet sunucunun son onayladÄ±ÄŸÄ± deÄŸere dÃ¶ner, uyarÄ± gÃ¶sterilir |
| Kural | `SupabaseCartRepository::setQuantity` | SatÄ±r tek upsert isteÄŸiyle yazÄ±lÄ±r (Ã¶nce okuyup sonra gÃ¼ncelleme yok); sepet kimliÄŸi aynÄ± istekte bir kez okunur |
| Ekran | Hesap menÃ¼sÃ¼ | BaÅŸ harfli avatar, ad (kaÃ§Ä±ÅŸlÄ±) ve e-posta; Ã¶ÄŸe sÄ±rasÄ± aynÄ±; "KÄ±rtasiye baÅŸvurusu" ayrÄ± grupta; "Ã‡Ä±kÄ±ÅŸ yap" en altta |

**TarayÄ±cÄ±da elle denetim (13.12.2026).** Bellek iÃ§i veriyle yerelde, Edge ile 20 madde denendi, hepsi geÃ§ti:

- Kartta + iki kez, âˆ’ bir kez: seÃ§im 2 oldu, sayfa deÄŸiÅŸmedi, sepete istek gitmedi; "Sepete ekle" 2 adet ekledi (istek gÃ¶vdesinde `quantity: 2`), seÃ§im 1'e dÃ¶ndÃ¼, kartta "Sepette: 2 adet".
- Åeritte Ã¼Ã§ hÄ±zlÄ± +: adet hemen 5 oldu, sipariÅŸ dÃ¼ÄŸmesi kapandÄ±; bekleme bitene kadar istek yok, sonra tek PUT (`quantity: 5`); satÄ±r yeniden kurulmadÄ± (aynÄ± DOM Ã¶ÄŸesi).
- Ä°stek aÄŸda dÃ¼ÅŸÃ¼rÃ¼ldÃ¼: adet Ã¶nce 4 gÃ¶rÃ¼ndÃ¼, sonra 5'e dÃ¶ndÃ¼ ve "BaÄŸlantÄ± kurulamadÄ±" uyarÄ±sÄ± Ã§Ä±ktÄ±.
- ÃœrÃ¼nÃ¼ Ã§Ä±karÄ±nca satÄ±r kalktÄ±, boÅŸ sepet gÃ¶rÃ¼ndÃ¼, klavye odaÄŸÄ± "Sepetim" baÅŸlÄ±ÄŸÄ±na geÃ§ti.
- ÃœrÃ¼n detayÄ±nda satÄ±cÄ± satÄ±rÄ±ndan 2 adet eklendi; kalan seÃ§im sÄ±nÄ±rÄ± stoÄŸa gÃ¶re 2 oldu.
- MenÃ¼ 260 px geniÅŸlikte, 12 px kÃ¶ÅŸeli, dÃ¼ÄŸmenin 8 px altÄ±nda; aÃ§Ä±k dÃ¼ÄŸme "MaÄŸaza" ile aynÄ± aÃ§Ä±k yeÅŸil; satÄ±r hover'Ä± aÃ§Ä±k yeÅŸil, "Ã‡Ä±kÄ±ÅŸ yap" hover'Ä± aÃ§Ä±k kÄ±rmÄ±zÄ±.
- 375 px'te yatay kaydÄ±rma yok; konsolda JS hatasÄ± yok.
- Adet seÃ§ici ve "Sepete ekle" 320â€“1920 px arasÄ±nda 14 geniÅŸlikte Ã¶lÃ§Ã¼ldÃ¼: kart dar kaldÄ±ÄŸÄ±nda (iÃ§erik 280 px altÄ±) seÃ§ici Ã¼stte, dÃ¼ÄŸme altta tam geniÅŸlikte; hiÃ§bir geniÅŸlikte taÅŸma yok. Telefonda dÃ¼ÄŸme ve seÃ§ici 44 px.


## Testlerin kapsamadÄ±klarÄ±

- `015` betiÄŸindeki veritabanÄ± fonksiyonlarÄ± ve Supabase Storage yÃ¼klemesi gerÃ§ek Supabase'de elle denenmelidir.
- `016` betiÄŸindeki onay fonksiyonu gerÃ§ek Supabase'de elle denenmelidir; testler onu bellek iÃ§i depoyla taklit eder.
- TarayÄ±cÄ± doÄŸrulamasÄ± (`product-form.js`) iÃ§in otomatik test yoktur.
- `018` betiÄŸi (`campusstock_ship_order`) gerÃ§ek Supabase'de elle denenmelidir; testler kuralÄ± bellek iÃ§i depoyla taklit eder ve betiÄŸin kaynaÄŸÄ±nÄ± denetler.
- `APP_KEY` olmadan uygulamanÄ±n 503 vermesi `index.php` kaynaÄŸÄ± denetlenerek sÄ±nanÄ±r; gerÃ§ek sunucuda elle denenmelidir.
- MaÄŸazadaki tarayÄ±cÄ± davranÄ±ÅŸÄ± (sayfanÄ±n kaymamasÄ±, sepet ÅŸeridinin telefonda panel olarak aÃ§Ä±lmasÄ±, odak) elle denenmelidir; `shop.js` iÃ§in yalnÄ±zca sÃ¶z dizimi denetimi (`node --check`) yapÄ±ldÄ±.

## Kategori, Ã¼niversite ve kÄ±rtasiye silme (`tests/Feature/CatalogWriteTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Genel Admin boÅŸ kategoriyi, boÅŸ kÄ±rtasiyeyi, kÄ±rtasiyesi silinen Ã¼niversiteyi siler | KayÄ±t kalkar; API `200`, `data.id` |
| Kural | ÃœrÃ¼nÃ¼ olan kategori, kÄ±rtasiyesi olan Ã¼niversite, stoÄŸu ve yÃ¶neticisi olan kÄ±rtasiye | `409`, nedeni mesajda, kayÄ±t durur |
| HatalÄ± girdi | Olmayan kayÄ±t, yolda sayÄ± olmayan kimlik | `404`, `400` |
| Yetkisiz | KAdmin, Ã¶ÄŸrenci | `403`; API'de oturumsuz `401` |
| Rota | `POST /categories/delete`, `/universities/delete`, `/stores/delete`, Ã¼Ã§ `DELETE /api/v1/...` ucu | KayÄ±tlÄ± |

## Stok hareketi filtreleme ve sayfalama (`tests/Feature/StockMovementFilterTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | ÃœrÃ¼n, giriÅŸ/Ã§Ä±kÄ±ÅŸ, tÃ¼r, tarih aralÄ±ÄŸÄ± (bitiÅŸ gÃ¼nÃ¼ dahil) ve bunlarÄ±n birlikte kullanÄ±mÄ± | YalnÄ±zca uyan hareketler, en yeni Ã¶nce |
| BaÅŸarÄ±lÄ± | Tek "Hareket" filtresi (`movement`): `out`, `in`, `SatÄ±ÅŸ` | YÃ¶n veya tÃ¼r olarak uygulanÄ±r (2, 2, 2 hareket); yanÄ±tta yine `direction` / `type` dÃ¶ner |
| Kural | `movement` ile birlikte ayrÄ± `direction` ve `type` | AyrÄ± alanlarÄ±n Ã¼zerine yazÄ±lmaz |
| HatalÄ± girdi | `movement=yukari` | `422`, `errors.movement`; sayfada "Filtre uygulanmadÄ±." uyarÄ±sÄ±, Ã¶teki alanlar korunur |
| BaÅŸarÄ±lÄ± | 34 hareket | 1. sayfa 25, 2. sayfa 9 kayÄ±t, sayfalar Ã§akÄ±ÅŸmaz; `page=9` son sayfaya (2) iner, sayfalama ters aralÄ±k Ã§izmez |
| HatalÄ± girdi | Web sayfasÄ±nda geÃ§ersiz tarih | YalnÄ±zca o alan atÄ±lÄ±r; kÄ±rtasiye ve yÃ¶n korunur, uyarÄ± Ã§Ä±kar; tarayÄ±cÄ±da bitiÅŸ tarihi baÅŸlangÄ±Ã§tan Ã¶nce seÃ§ilemez (`movements.js`) |
| HatalÄ± girdi | Bilinmeyen yÃ¶n veya tÃ¼r, `2026-02-30`, `13.12.2026`, ters aralÄ±k, `page=0`, sayÄ± olmayan kimlik, dizi | `422`, hatalÄ± alan adÄ±yla |
| Yetkisiz | KAdmin baÅŸka kÄ±rtasiyeyi ister, Ã¶ÄŸrenci | `403`; API'de oturumsuz `401` |
| API | `GET /api/v1/stock-movements` | `200`, `total`, `per_page`, `filters` yanÄ±tta |
| Ekran | Filtre formu, boÅŸ sonuÃ§, hatalÄ± filtre, sayfalama bileÅŸeni | 5 alanÄ±n etiketi var (kÄ±rtasiye, Ã¼rÃ¼n, hareket, baÅŸlangÄ±Ã§, bitiÅŸ); kÄ±rtasiye, Ã¼rÃ¼n ve hareket normal aÃ§Ä±lÄ±r liste (`no-autocomplete`); dÃ¼ÄŸme "Filtrele"; seÃ§imler korunur, Ã§Ä±ktÄ± kaÃ§Ä±ÅŸlÄ±, boÅŸ durum ve uyarÄ± Ã§izilir, sayfalama filtreyi korur |

## KÄ±rtasiye karÅŸÄ±laÅŸtÄ±rmasÄ± (`tests/Feature/StoreComparisonTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Bu ay, bÃ¼tÃ¼n Ã¼niversiteler | Her kÄ±rtasiye iÃ§in Ã¼rÃ¼n, kritik stok, sipariÅŸ, ciro, bekleyen iade; ciroya gÃ¶re sÄ±ralÄ± |
| Kural | Ä°ptal edilen sipariÅŸ, baÅŸka aydaki sipariÅŸ | Ciroya ve sayÄ±ya girmez; seÃ§ilen ay (`2025-01`) yalnÄ±zca kendi sipariÅŸlerini sayar |
| BaÅŸarÄ±lÄ± | Ãœniversite sÃ¼zgeci | YalnÄ±zca o Ã¼niversitenin kÄ±rtasiyeleri; kÄ±rtasiyesi yoksa boÅŸ durum |
| HatalÄ± girdi | `2026-13`, `13.2026`, `abc`, `0` | `month` / `university_id` alan hatasÄ±; pano bu ayÄ± uyarÄ±yla gÃ¶sterir |
| Ekran | Pano | Etiketli sÃ¼zgeÃ§, tablo, `role="img"` grafik; PHP uyarÄ±sÄ± yok |

## KAdmin panosu (`tests/Feature/StoreDashboardTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | BugÃ¼nkÃ¼ sipariÅŸler | YalnÄ±zca o kÄ±rtasiyenin bugÃ¼nkÃ¼ sipariÅŸleri; "HazÄ±rlanÄ±yor" Ã¶nce |
| Kural | En Ã§ok satanlar | SeÃ§ilen ayÄ±n iptal edilmemiÅŸ sipariÅŸleri, adede gÃ¶re, en fazla 5; baÅŸka aydaki satÄ±ÅŸ girmez |
| HatalÄ± girdi | ÃœrÃ¼n satÄ±ÅŸ toplamÄ±nda `2026-13` | Hata, sorgu Ã§alÄ±ÅŸmaz |
| Ekran | Pano ve boÅŸ pano | SipariÅŸ baÄŸlantÄ±sÄ±, "Stok gir" baÄŸlantÄ±sÄ± (`#stockInModal`), boÅŸ durumlar; PHP uyarÄ±sÄ± yok |

## Gel-Al teslim kodu (`tests/Feature/PickupDeliveryTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | KAdmin kendi kÄ±rtasiyesinin Gel-Al sipariÅŸini kodla bulur ve teslim eder | SipariÅŸ "Teslim edildi", teslimde Ã¶deme "Ã–dendi"; kÃ¼Ã§Ã¼k harf ve boÅŸluk kabul |
| Kural | Kod biÃ§imi ve imza | `CS-0012-XXXX-XXXX` (8 karakter imza, ortadaki tiresiz yazÄ±m da kabul); eski `CS-0012` ve kÄ±sa kod, imzasÄ± yanlÄ±ÅŸ kod, baÅŸka `APP_KEY` ile Ã¼retilmiÅŸ kod geÃ§mez; kÄ±sa `APP_KEY` eksik ayar sayÄ±lÄ±r |
| Kural | Durum formu ve `PUT .../status` Gel-Al sipariÅŸini teslim etmek ister | `422`; formda "Teslim edildi" seÃ§eneÄŸi yok, kod panelde gÃ¶rÃ¼nmez |
| HatalÄ± girdi | BoÅŸ kod, 30 karakterden uzun kod, yanlÄ±ÅŸ kod, kargolu sipariÅŸin kimliÄŸiyle imzalanmÄ±ÅŸ kod | `422`, `422`, `404`, `404`; sipariÅŸ deÄŸiÅŸmez |
| Yetkisiz | BaÅŸka kÄ±rtasiyenin KAdmin'i, Ã¶ÄŸrenci | `404` (sipariÅŸin varlÄ±ÄŸÄ± sÃ¶ylenmez), `403`; API'de oturumsuz `401` |
| Yetkisiz | Genel Admin kodla bulur veya teslim eder | `403` "Teslim kodu yalnÄ±zca kÄ±rtasiye yÃ¶neticisi tarafÄ±ndan kullanÄ±lÄ±r."; sipariÅŸ deÄŸiÅŸmez. Panelde menÃ¼de "Teslim Kodu" yok, `/orders/pickup` uyarÄ±yla SipariÅŸler'e dÃ¶ner |
| API | `POST /api/v1/orders/pickup/lookup`, `POST /api/v1/orders/verify-pickup` (kod gÃ¶vdede) | `200`; yanlÄ±ÅŸ kod `404`; gÃ¶vdesiz veya dizi kod `422` (`errors.pickup_code`); kodu adreste taÅŸÄ±yan rota yok; yÃ¶netici sipariÅŸ listesinde `pickup_code` yok, Ã¶ÄŸrencininkinde var |
| Ekran | `/orders/pickup`, `POST /orders/pickup/find` | Arama formu POST (kod adrese yazÄ±lmaz, `GET ?code=` yok sayÄ±lÄ±r); etiketli kod kutusu; bulunan sipariÅŸte CSRF'li "Teslim et" formu; yanlÄ±ÅŸ veya boÅŸ kodda alan hatasÄ±, Ã§Ä±ktÄ± kaÃ§Ä±ÅŸlÄ±; teslim hatasÄ±nda sayfa kodla yeniden Ã§izilir; kodsuz boÅŸ durum |

## Ãœyeler sayfasÄ± (`tests/Feature/MemberAccountsTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Genel Admin `/customers` aÃ§ar | BÃ¼tÃ¼n hesaplar rolleriyle: Ã¶nce Ã¶ÄŸrenciler (ada gÃ¶re), sonra kÄ±rtasiye yÃ¶neticileri, en son Genel Admin; KAdmin satÄ±rÄ±nda kÄ±rtasiye ve Ã¼niversitesi |
| BaÅŸarÄ±lÄ± | Rol filtresi (`uye`, `kadmin`, `admin`) ve arama | 3, 1, 1 hesap; e-posta ve rol adÄ±nda ("genel admin") arama; ikisi birlikte |
| HatalÄ± girdi | Bilinmeyen rol (`role=hacker`) | Filtre uygulanmaz, bÃ¼tÃ¼n hesaplar listelenir |
| Ekran | Rol filtresi seÃ§ili sayfa | Etiketli rol listesi seÃ§ili kalÄ±r, rol rozeti, "Filtrele" dÃ¼ÄŸmesi; seÃ§ilmeyen roldeki hesap gÃ¶rÃ¼nmez |
| Kural | `GET /api/v1/customers` | DeÄŸiÅŸmedi: yalnÄ±zca Ã¶ÄŸrencileri dÃ¶ner |

## Panel temasÄ± (`tests/Feature/PanelThemeTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| Kural | Genel Admin ve KAdmin sayfalarÄ± | KayÄ±tlÄ± tema Ã§izimden Ã¶nce `theme-init.js` ile uygulanÄ±r |
| Kural | Ã–ÄŸrenci, oturumsuz sayfa, Defter temasÄ± | `theme-init.js` eklenmez; bu sayfalar her zaman aÃ§Ä±k renklidir |

## Kargo bilgisiyle kargoya verme (`tests/Feature/ShipmentTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | KAdmin kendi kargolu sipariÅŸini firma, takip no ve tahmini teslimle kargoya verir | SipariÅŸ ve kargo durumu "Kargoya verildi"; takip no bÃ¼yÃ¼k harfe Ã§evrilir; bilgiler sipariÅŸ satÄ±rÄ±nda okunur |
| HatalÄ± girdi | BoÅŸ form, listede olmayan firma, 4 karakterli, boÅŸluklu, 31 karakterli takip no; `2026-02-30`, `13.12.2026`, dÃ¼n, 61 gÃ¼n sonrasÄ± | `422`, hatalÄ± alan adÄ±yla; sipariÅŸ deÄŸiÅŸmez |
| Kural | Durum formu veya API'de kargo alanÄ± olmadan "Kargoya verildi", zaten kargodaki sipariÅŸ, Gel-Al sipariÅŸ, kargoya verilmemiÅŸ kargolu sipariÅŸi teslim | `422`; depo da bilgisiz kargoyu ve kargosuz teslimi reddeder (018 ile aynÄ± kural) |
| Yetkisiz | BaÅŸka kÄ±rtasiyenin KAdmin'i, Ã¶ÄŸrenci | `404`, `403` |
| API | `PUT /api/v1/orders/{id}/status` kargo alanlarÄ±yla / takip no olmadan / dizi firma ve 31 karakterli takip no | `200` ve kargo bilgisi / `422` `errors.tracking_no` / `422` `errors.carrier`, `errors.tracking_no` (Validator) |
| Ekran | SipariÅŸ detayÄ± | Etiketli, CSRF'li kargo formu; durum listesinde "Kargoya verildi" yok; hatalÄ± gÃ¶nderimde deÄŸer ve alan hatasÄ± (kaÃ§Ä±ÅŸlÄ±); kargodan sonra firma ve takip no gÃ¶rÃ¼nÃ¼r, form kalkar |

## Kargolu sipariÅŸte teslimat adresi (`tests/Feature/ShippingAddressTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Ã–ÄŸrenci kargolu sipariÅŸ verir, sipariÅŸ okunur | `shipping_address` Ã¶ÄŸrencinin profilindeki sokak, mahalle, ilÃ§e, il ve posta koduyla gelir; `student_phone` dolu |
| Kural | Gel-Al sipariÅŸi | `shipping_address` `null`; detayda telefon ve adres satÄ±rÄ± yok |
| Ekran | Kargolu sipariÅŸ detayÄ± | "Telefon" satÄ±rÄ±nda `tel:` baÄŸlantÄ±sÄ±, "Teslimat adresi" satÄ±rÄ±nda adres; eksik telefon ve adreste "â€”" |
| GÃ¼venlik | Adreste `<script>`, telefonda `<b>` | KaÃ§Ä±ÅŸlÄ± basÄ±lÄ±r (`&lt;script&gt;`) |
| Yetkisiz | BaÅŸka kÄ±rtasiyenin KAdmin'i, Ã¶ÄŸrenci | SipariÅŸi yÃ¶netemez (`canManageStore` false); detay sayfasÄ± "SipariÅŸ bulunamadÄ±" der |

## Ã–ÄŸrencinin sipariÅŸ takibi (`tests/Feature/StudentOrderTrackingTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Gel-Al ve kargo adÄ±mlarÄ±, her durumda | Gel-Al 3, kargo 4 adÄ±m; ÅŸu anki adÄ±m `aria-current="step"` ve "(ÅŸu an)" metniyle; teslimde hepsi tamam |
| BaÅŸarÄ±lÄ± | HazÄ±rlanan Gel-Al sipariÅŸi, kargodaki sipariÅŸ | Teslim kodu gÃ¶rÃ¼nÃ¼r; kargoda firma, takip no, tahmini teslim |
| BaÅŸarÄ±lÄ± | Teslim edilmemiÅŸ sipariÅŸin iÃ§eriÄŸi | ÃœrÃ¼n, adet ve tutar gÃ¶rÃ¼nÃ¼r; iade ve puan formu yalnÄ±zca teslim edilmiÅŸ sipariÅŸte |
| Kural | Teslim edilmiÅŸ Gel-Al sipariÅŸi, baÅŸka Ã¶ÄŸrencinin sipariÅŸi | Kod gÃ¶sterilmez; baÅŸkasÄ±nÄ±n sipariÅŸi ve kodu hiÃ§ gÃ¶rÃ¼nmez |
| HatalÄ± veri | Kargo bilgisi girilmemiÅŸ kargolu sipariÅŸ, `<` iÃ§eren takip no | "â€”"; Ã§Ä±ktÄ± kaÃ§Ä±ÅŸlÄ± |
| Ekran | Ä°ptal edilen sipariÅŸ, sipariÅŸi olmayan Ã¶ÄŸrenci | AdÄ±m yerine uyarÄ±; boÅŸ durum ve maÄŸaza baÄŸlantÄ±sÄ± |

## ÃœrÃ¼n puanÄ± ve yorumu (`tests/Feature/ReviewTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| BaÅŸarÄ±lÄ± | Ã–ÄŸrenci teslim edilen sipariÅŸteki Ã¼rÃ¼ne puan ve yorum verir, deÄŸiÅŸtirir, siler | SatÄ±rda puan, kÄ±rpÄ±lmÄ±ÅŸ yorum ve tarih; boÅŸ yorum `null`; silince Ã¼Ã§Ã¼ de `null`; ikinci silme `404` |
| BaÅŸarÄ±lÄ± | ÃœrÃ¼n sayfasÄ± verisi (12 puan) | Ortalama bir ondalÄ±k, sayÄ± 12, en yeni 10 yorum; yazar "Ali K.", kÄ±rtasiye adÄ±yla |
| HatalÄ± girdi | Puan `0`, `6`, `2.5`, metin, boÅŸ, JSON `true`, `3.0`, `"3.0"`; 501 karakterlik veya metin olmayan yorum | `422`, hatalÄ± alan adÄ±yla (`rating`, `comment`); kayÄ±t deÄŸiÅŸmez |
| Kural | Teslim edilmemiÅŸ sipariÅŸ, sipariÅŸte olmayan Ã¼rÃ¼n, iadesi onaylanan Ã¼rÃ¼n | `422`, `404`, `422` (eski puan yalnÄ±zca silinir; SipariÅŸlerim'de form gÃ¶sterilmez) |
| Yetkisiz | BaÅŸka Ã¶ÄŸrencinin sipariÅŸi, KAdmin | `404` (sipariÅŸin varlÄ±ÄŸÄ± sÃ¶ylenmez), `403`; API'de oturumsuz `401` |
| API | `PUT`/`DELETE /api/v1/orders/{id}/items/{productId}/review`, `GET /api/v1/products/{id}/reviews` | `200`; hatalÄ± yol `400`; hatalÄ± puan ve `true` `422` `errors.rating`; 501 karakterlik yorum `422` `errors.comment` |
| Ekran | SipariÅŸlerim ve Ã¼rÃ¼n sayfasÄ± | `fieldset`/`legend`'lÄ± 5 seÃ§enekli puan, etiketli yorum, CSRF; puandan sonra yÄ±ldÄ±zlar ve silme formu; yorumlar kaÃ§Ä±ÅŸlÄ±; puan yoksa boÅŸ durum; okunamadÄ±ysa uyarÄ± |

## GÃ¼venlik baÅŸlÄ±klarÄ± (`tests/Feature/SecurityHeadersTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| Kural | Content-Security-Policy | Betik yalnÄ±zca site, istek nonce'u ve jsDelivr'den; `unsafe-eval` ve satÄ±r iÃ§i betik izni yok; `object-src 'none'`, `frame-ancestors 'self'`, `form-action 'self'` |
| Kural | ÃœrÃ¼n gÃ¶rseli kÃ¶keni | YalnÄ±zca Supabase adresinin ÅŸema + alan adÄ±; yol ve sorgudaki anahtar baÅŸlÄ±ÄŸa yazÄ±lmaz; bozuk adreste boÅŸ |
| Kural | HSTS | YalnÄ±zca HTTPS'te `max-age=31536000; includeSubDomains`; `nosniff` ve `SAMEORIGIN` her zaman |
| Ekran | Importmap | BaÅŸlÄ±ktaki nonce'u taÅŸÄ±r; nonce istek boyunca aynÄ± |
| Elle | `php -S` ile `/login` | `Content-Security-Policy` baÅŸlÄ±ÄŸÄ± geliyor, importmap nonce'u baÅŸlÄ±ktakiyle aynÄ±, `/public/assets/js/app.js` 200 |

## GiriÅŸ denemesi sÄ±nÄ±rÄ± (`tests/Feature/LoginThrottleTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| HatalÄ± durum | AynÄ± e-posta ve IP'den 6. deneme | Ä°lk 5 geÃ§er; 6. en eski deneme pencereden Ã§Ä±kana kadar bekletilir ve sayÄ±lmaz; sÃ¼re dolunca aÃ§Ä±lÄ±r |
| Kural | E-postayÄ± bÃ¼yÃ¼k harf ve boÅŸlukla yazmak | AynÄ± sayaÃ§; sÄ±nÄ±r atlatÄ±lamaz |
| Kural | BaÅŸka IP, baÅŸka e-posta | Kilitten etkilenmez |
| BaÅŸarÄ±lÄ± | DoÄŸru ÅŸifre | SayaÃ§ kilit altÄ±nda boÅŸaltÄ±lÄ±r; dosya adÄ± SHA-256, iÃ§inde e-posta yok |
| Kural | Ä°stemci IP'si | VarsayÄ±lan `REMOTE_ADDR`; `TRUST_PROXY` aÃ§Ä±kken yalnÄ±zca `CF-Connecting-IP`; `True-Client-IP` ve `X-Forwarded-For` okunmaz; geÃ§ersiz deÄŸerde `REMOTE_ADDR` |
| HatalÄ± durum | Supabase'e ulaÅŸÄ±lamÄ±yor (5 kez) | Deneme geri alÄ±nÄ±r, kilit oluÅŸmaz; web giriÅŸi istisnayÄ± "ÅŸu anda yapÄ±lamÄ±yor" diye gÃ¶sterir |
| Kural | Hangi hata geri alÄ±nÄ±r | Åifrenin denetlenmediÄŸi hatalar: baÄŸlantÄ±, 408, Supabase'in kendi 429'u ve 5xx; diÄŸer 4xx sayÄ±lÄ±r; sarÄ±lmÄ±ÅŸ istisnada asÄ±l kod belirler |
| Kural | AynÄ± anahtarda iki istek, biri geri alÄ±nÄ±r | YalnÄ±zca geri alan isteÄŸin denemesi silinir, diÄŸeri sayÄ±lÄ±r |
| HatalÄ± durum | SayaÃ§ klasÃ¶rÃ¼ yazÄ±lamÄ±yor | GiriÅŸ engellenmez, durum loglanÄ±r (500 yok) |
| Kural | SÃ¼resi geÃ§miÅŸ sayaÃ§ dosyalarÄ± | Silinir; API'de bozuk e-posta dosya aÃ§maz |
| API | Web ve API giriÅŸi | Ä°kisi de ÅŸifreyi Supabase'e gÃ¶ndermeden Ã¶nce sÄ±nÄ±rÄ± sorar; API `429` ve `Retry-After` |
| Elle | `php -S` ile var olmayan hesaba 6 kez `POST /api/v1/auth/login` | 5 kez `401`, 6.'da `429` ve `Retry-After: 899` |
| Elle | Her istekte farklÄ± `True-Client-IP` gÃ¶nderilerek 6 deneme; bozuk e-posta | Sahte baÅŸlÄ±k iÅŸe yaramaz, 6.'da `429`; bozuk e-posta `422` ve sayaÃ§ aÃ§Ä±lmaz |

## AydÄ±nlatma metni ve kayÄ±t onayÄ± (`tests/Feature/PrivacyNoticeTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| HatalÄ± girdi | Onay yok, boÅŸ, `"0"`, `"false"`, `"evet"`, dizi | `422`, yalnÄ±zca `errors.privacy_consent`; hesap aÃ§Ä±lmaz |
| BaÅŸarÄ±lÄ± | JSON `true` veya form deÄŸeri `"1"` | Hesap aÃ§Ä±lÄ±r |
| Ekran | `GET /kvkk` | Herkese aÃ§Ä±k, tek `h1`, PHP uyarÄ±sÄ± yok; tam kart numarasÄ± ve CVV'nin saklanmadÄ±ÄŸÄ± ve hukuki sebep yazÄ±yor |
| Ekran | KayÄ±t formu ve ana sayfa | Zorunlu, etiketli onay kutusu; `/kvkk` baÄŸlantÄ±sÄ±; `register.js` onayÄ± tarayÄ±cÄ±da da denetliyor |

## Ã‡Ä±ktÄ± kaÃ§Ä±rma ve etiketler (`tests/Feature/LayoutTest.php`)

| TÃ¼r | Senaryo | Beklenen |
|---|---|---|
| GÃ¼venlik | GÃ¶rÃ¼nÃ¼mlerde `<?= base_url(` / `<?= asset(` | HiÃ§ yok; adresler `e()` ile basÄ±lÄ±yor (27 gÃ¶rÃ¼nÃ¼m dÃ¼zeltildi) |
| Ekran | Panel arama kutusu, stok filtreleri | Ekran okuyucu etiketi (`visually-hidden`) var |

## Temiz kurulum denemesi (13.12.2026, elle)

Depo GitHub'dan (`sertlestirme-teslim`) boÅŸ bir klasÃ¶re klonlandÄ± ve README'deki adÄ±mlar sÄ±rayla izlendi (Windows, PHP 8.6).

| AdÄ±m | SonuÃ§ |
|---|---|
| `.env.example` â†’ `.env`, Supabase ayarlarÄ± boÅŸ, `php -S 127.0.0.1:8010 router.php` | `/` ve `/api/health` `503`; sayfa eksik Ã¼Ã§ ayarÄ±n adÄ±nÄ± gÃ¶steriyor, deÄŸer yazmÄ±yor |
| GerÃ§ek Supabase ayarlarÄ±yla aynÄ± sunucu | `/`, `/login`, `/register`, `/kvkk`, `/api/health` `200`; oturumsuz `/shop` giriÅŸe yÃ¶nlendiriyor; CSS ve JS dosyalarÄ± `200` |
| `composer install` | PHP'nin `zip` eklentisi kapalÄ±yken duruyor; README'de Composer ve `zip` gereksinimi yoktu, eklendi |
| `zip` aÃ§Ä±kken `composer install` ve `composer check` | SÃ¶z dizimi, biÃ§im, PHPStan ve 288 testin hepsi geÃ§ti |
| `Dockerfile` | Composer aÅŸamasÄ± `zip` iÃ§eren resmÃ® `composer:2` imajÄ±nda Ã§alÄ±ÅŸtÄ±ÄŸÄ± iÃ§in aynÄ± sorun yok (derlenmedi, okundu) |

## Panel formlarÄ± (13.12.2026, elle / HTTP)

Bellek iÃ§i deneme sunucusu (`127.0.0.1:8020`, Supabase'e yazmadan). CSRF'li form POST; native `confirm` diyaloglarÄ± atlandÄ±. Ã–nceki tarayÄ±cÄ± turunda Genel Admin giriÅŸi ve dashboard CSP doÄŸrulandÄ±.

| Rol | Denenen | SonuÃ§ |
|---|---|---|
| Genel Admin | Kategori ekle / boÅŸ ad / Ã¼rÃ¼nlÃ¼ silme reddi; Ã¼niversite ekle-dÃ¼zenle; kÄ±rtasiye ekle; mÃ¼kerrer vergi no reddi; Ã¼rÃ¼n ekle / boÅŸ ad; zayÄ±f ÅŸifre reddi; kÄ±rtasiye baÅŸvurularÄ± sayfasÄ± | GeÃ§ti |
| KAdmin | Stok listesi, +5 giriÅŸ, âˆ’2 Ã§Ä±kÄ±ÅŸ, hareketler sayfasÄ±, fiyat gÃ¼ncelleme, sipariÅŸ listesi/detay, iadeler sayfasÄ± | GeÃ§ti |
| Ã–ÄŸrenci | MaÄŸaza, sepete ekle, Gel-Al sipariÅŸ (SIP-00003), kargolu sipariÅŸ (SIP-00004) | GeÃ§ti |
| KAdmin | Gel-Al teslim koduyla sipariÅŸ bulma | GeÃ§ti |

BazÄ± dÃ¼zenle/sil adÄ±mlarÄ±nda HTML'den kayÄ±t kimliÄŸi Ã§Ä±karÄ±lamadÄ±ÄŸÄ± iÃ§in HTTP turunda atlandÄ±; ekleme ve doÄŸrulama reddi yollarÄ± Ã§alÄ±ÅŸÄ±yor. Fazla/eksi stok Ã§Ä±kÄ±ÅŸÄ± ve yanlÄ±ÅŸ teslim kodunda flash metni yakalanamadÄ± (yÃ¶nlendirme); sunucu yanÄ±tÄ± 302 ve liste bozulmadÄ±.

## Genel Admin paneli dÃ¼zeltmeleri (17.12.2026, elle / tarayÄ±cÄ±)

Yerel sunucu (`localhost:8010`) gerÃ§ek Supabase verisiyle, Genel Admin hesabÄ±yla. YalnÄ±zca okuyan iÅŸlemler denendi; veritabanÄ±na yazÄ±lmadÄ±.

| Denenen | SonuÃ§ |
|---|---|
| Ãœyeler (`/customers`) | Ortak panel dÃ¼zeninde aÃ§Ä±lÄ±yor; 9 hesabÄ±n hepsi listeleniyor (1 Ã¶ÄŸrenci, 7 kÄ±rtasiye yÃ¶neticisi, 1 Genel Admin). `role=admin` 1, `role=kadmin` 7, `role=uye` 1, `search=gebze` 2 hesap |
| Stok hareketleri, filtresiz / `movement=out` / `movement=SatÄ±ÅŸ` / kÄ±rtasiye 7 + `movement=in` | 89 / 9 / 9 / 12 kayÄ±t; seÃ§ilen hareket ve kÄ±rtasiye formda seÃ§ili kalÄ±yor; kÄ±rtasiye ve Ã¼rÃ¼n normal aÃ§Ä±lÄ±r liste |
| Stok hareketleri, `movement=yukari` | "Filtre uygulanmadÄ±." uyarÄ±sÄ±, liste filtresiz |
| Teslim kodu | Kenar menÃ¼de yok; `/orders/pickup` "Teslim kodu yalnÄ±zca kÄ±rtasiye yÃ¶neticisi tarafÄ±ndan kullanÄ±lÄ±r." uyarÄ±sÄ±yla `/orders`'a dÃ¶nÃ¼yor |
| Koyu tema, 13 panel sayfasÄ± (pano, sipariÅŸler, iadeler, Ã¼rÃ¼nler, kategoriler, kÄ±rtasiyeler, baÅŸvurular, Ã¼yeler, yÃ¶neticiler, raporlar, e-posta ayarlarÄ±, Ã¼rÃ¼n detayÄ±, stok hareketleri) | Otomatik taramada aÃ§Ä±k zeminde kalan alan ve koyu zeminde koyu yazÄ± yok; pano grafiklerinin eksen yazÄ±larÄ± okunuyor |
| AÃ§Ä±k temaya dÃ¶nÃ¼ÅŸ | Pano bozulmadan aÃ§Ä±k renkte; konsolda hata yok |

## Testlerin kapsamadÄ±klarÄ± (17.12.2026)

- KAdmin hesabÄ±yla teslim kodu ve stok hareketi filtresi bu turda tarayÄ±cÄ±da denenmedi; otomatik testlerde ve Ã¶nceki HTTP turunda (13.12.2026) geÃ§ti.
- Koyu tema 1366 px geniÅŸlikte tarandÄ±; telefon geniÅŸliÄŸinde koyu tema ayrÄ±ca bakÄ±lmalÄ±dÄ±r.
- Kontrast oranlarÄ± Ã¶lÃ§Ã¼lmedi; tarama yalnÄ±zca aÃ§Ä±k zemin ve koyu yazÄ± kalÄ±p kalmadÄ±ÄŸÄ±na baktÄ±.

## Testlerin kapsamadÄ±klarÄ± (7. aÅŸama)

- `Dockerfile` bu bilgisayarda derlenmedi (Docker kurulu deÄŸil). Ä°lk Render kurulumunda `/api/health` ve giriÅŸ elle denenmelidir.
- CSP'nin tarayÄ±cÄ±da hiÃ§bir dosyayÄ± engellemediÄŸi her sayfa tÃ¼rÃ¼nde (ana sayfa, kayÄ±t, maÄŸaza, SipariÅŸlerim, Chart.js panosu) konsoldan bir kez daha bakÄ±lmalÄ±dÄ±r.
- 375 px geniÅŸlik ve klavyeyle kullanÄ±m bu aÅŸamada aÄŸÄ±rlÄ±klÄ± olarak statik tarandÄ±; telefonda son bir geÃ§iÅŸ Ã¶nerilir.
- BÃ¼yÃ¼k katalogda maÄŸaza ve panel Ã¼rÃ¼n listesi sayfalanmÄ±yor (yol haritasÄ±nda bilinen sÄ±nÄ±r).
- GiriÅŸ sÄ±nÄ±rÄ±nÄ±n bilinen iki sÄ±nÄ±rÄ± (code-review, bilerek bÄ±rakÄ±ldÄ±):
  - Disk dolarsa sayaÃ§ dosyasÄ± yazÄ±lamaz; sÄ±nÄ±r o anahtar iÃ§in sÄ±fÄ±rdan saymaya baÅŸlar ve durum loglanÄ±r (fail-open). Disk dolduÄŸunda zaten uygulamanÄ±n geri kalanÄ± da Ã§alÄ±ÅŸmaz.
  - `TRUST_PROXY=true` iken IP `CF-Connecting-IP` baÅŸlÄ±ÄŸÄ±ndan okunur. Sunucuya Cloudflare'i atlayarak doÄŸrudan ulaÅŸÄ±labiliyorsa bu baÅŸlÄ±k sahte gÃ¶nderilebilir. Bu yÃ¼zden ayar yalnÄ±zca Cloudflare arkasÄ±nda aÃ§Ä±lÄ±r (Render). Daha sÄ±kÄ± Ã§Ã¶zÃ¼m, `REMOTE_ADDR`'Ä±n Cloudflare IP aralÄ±klarÄ±nda olduÄŸunu denetlemektir.
