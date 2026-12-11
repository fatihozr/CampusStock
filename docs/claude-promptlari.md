# Claude Code prompt'ları

Bu prompt'lar `docs/temizlik-plani.md`'deki aşamaları sırayla uygulatmak için hazırlandı. Ayrıntılar `CLAUDE.md` ve plan dosyasında yazdığı için prompt'lar kısa tutuldu. Kararlar (K1–K6) plandaki 0. bölümde verildi.

## Sıradaki aşama (her seferinde bunu yapıştır)

Aşağıdaki prompt plandaki sıradaki aşamayı bulur ve o aşamanın bu dosyadaki prompt'unu uygular. Aşama prompt'larını ayrıca yapıştırmana gerek yok.

```
CLAUDE.md, docs/temizlik-plani.md ve docs/claude-promptlari.md dosyalarını oku.

1. Durumu bul: docs/temizlik-plani.md'de tamamlanmamış ([ ] olan) ilk aşamayı bul. 6. aşama 6a, 6b ve 6c olarak ayrı ayrı yapılır; her seferinde yalnızca birini al. 0. bölümdeki kararları da oku. O aşama bir karara bağlıysa ve karar henüz verilmemişse (ör. 4. aşama için K1), dur ve bana sor. Karar gereği atlanacak bir aşamaysa nedenini söyle ve onu atla.

2. Bana özet ver: hangi aşamadasın, bu aşamada ne yapılacak, hangi branch açılacak ve benden ne gerekecek (karar, Supabase betiği vb.). Onayımı bekle.

3. Uygula: Önce main'den aşamanın branch'ini aç. Branch adı aşamanın prompt'unda yazar; yazmıyorsa temizlik/<no>-<kısa-ad> kullan. main'e asla commit etme. Sonra docs/claude-promptlari.md'de bu aşamanın prompt'unu bul ve talimatlarına sırasıyla uy. Prompt'ta "bana sor", "onayımdan sonra" veya "seçimi bana bırak" yazan her yerde dur. Bu kararları kendin verme.

4. Bitir:
   - Testleri çalıştır ve çıktısını göster.
   - Bir şey sildiysen başka referans kalmadığını grep ile kanıtla.
   - Plandaki bu aşamanın maddelerini [x] yap.
   - Commit et.
   - Supabase'de çalıştırmam gereken bir betik varsa ayrıca listele.
   - /code-review çalıştır. Temiz çıkarsa branch'i main'e birleştir; bulgu varsa düzelt ve bana sor.

5. Dur: Bir sonraki aşamanın adını ve neler gerektirdiğini tek cümleyle söyle, ama ona başlama.

Planla gerçek kod arasında bir çelişki görürsen (ör. silinecek bir dosya artık yoksa veya beklenmeyen bir referans çıkarsa) devam etme, önce bana söyle.
```

Bu prompt commit'ten sonra `/code-review` çalıştırır. Temiz çıkarsa branch'i main'e birleştirir; bulgu varsa düzeltir ve sana sorar.

## Her aşamada aynı akış

1. `/clear` ile yeni bir oturum başlat.
2. Aşamanın başlığında `/effort high` notu varsa önce bu komutu ayrı bir mesaj olarak yaz.
3. `Shift+Tab` ile plan moduna geç ve "Sıradaki aşama" prompt'unu (ya da aşamanın kendi prompt'unu) yapıştır.
4. Gelen planı oku; gerekirse `Ctrl+G` ile düzelt, sonra onayla.
5. Claude iş bitince `/code-review` çalıştırır. Temiz çıkarsa branch'i main'e birleştirir; bulgu varsa düzeltir ve sana sorar.

Yarıda kalan bir aşama için `/rename temizlik-N` ile oturuma isim ver; sonra `claude --resume temizlik-N` ile kaldığın yerden devam et.

---

## Hazırlık: kurallar ve kararlar (tamamlandı)

```
Bu repoya yeni eklediğim CLAUDE.md, .claude/ klasörü, docs/temizlik-plani.md ve docs/claude-promptlari.md dosyalarını oku.

1. Testleri çalıştır ve şu anki durumun geçtiğini göster.
2. Kurallarla mevcut kod arasında çelişki varsa listele, hiçbir şeyi değiştirme.
3. Kararlarımı docs/temizlik-plani.md'deki 0. bölüme işle ve plana etkilerini yaz:
   - K1 POS: [kalsın / kaldırılsın]
   - K2 Teslimat: [Gel-Al / kargo / ikisi]
   - K4 Adlandırma: [kod İngilizce / her şey Türkçe]
   - K5 Ders belgeleri: [docs/ders/ altına taşınsın / repodan çıkarılsın / kalsın]
   - K6 Sesli Oku: [/shop'a taşınsın / silinsin]

Sonra "chore: Claude Code kuralları ve temizlik planı" mesajıyla commit et.
```

## 1. Başka projeden gelen dosyalar

```
docs/temizlik-plani.md'deki 1. aşamayı uygula. Branch: temizlik/1-yabanci-dosyalar

- Silmeden önce her dosyanın kodda, seed verisinde ve docs'ta referansı olmadığını grep ile göster.
- database.sqlite ve public/uploads/ için git rm --cached kullan; dosyaları diskten silme, .gitignore'a ekle.
- K5 gereği ders belgelerini (midterm-project.pdf, project-evaluation.pdf, Gereksinim_Analizi_...docx) da git rm --cached ile takipten çıkar; bunları ve docs/Vize_Uygulama_*.pdf dosyalarını .gitignore'a ekle. Diskten silme.
- Testleri çalıştır, plandaki maddeleri [x] yap ve commit et.
```

## 2. Ölü kod

```
docs/temizlik-plani.md'deki 2. aşamayı uygula. Branch: temizlik/2-olu-kod

Önce listedeki her sınıf için routes/web.php'de, use ifadelerinde, view'larda, testlerde ve docs'ta referans ara ve sonucu tablo olarak göster. Referansı olan bir şey çıkarsa silme, bana sor.

Ulaşılamayan eski mağaza dosyaları da bu aşamada (plandaki madde). Silmeden önce MagazaController'ın sadece yönlendirme yaptığını ve app/Views/magaza/, layouts/magaza.php ve public/assets/js/magaza/ dosyalarını hiçbir controller'ın göstermediğini kanıtla. K6 gereği sesli-oku dosyalarını (partials/sesli-oku.php, sesli-oku.js) silme, ayrı bırak; 6b'de /shop'a taşınacaklar.

Onayımdan sonra sil. CashMovement çağrılarını CustomerController ve CustomerApiController'dan kaldır; davranış değişmemeli, çünkü sınıf zaten bir şey yapmıyordu. Silinenleri docs/file-guide.md'den de çıkar.

Bitirince testleri çalıştır ve hiçbir referans kalmadığını grep ile kanıtla.
```

## 3. Alan dışı iş kavramları

```
docs/temizlik-plani.md'deki 3. aşamayı uygula. Branch: temizlik/3-alan-disi

Plan:
1. Product modelinin uydurduğu alanları (purchase_price, wholesale_price, tax_rate, shelf_location, barcode, code, unit, min_stock) hangi view, controller, rapor, dışa aktarma, JS ve testin kullandığını tablo olarak çıkar.
2. Müşteri cari hesabı (balance, adjustBalance, /customers/payment, "Peşin Kasa Müşterisi") için de aynı tabloyu çıkar.
3. Her kullanım için öneride bulun: kaldırılsın mı, "—" mi gösterilsin, yoksa gerçek veriye mi bağlansın. Kritik stok eşiği için stok tablosuna kolon gerekiyorsa yeni numaralı bir Supabase betiği öner, ama yazmadan önce sor.

Onayımdan sonra uygula, testleri güncelle ve hangi ekrandan neyin kalktığını özetle.
```

## 4. POS'un kaldırılması (sadece K1 = kaldırılsın ise)

```
docs/temizlik-plani.md'deki 4. aşamayı uygula. Branch: temizlik/4-pos

Sıra önemli:
1. İade akışını (SaleController::handleReturn ve PosService içindeki iade kaydı) Order/ReturnRequest tarafına taşı ve testini yaz. Testler geçmeden 2. adıma geçme.
2. Plandaki POS dosyalarını, rotalarını, sidebar bağlantılarını ve docs/api.md'deki girdilerini sil.
3. Dashboard ve raporlardaki satış rakamlarını sipariş verisinden hesapla. Aynı mock veriyle önceki ve sonraki rakamları karşılaştırıp göster.
```

## 4b. CSRF koruması

```
docs/temizlik-plani.md'deki 4b aşamasını uygula. Branch: temizlik/4b-csrf

1. POST kabul eden tüm web rotalarını (routes/web.php) listele ve her biri için CSRF doğrulaması olup olmadığını tablo olarak göster. Token alanı olmayan POST formlarını da listele.
2. Doğrulamayı tek yerde (Router::dispatch içinde tüm POST'lar için) mi yoksa controller'larda mı yapmayı önerdiğini artı ve eksileriyle yaz. Seçimi bana bırak.

Onayımdan sonra:
- Doğrulamayı seçilen yöntemle ekle, eksik formlara Csrf::field() koy.
- partials/header.php'ye <meta name="csrf-token"> ekle; api.js'in başlığı dolu gitsin.
- Token'sız, yanlış token'lı ve doğru token'lı POST için testleri yaz.
- Formların hâlâ çalıştığını kontrol et (ürün ekle/sil, stok işlemi, kategori, kırtasiye, kullanıcı, iade).
```

## 5. Yerel veritabanı katmanı

Bu aşamadan önce /effort high komutunu ayrı bir mesaj olarak yaz.

```
docs/temizlik-plani.md'deki 5. aşamayı uygula. Branch: temizlik/5-yerel-db

Plan:
1. ApiToken ve Order'ın PDO'ya bağlı tüm yollarını çıkar. API girişinin uçtan uca nasıl çalıştığını anlat.
2. ApiToken'ı Supabase'e taşımak için iki seçenek öner: (a) 008 numaralı yeni betikle bir api_token tablosu, (b) Supabase Auth oturum token'ı. Artılarını ve eksilerini yaz; seçimi bana bırak.

Seçimimden sonra şu sırayla ilerle:
- ApiToken'ı taşı ve login, me ve logout için API testlerini yaz.
- Testler geçince Order'daki PDO dalını ve ensureTableExists'i kaldır.
- En son Database.php, schema.sql, seeders/, install.php, database.sqlite dosyalarını ve .env.example'daki DB_* satırlarını sil.
- ER diyagramını docs/er-diyagrami.drawio olarak taşı ve kopyasını sil. README'yi güncelle.

Supabase'de benim çalıştırmam gereken betikleri en sonda ayrıca listele.
```

## 6a. Mağaza (`/shop`): sunucu tarafı

Bu aşamadan önce /effort high komutunu ayrı bir mesaj olarak yaz.

```
docs/temizlik-plani.md'deki 6a aşamasını uygula. Branch: temizlik/6a-shop-sunucu

Plan modunda:
1. ShopController'daki her metodu çıkar: ne yapıyor, hangi modelleri ve Supabase tablolarını kullanıyor, içinde hangi iş kuralları var.
2. Sepetten siparişe geçişin ve stok düşmenin şu an atomik olup olmadığını kontrol et (003 numaralı betikteki RPC kullanılıyor mu?).
3. Teslimat kararıma (K2: Gel-Al ve kargo birlikte) göre mevcut Gel-Al kodunu ve kargo için eksik olanları (enum, ücret hesabı, kargo kaydı, Supabase'de tablo/kolon) listele.
4. İş mantığını Service katmanına taşımak için bir plan öner.

Onayımdan sonra:
- İş mantığını Service'e taşı, controller ince kalsın. Davranış değişmesin.
- Fiyat ve stok her zaman sunucuda stok tablosundan okunsun; istekte gelen fiyat kullanılmasın.
- Atomik olmayan bir işlem varsa yeni numaralı bir Supabase betiği öner ve yazmadan önce bana sor.
- Yetki testleri yaz: öğrenci başkasının sepetine ve siparişine erişemez; istekte fiyat değiştirilirse sunucu bunu kabul etmez.

Supabase'de benim çalıştırmam gereken betikleri en sonda listele.
```

## 6b. Mağaza (`/shop`): view'ın bölünmesi

```
docs/temizlik-plani.md'deki 6b aşamasını uygula. Branch: temizlik/6b-shop-view

app/Views/shop/index.php (1229 satır) davranış değiştirmeden düzenlenecek:
1. Önce dosyanın bölümlerini çıkar ve hangi partial'lara ayrılacağını öner (ör. kırtasiye seçimi, ürün listesi, ürün kartı, sepet, sipariş özeti).
2. Onayımdan sonra partial'lara böl; app/Views/partials/ veya app/Views/shop/partials/ altına koy.
3. Inline <script>'i public/assets/js/shop.js'e, inline <style>'ı CSS dosyasına taşı. Doğrudan fetch çağrılarını api.js üzerinden yap.
4. K6 gereği Sesli Oku'yu (partials/sesli-oku.php, sesli-oku.js) /shop'a ekle.

Her adımdan sonra sayfanın aynı çalıştığını kontrol et: kırtasiye seçimi, arama, sepete ekleme, adet değiştirme, sipariş verme.
```

## 6c. Mağaza (`/shop`): uçtan uca kontrol

```
docs/temizlik-plani.md'deki 6c aşamasını uygula. Branch: temizlik/6c-shop-kontrol

1. Uygulamayı Supabase moduyla çalıştır ve öğrenci olarak şu akışı uçtan uca dene, bir kez Gel-Al bir kez kargo ile (K2): kırtasiye seç → ürün ara → sepete ekle → adet değiştir → sipariş ver → /account/orders'da gör. Sonra aynı siparişi KAdmin hesabıyla panelde gör ve durumunu güncelle. Her adımda Supabase'e neyin yazıldığını yaz.
2. Erişilebilirlik kontrolü yap: form etiketleri, alt metinleri, klavyeyle kullanım ve Sesli Oku (K6).
3. README ve docs/file-guide.md'yi güncelle, plandaki 6. aşama maddelerini [x] yap.
```

## 7. Repository katmanı

```
docs/temizlik-plani.md'deki 7. aşamayı uygula. Branch: temizlik/7-repository

Hepsini tek seferde değil, varlık varlık yap. Önce sadece Product için:
1. app/Repositories/ altında bir ProductRepository arayüzü, SupabaseProductRepository ve testler için InMemoryProductRepository yaz.
2. Product modelindeki SupabaseClient::isEnabled() dallarını kaldır; model ve controller repository'yi kullansın.
3. MockDataService'in Product'a ait kısmını InMemory sınıfına taşı.

Bitince bana göster. Kalıbı onaylarsam aynısını diğer varlıklara sırayla uygula, her biri ayrı bir commit olsun. En son MockDataService'i çalışma zamanından tamamen çıkar.
```

## 8. Kod kalitesi

```
docs/temizlik-plani.md'deki 8. aşamayı uygula. Branch: temizlik/8-kalite

1. Adlandırmayı K4 kararıma göre birleştir. Modeller tek bir anahtar seti döndürsün (ör. name ve urun_adi birlikte olmasın). Önce tek bir dosyada yapıp bana göster.
2. Tüm PHP dosyalarına declare(strict_types=1) ve tipleri ekle. Her klasör ayrı bir commit olsun.
3. 300 satırı geçen view'ları partial'lara böl; inline script ve style'ları dosyalara taşı. En büyük dosyadan başla.
4. Controller'lardaki çift yetki kontrolünü kaldır ve iş mantığını Service katmanına taşı.

Her adımdan sonra testleri ve php -l kontrolünü çalıştır.
```

## 9. Araçlar ve belgeler

```
docs/temizlik-plani.md'deki 9. aşamayı uygula. Branch: temizlik/9-araclar

1. composer.json'a dev bağımlılığı olarak PHPUnit, PHPStan ve PHP-CS-Fixer ekle. PHPStan'i 5. seviyede başlat; çıkan hataları ya düzelt ya baseline'a al, hangisini neden seçtiğini açıkla.
2. tests/test_api_endpoints.php'yi PHPUnit testlerine dönüştür; test sayısı azalmamalı.
3. .github/workflows/ci.yml dosyasını yaz: her push'ta php -l, PHP-CS-Fixer (dry-run), PHPStan ve PHPUnit çalışsın.
4. CLAUDE.md'deki komutları yeni araçlara göre güncelle ve .claude/settings.json'daki Stop hook'unu composer test'e çevir.
5. README, docs/api.md, docs/file-guide.md ve docs/requirements.md'yi son duruma göre güncelle.
```

---

## Notlar

- Claude bir Supabase betiği önerdiğinde onu Supabase SQL Editor'da **sen** çalıştırırsın; Claude Code Supabase'ine doğrudan erişemez. Betik çalışmadan bir sonraki aşamaya geçme.
- En riskli aşamalar 5 ve 6a; planlarını dikkatle oku.
- 6a'daki yetki testleri tüm temizlikteki en önemli kontrol, atlama.
