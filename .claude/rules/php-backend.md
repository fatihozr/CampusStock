---
paths:
  - "app/**/*.php"
  - "routes/**/*.php"
---
# PHP backend kuralları

## Genel
- Yeni veya baştan düzenlenen her dosya `declare(strict_types=1);` ile başlar. Parametre, dönüş ve özellik tipleri yazılır.
- PSR-12 biçimi kullanılır. Her dosyada bir sınıf bulunur ve dosya adı sınıf adıyla aynıdır. Genişletilmeyecek sınıflar `final` olur.
- Yönlendirici `App\Config\Router`'dır, rotalar `routes/web.php`'de tanımlanır. Eski `App\Core\Router`, `Request`, `Response` ve `Env` silindi; geri getirilmez.

## Katmanlar
- **Controller:** İsteği okur ve doğrular, bir Service çağırır, view ya da JSON döndürür. İş kuralı, hesaplama veya veri dönüştürme içermez. Bir metot ~40 satırı geçerse mantık Service'e taşınır.
- **Service (`app/Services/`):** İş kuralları burada yaşar: stok düşme, sipariş durum geçişi, iade, tutar hesabı. Service `$_GET`, `$_POST` veya `$_SESSION` okumaz; bunları parametre olarak alır.
- **Repository (`app/Repositories/`):** Veri erişiminin tek yeridir. Uygulama `Repositories` üzerinden Supabase uygulamasını alır; testler `tests/Repositories/` altındaki bellek içi uygulamaları yerleştirir. Model ve controller `SupabaseClient`'ı doğrudan çağırmaz.
- PDO ve yerel veritabanı (SQLite/MySQL, `App\Config\Database`) 5. aşamada kaldırıldı; geri getirilmez. Yerel mod (`MockDataService`) 7. aşamada kaldırıldı; uygulama yalnızca Supabase ile çalışır, bellek içi repository'ler yalnızca testlerdedir.
- API Bearer token'ı Supabase Auth oturum token'ıdır ve yalnızca `App\Services\BearerAuth` ile doğrulanır; token sunucuda saklanmaz.

## Alan sınırı
- Yeni varlık, alan veya iş kavramı yalnızca CLAUDE.md'deki alan modelinde varsa eklenir.
- Fiyat ve stok miktarı `stok` tablosundan (kırtasiye × ürün) okunur, ürünün kendisinden okunmaz.
- Sipariş durumları ve ödeme yöntemleri dağınık string'ler olarak değil, tek yerde tanımlanan sabitler (enum) olarak kullanılır.

## Yetkilendirme
- Yetki kontrolü tek yerde yapılır: ya constructor'da `Auth::requireRole(...)` ile ya da metot başında. İkisi birden yapılmaz.
- GET (ve HEAD) istekleri durum değiştirmez: silme, onaylama, çıkış, kurulum gibi her işlem POST/PUT/PATCH/DELETE rotasıdır. Bağlantı (`<a href>`) yerine CSRF alanlı küçük bir form (buton) kullanılır.
- Durum değiştiren her POST/PUT/PATCH/DELETE işleminde CSRF doğrulanır. Doğrulama merkezidir (`Router` → `App\Helpers\CsrfGuard`); controller'da tekrar yapılmaz. Yeni muafiyet `CsrfGuard::EXEMPT_ROUTES`'a gerekçesiyle eklenir ve sorulur.
- KAdmin yalnızca kendisine atanmış kırtasiyelerin verisini görür ve değiştirir. Üye yalnızca kendi sepetini, siparişlerini ve iadelerini görür. Bu kontroller Service katmanında yapılır; arayüzde gizlemek yetmez.

## Hata yönetimi
- Boş `catch` yazılmaz. Hata ya loglanıp anlamlı bir mesajla döndürülür ya da yeniden fırlatılır.
- Kullanıcıya teknik ayrıntı (SQL, yığın izi, Supabase yanıtı) gösterilmez. Ayrıntı `error_log` ile kaydedilir.
- API yanıtları `BaseApiController`'daki `success()` ve `error()` yardımcılarıyla tek biçimde döner.

## Girdi
- Dış girdi (`$_GET`, `$_POST`, JSON gövdesi) `App\Helpers\Validator` ile doğrulanır ve tipine çevrildikten sonra kullanılır.
- Miktar ve tutar negatif olamaz. Bu kural veritabanında da var (005 numaralı betik), ama uygulama da kendi kontrolünü yapar.
