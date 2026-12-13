# Değerlendirme kontrol listesi

Ders ölçütlerine göre projenin 12.12.2026 tarihli durumu. Kaynak: "Proje değerlendirme ölçütleri" PDF'i. Kurallar: `.claude/rules/degerlendirme-olcutleri.md`.

Bu liste dosya, rota ve geçmiş taramasına dayanır; ekranlar tek tek elle denenmemiştir. Bir eksik giderilince işaretlenir.

## Açık eksikler

| Ölçüt (puan) | Eksik | Aşama |
|---|---|---|
| Backend CRUD (15), Veritabanı (15) | ✅ Kategori, üniversite ve kırtasiye bağlı verisi yoksa silinebiliyor; bağlıysa 409 ve neden | Aşama 5 (paneller) |
| API (10) | ✅ `DELETE` ürün, kategori, üniversite, kırtasiye, sepet kalemi ve başvuruda var; `GET /api/v1/stock-movements` süzme ve sayfalama | Aşama 5 (paneller) |
| Gereksinim (10) | ✅ `DELETE` desteği artık uygulamada var; belge her aşamada yeniden karşılaştırılmalı | Her aşama |
| Dağıtım (5) | Canlı adres veya çalıştırılabilir paket yok | Teslimden önce |
| Arayüz (10) | ✅ Herkese açık ana sayfa eklendi (`/`, HomeController) | Aşama 4 |
| Sunum (5) | Sunum ve savunma notları hazır değil | Teslimden önce |

## Var olanlar
- Giriş, çıkış, kayıt; Supabase Auth; rol bazlı yetki; CSRF; tablolarda RLS (014).
- Katmanlı yapı (controller, service, repository), tek yönlendirici, PHPUnit, PHPStan, CI.
- Git deposu ve GitHub; README, API belgesi, ER diyagramı, gereksinim belgesi.

## Bekleyenler (7. aşama, 13.12.2026)
- **Giriş sınırı ve CSP code-review düzeltmeleri commit edilmedi, ertelendi.** `sertlestirme-teslim` dalında çalışma ağacında duruyor: deneme şifreden önce dosya kilidiyle sayılır, Supabase'e ulaşılamazsa geri alınır, IP `True-Client-IP`/`CF-Connecting-IP`'den okunur; CSP'de `APP_URL` kökeni ve `img-src https:`. Commit'ten önce: `tests/Feature/LoginThrottleTest.php:57`'deki PHPStan hatası (`argument.unresolvableType`) düzeltilir ve `.env.example`'daki `APP_KEY` boşaltılır (gerçek anahtar yazılmış; `.env` veya Render'da kullanılıyorsa değiştirilir).
- **Şifremi unuttum:** bu aşamada yapılmayacak (kullanıcı kararı); `docs/requirements.md`'de "planlanıyor" olarak kalır.
- **Canlı yayın:** altyapı hazır (`Dockerfile`, `render.yaml`, README); Render'a yayını kullanıcı yapar.

## Teslimden önce
- [x] Temiz bir bilgisayarda README'deki adımlarla kurulum denendi (13.12.2026: boş klon; Composer/`zip` gereksinimi eklendi)
- [ ] Canlı sunucu veya çalıştırılabilir paket hazır (altyapı hazır, yayını kullanıcı yapacak)
- [x] Panel formları elle denendi (13.12.2026: bellek içi sunucu + CSRF'li HTTP; kategori/üniversite/kırtasiye/ürün/stok/sipariş/iade; ayrıntı test raporunda)
- [x] Gereksinim belgesi ile uygulama karşılaştırıldı (işlev, senaryo ve UML güncellendi)
- [x] Test raporu güncel (288 test; temiz kurulum ve panel form sonuçları)
- [x] Sunum notları hazır (`notlarım/sunum-notlari.md`; commit edilmez); mimari, veritabanı ve giriş akışı anlatılabiliyor
- [x] Hız turu yapıldı; büyük katalog sayfalaması bilinen sınır olarak yol haritasına yazıldı (KAdmin panosunda çift ürün okuması düzeltildi)
