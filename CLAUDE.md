# CampusStock

Üniversite öğrencilerinin kampüslerindeki kırtasiyelerden ürün sipariş ettiği bir web sitesi ve kırtasiyelerin stoklarını yönettiği bir panel. PHP 8.2+, framework yok (kendi MVC'miz). Veri Supabase'de duruyor.

## Komutlar
- Sunucu: `php -S 127.0.0.1:8000 router.php`
- Bağımlılıklar: `composer install`
- Testler: `composer test` (PHPUnit; testler `tests/Feature/` altında, ortak kurulum `tests/TestCase.php`, yardımcılar `tests/Support/`)
- Tüm kontroller: `composer check` (sırasıyla `composer lint`, `composer cs`, `composer stan`, `composer test`; CI da bunları çalıştırır)
- Biçim düzeltme: `composer cs-fix` (PSR-12)
- Statik analiz: `composer stan` (PHPStan seviye 5, `phpstan.neon.dist`)
- Tek dosya söz dizimi kontrolü: `php -l <dosya>`

## Ders değerlendirmesi
Proje 100 puanlık ders ölçütleriyle değerlendirilir; her işte `.claude/rules/degerlendirme-olcutleri.md` uygulanır. Hazır şablon kullanılmaz.

## Alan modeli (tek doğru kaynak: `docs/er-diyagrami.drawio`)
Projede yalnızca şu kavramlar vardır:
- **Kullanıcı** rolleri: Üye (öğrenci), KAdmin (kırtasiye yöneticisi), Genel Admin
- **Üniversite** → **Kırtasiye** (bir üniversitede birden fazla olabilir)
- **Kategori**, **Ürün** (ad, açıklama, görsel)
- **Stok**: kırtasiye × ürün; fiyat ve mevcut miktar burada tutulur, üründe değil
- **Stok Hareket**: sipariş hareketi veya admin hareketi (giriş/çıkış)
- **Sepet** → **Sipariş** → **Sipariş Detay** (adet, birim fiyat, puan, yorum)
- **Ödeme** (yöntem, durum, kart sahibi, kartın son 4 hanesi), **Kargo**, **İade**
- Sipariş durumları (`siparis_durum_check`): Beklemede, Onaylandı, Hazırlanıyor, Kargoya verildi, Teslim edildi, İptal edildi. Yeni siparişler "Hazırlanıyor" ile başlar; "Beklemede" ve "Onaylandı" şimdilik kullanılmıyor. İade durumları (`iade_durumu_check`): Talep edildi, Onaylandı, Reddedildi, Tamamlandı ("Tamamlandı" şimdilik kullanılmıyor).

Supabase tablo ve kolon adları Türkçedir (`urun`, `kirtasiye`, `stok`, `siparis`, `mevcut_miktar`...). Şema değiştirilmez. Türkçe-İngilizce eşleme yalnızca repository katmanında yapılır.

## Kapsam dışı: ekleme, varsa kaldırma planına bak
Bu kavramlar genel bir perakende/POS şablonundan veya başka projelerden gelmiştir. Kırtasiye sitesinde karşılıkları yoktur:
- Tedarikçi, marka, sayım (stock count), kasa hareketi, denetim logu (audit log), baskı işi (print job)
- Müşteri cari hesabı, bakiye, veresiye, tahsilat; "Peşin Kasa Müşterisi"
- Alış fiyatı, toptan fiyat, KDV oranı, raf/reyon konumu, barkod, birim, ürün kodu
- Demirbaş, zimmet, personel, müdürlük, arıza-bakım; temizlik ürünleri
Alan modelinde olmayan yeni bir tablo, alan veya ekran eklemeden önce sor.

Kaldırma sırası ve bekleyen kararlar: `docs/temizlik-plani.md`. Bir adım bitince o dosyada işaretlenir. Her aşamanın hazır prompt'u: `docs/claude-promptlari.md`.

## Öğrenci mağazası ve veri akışı
- Çalışan tek öğrenci mağazası `/shop`'tur: `ShopController` + `ShopService` + `app/Views/shop/index.php` (bölümler `app/Views/shop/partials/`, stil `public/assets/css/shop.css`, davranış `public/assets/js/shop.js`). Sepet ve sipariş sunucuda tutulur ve Supabase'e yazılır.
- Eski mağaza (`MagazaController`, `/kirtasiyeler`, `/sepet`, `/siparisler` gibi yönlendirme adresleri, `app/Views/magaza/`, `layouts/magaza.php`, `magaza.css`, `public/assets/js/magaza/`) 2. aşamada silindi; geri getirilmez. Sesli Oku (`partials/sesli-oku.php`, `public/assets/js/sesli-oku.js`) 6b'de `/shop`'a bağlandı.
- Akış: tarayıcı → PHP (web rotaları veya `/api/v1/...`) → `SupabaseClient` → Supabase. Tarayıcı Supabase'e doğrudan bağlanmaz; anon key, Supabase JS kütüphanesi ve RLS'e dayanan bir çözüm kullanılmaz.
- İş kuralları (fiyat, stok, sipariş durumu, ödeme sonucu) sunucuda çalışır. Birden fazla tabloya yazan işlemler Supabase RPC'si olarak atomik yapılır.

## Kodlama kuralları
- Kod tanımlayıcıları (sınıf, metot, değişken, dizi anahtarı) İngilizce. Kullanıcıya görünen metinler, yorumlar ve commit mesajları Türkçe.
- Bir modelin döndürdüğü dizide aynı veri iki anahtarla gelmez (`name` ve `urun_adi` birlikte olmaz).
- Veritabanında karşılığı olmayan değer uydurulmaz. Bilinmeyen alan `null` döner, görünümde "—" gösterilir.
- Gizli anahtar ve `SUPABASE_SERVICE_KEY` koda, loga veya tarayıcıya yazılmaz. Tam kart numarası ve CVV hiçbir yerde saklanmaz ya da sunucuya gönderilmez; yalnızca son 4 hane tutulur.

## Bir iş ne zaman biter
- Değişen her PHP dosyası `php -l` kontrolünden temiz geçer, `composer check` (lint, PHP-CS-Fixer, PHPStan, PHPUnit) geçer. Yeni davranış için test eklenir.
- Bir şey silindiyse ona yapılan başka referans kalmadığı `grep` ile gösterilir (rota, `use`, view, JS import, sidebar bağlantısı, docs).
- Davranışı değiştiren her şey (rota, API yanıtı, veritabanı) özette açıkça belirtilir. Rota veya API değiştiyse `docs/api.md` güncellenir.

## Dikkat
- Proje kökü web köküdür. Yeni bir statik dosya türü eklenirse hem `.htaccess` hem `router.php` içindeki izin listesi güncellenir.
- `database/supabase/` altındaki numaralı betikler Supabase'de çalıştırıldı. Değişiklik için yeni numaralı dosya açılır.
- Stok miktarı hiçbir zaman doğrudan değiştirilmez; her değişiklik stok_hareket kaydıyla yapılır.
- Supabase MCP salt okunurdur. Şemayı ve veriyi kontrol etmek için kullan; tahmin etme, sorgula. Betik çalıştırmaz: `database/supabase/` altındaki yeni betikleri kullanıcı SQL Editor'da çalıştırır.
- Yerel veritabanı (SQLite/MySQL, PDO) ve yerel mod yoktur. Uygulama yalnızca Supabase ile çalışır; `.env` içinde `SUPABASE_URL` veya `SUPABASE_SERVICE_KEY` eksikse açılmaz (503 ve eksik ayarın adı). Veri erişimi `app/Repositories/` üzerindendir; testler `tests/Repositories/` altındaki bellek içi repository'lerle Supabase'e bağlanmadan çalışır.
- API Bearer token'ı Supabase Auth oturum token'ıdır; yalnızca `BearerAuth` ile doğrulanır, sunucuda saklanmaz. Gerçek Supabase'e karşı elle kontrol: `tests/supabase_auth_check.php`.
