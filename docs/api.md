# 📚 Kırtasiye Stok ve Satış Sistemi - RESTful API Dokümantasyonu (Frontend Ekibi İçin)

Bu doküman, frontend (React, Vue, Next.js, mobil veya HTML5/JavaScript) geliştirecek ekip arkadaşımız için **Kırtasiye Stok ve Satış Yönetim Sistemi** arka plan servislerini (Backend REST API) eksiksiz olarak açıklamaktadır.

---

## 🌐 1. Genel Bilgiler ve Bağlantı Kuralları

- **Base URL:** `http://localhost/api/v1` (veya `http://localhost:8000/api/v1`)
- **İçerik Türü (Content-Type):** `application/json; charset=utf-8`
- **CORS Desteği:** Sistemde otomatik CORS aktiftir (`Access-Control-Allow-Origin: *`, `GET, POST, PUT, DELETE, OPTIONS`). Frontend'i `localhost:3000` (React) veya `localhost:5173` (Vite/Vue) üzerinde çalıştırdığınızda herhangi bir CORS engeline takılmazsınız.
- **CSRF koruması:** Durum değiştiren her istek (`POST`, `PUT`, `PATCH`, `DELETE`), web ve API fark etmeksizin, router'da merkezi olarak doğrulanır (`App\Helpers\CsrfGuard`). Belirteç `X-CSRF-Token` başlığıyla (sayfadaki `<meta name="csrf-token">` değeri; `api.js` bunu otomatik ekler) ya da form alanı `_csrf_token` ile gönderilir. Belirteç yoksa veya yanlışsa `403` döner. **Muaf olanlar:** (1) geçerli bir `Authorization: Bearer <token>` ile gelen `/api/` istekleri; geçersiz, süresi dolmuş veya çıkışla kapatılmış token muafiyet sağlamaz. (2) `POST /api/v1/auth/login`: token almanın tek yolu olduğu için. (3) `POST /api/v1/auth/refresh`: token'ının süresi dolan istemcinin elinde geçerli token ya da oturum olmadığı için. Bu iki uç oturum açmaz, çerez okumaz; yalnızca token döndürür.
- **Standart Yanıt Formatı (JSON):**
  Tüm uç noktalar tutarlı bir JSON yapısıyla döner:

```json
{
  "success": true,
  "message": "İşlem başarılı açıklama mesajı",
  "data": { ... },
  "timestamp": "2026-11-18T13:40:00+03:00"
}
```

Hata durumunda:
```json
{
  "success": false,
  "message": "Hatanın açıklaması",
  "errors": null,
  "timestamp": "2026-11-18T13:40:00+03:00"
}
```

---

## 📦 2. Ürün ve Stok API'leri (`/products`)

> **Not:** Ürün ekleme, güncelleme, silme, kırtasiyede satışa açma ve fiyat uçları 2.4–2.8'dedir. 2.3'teki stok ucu `403` döner. Stok giriş/çıkışı panelden (`POST /products/stock-in`, `/products/stock-out`) yalnızca kırtasiyeye atanmış KAdmin tarafından yapılır; Genel Admin stok hareketi yapmaz.

### 2.1 Tüm Ürünleri Listele & Filtrele
- **Metot:** `GET`
- **Endpoint:** `/api/v1/products`
- **Query Parametreleri (İsteğe Bağlı):**
  - `q` veya `search`: Ürün adı veya açıklamasında arama (Örn: `?q=kalem`)
  - `category_id`: Belirli bir kategorideki ürünler (Örn: `?category_id=2`)
  - `limit`: Sayfa başı kayıt (Varsayılan: `100`)
  - `offset`: Sayfalama başlangıcı (Varsayılan: `0`)
  - `store_id`: Yalnızca bu kırtasiyenin ürünleri. Genel Admin her kırtasiyeyi seçebilir (verilmezse tümü); Kırtasiye Yöneticisi yalnızca atandığı kırtasiyeleri seçebilir (verilmezse ilk ataması, atanmadığı kırtasiye `403`). Pozitif tam sayı değilse (`0`, `abc`) `400`. Atamalar her istekte veritabanından okunur; geri alınan atama oturum kapanmadan geçerli olur.
- **Davranış değişikliği (2026-12-12):** `q`/`search` metin değilse (ör. `q[]=`) yok sayılır.

**Başarılı Yanıt Örneği (`200 OK`):**
```json
{
  "success": true,
  "message": "Ürünler başarıyla listelendi",
  "data": {
    "products": [
      {
        "id": 1,
        "name": "Faber-Castell Grip 2011 0.7mm Versatil Kalem - Gece Mavisi",
        "description": "Gece mavisi versatil kalem",
        "category_id": 2,
        "category_name": "Mekanik & Versatil Kalemler",
        "image_url": "",
        "store_id": 1,
        "sale_price": 165.00,
        "current_stock": 48.00
      }
    ],
    "total": 20,
    "limit": 100,
    "offset": 0
  }
}
```
- Hiçbir kırtasiyede stok satırı olmayan üründe `store_id`, kategorisi bulunamayan üründe `category_name` `null` döner (önceden `1` ve "Genel Kırtasiye" uyduruluyordu; 2026-12-11).
- `total` süzgece (arama, kategori, kırtasiye) uyan ürünlerin toplam sayısıdır; `limit` ve `offset` onu etkilemez. **Yanıt değişikliği (2026-12-11):** önceden yalnızca dönen sayfadaki ürün sayısını veriyordu.

---

### 2.2 Tekil Ürün Detayı
- **Metot:** `GET`
- **Endpoint:** `/api/v1/products/{id}`
- **Query:** `store_id` 2.1'deki gibi seçilir; ürün o kırtasiyedeki stok ve fiyatıyla döner. **Davranış değişikliği (2026-12-12):** Genel Admin artık `?store_id=` verebilir (önceden yok sayılıyordu).

---

### 2.3 Hızlı Stok Artırma / Azaltma (kapalı)
- **Metot:** `POST`
- **Endpoint:** `/api/v1/products/adjust-stock`
- **Durum:** Her kullanıcıya `403` döner (oturum yoksa `401`). Stok yalnızca panelden, KAdmin'in stok giriş/çıkışıyla değişir. Aşağıdaki gövde eski tasarımdır, işlenmez.
- **Request Body (JSON):**
```json
{
  "product_id": 1,
  "quantity": 10,
  "movement_type": "purchase",
  "notes": "Toptancıdan yeni koli girişi"
}
```

---

### 2.4–2.8 Ürün yazma uçları

Oturum ya da Bearer token gerekir (yoksa `401`). Oturumla çağrılıyorsa `X-CSRF-Token` başlığı zorunludur.

| # | Metot ve adres | Kim | Gövde | Başarı |
|---|---|---|---|---|
| 2.4 | `POST /api/v1/products` | Genel Admin, KAdmin | `name`, `category_id`, `description?`; KAdmin için ayrıca `price`, `quantity`, `store_id?`. Görsel için `multipart/form-data` ile `image` | `201` |
| 2.5 | `PUT /api/v1/products/{id}` | Genel Admin; KAdmin yalnızca ürünün tek satıcısı kendi kırtasiyesiyse | `name`, `category_id`, `description?`, `remove_image?`, `store_id?` | `200` |
| 2.6 | `DELETE /api/v1/products/{id}` | Genel Admin | — | `200` |
| 2.7 | `POST /api/v1/stores/{id}/products` | O kırtasiyenin KAdmin'i | `product_id`, `price`, `quantity` | `201` |
| 2.8 | `PUT /api/v1/stores/{id}/products/{productId}` | O kırtasiyenin KAdmin'i | `price` | `200` |

- `data`, ürünün 2.1'deki biçimidir (silmede yalnızca `id`). Hiçbir kırtasiyede satılmayan üründe `store_id` ve `sale_price` `null` döner.
- `price` 0 veya pozitiftir, en fazla 2 ondalık (`12.50` veya `"12,50"`); `quantity` 0 veya pozitif tam sayıdır ve açılış stoğu olarak `Giriş` hareketiyle yazılır.
- `PUT` tam güncellemedir: gönderilmeyen `description` boşalır. Görsel yalnızca `POST` ile yüklenebilir (JPEG, PNG, WebP; en fazla 2 MB); var olan ürünün görseli panelden değiştirilir.
- Hata kodları: `400` yoldaki kimlik geçersiz, `403` yetki yok, `404` ürün yok veya kırtasiyede satılmıyor, `409` aynı adda ürün var, ürün zaten satışta veya geçmişi olduğu için silinemiyor, `422` alan hataları (`errors`: alan adı → mesaj), `500` kayıt yazılamadı.

### 2.9 Stok hareketlerini listele ve filtrele
- **Metot:** `GET`
- **Endpoint:** `/api/v1/stock-movements`
- **Yetki:** Genel Admin bütün kırtasiyeleri görür; KAdmin yalnızca kendi kırtasiyesini (başka bir `store_id` isterse `403`); öğrenci `403`, oturumsuz `401`. Salt okunurdur: hareket yazmak stok giriş/çıkış formunun ve sipariş işlemlerinin işidir.
- **Sorgu parametreleri (hepsi isteğe bağlı):**

| Parametre | Değer | Açıklama |
|---|---|---|
| `store_id` | pozitif tam sayı | Kırtasiye. KAdmin vermezse kendi kırtasiyesi seçilir |
| `product_id` | pozitif tam sayı | Ürün |
| `direction` | `in` veya `out` | Giriş (miktar > 0) ya da çıkış (miktar < 0) |
| `type` | `Giriş`, `Satış`, `İade`, `İptal`, `Düzeltme` | `stok_hareket.hareket_tipi` |
| `movement` | `in`, `out` veya bir `type` değeri | Paneldeki tek "Hareket" filtresi: `in`/`out` yönü, tür adı türü seçer. Aynı istekte `direction` veya `type` de verilmişse onların üzerine yazmaz. Bilinmeyen değer `422` (`errors.movement`). Yanıttaki `filters` yine `direction` ve `type` olarak döner |
| `from`, `to` | `YYYY-AA-GG` | Tarih aralığı, iki gün de dahil; gün sınırı Europe/Istanbul saatiyle |
| `page` | pozitif tam sayı | Sayfa; sayfa başına 25 kayıt |

- **Yanıt (`200`):**
```json
{
  "success": true,
  "data": {
    "movements": [
      { "id": 12, "product_id": 1, "product_name": "Faber-Castell Grip 2011", "store_id": 1, "store_name": "İTÜ Ayazağa Merkez Kırtasiye",
        "movement_type": "Satış", "quantity": -2, "notes": "Sipariş #14", "created_at": "2026-12-13T04:50:20+00:00" }
    ],
    "filters": { "store_id": 1, "product_id": null, "direction": "out", "type": null, "from": "2026-12-01", "to": "2026-12-13" },
    "page": 1, "per_page": 25, "total": 7, "page_count": 1
  }
}
```
- **Hatalar:** Geçersiz değerde `422` ve `errors` (ör. `"from": "Başlangıç tarihi YYYY-AA-GG biçiminde geçerli bir tarih olmalıdır."`, bitiş başlangıçtan önceyse `errors.to`). Sayfa sayısını aşan `page` son sayfayı döner (yanıttaki `page` buna göre düzelir).
- **Web:** `GET /products/movements` aynı parametreleri alır; formda yön ve tür tek "Hareket" seçimidir (`movement`), kırtasiye ve ürün normal açılır listedir. Geçersiz filtrede yalnızca hatalı alan atılır; kırtasiye ve doğru girilen alanlar korunur, uyarı gösterilir. Tarayıcı da bitiş tarihinin başlangıçtan önce seçilmesini engeller.

---

## 🏷️ 3. Kategoriler API'si

### 3.1 Kategorileri Listele
- **Metot:** `GET`
- **Endpoint:** `/api/v1/categories`
- Kategoriler düzdür; eski `?tree=true` parametresi kaldırıldı (var olmayan bir metodu çağırıp 500 dönüyordu) ve yok sayılır.

**Başarılı Yanıt Örneği (`200 OK`):**
```json
{
  "success": true,
  "message": "Kategoriler listelendi",
  "data": [
    { "id": 1, "name": "Kalem & Yazı Gereçleri", "slug": "kalem-yaz-gere-leri", "product_count": 4 }
  ]
}
```
**Yanıt değişikliği (2026-12-11):** Supabase'de karşılığı olmayan `description` alanı kaldırıldı. Yanıtta artık `kategori_id` / `kategori_adi` tekrarı yoktur.

> **Kategori, üniversite ve kırtasiye yazma kuralları (3.2–3.3, 8.4–8.5, 9.4–9.5; 2026-12-12, K10):** Yalnızca Genel Admin (`admin`, rolün `catalog` yetkisi) ekler ve düzenler. Kırtasiye Yöneticisi ve öğrenci `403`, oturum yoksa `401` (yoldaki kimlik geçersiz olsa da). Gövde JSON'dur (oturumla çağrılıyorsa `X-CSRF-Token` başlığı zorunlu). Ekleme `201`, düzenleme `200` döner; `data` kaydın okuma uçlarındaki biçimidir (kategoride `product_count` dahil, 3.1'deki gibi). Düzenleme bütün alanları birlikte gönderir: gönderilmeyen isteğe bağlı alan boşaltılır (`null`). Hata kodları: `400` yoldaki kimlik pozitif tam sayı değil, `404` kayıt yok, `409` tekillik çakışması (`errors` alanında hangi alan), `422` alan hataları (`errors`: alan adı → mesaj).
>
> **Davranış değişikliği (2026-12-12):** `POST /api/v1/categories` ve `POST /api/v1/universities` önceden her kullanıcıya `403` dönüyordu; artık Genel Admin için çalışır. Düzenleme uçları ve kırtasiye yazma uçları yenidir. Panelde aynı işlemler `/categories` ve `/stores` sayfalarındadır (13. bölüm).

### 3.2 Kategori Ekle
- **Metot:** `POST`
- **Endpoint:** `/api/v1/categories`
- **Yetki:** Yalnızca `admin`.
- **Request Body (JSON):** `{ "name": "Sanat Malzemeleri" }`
- **Kurallar:** `name` zorunlu, en fazla 100 karakter, baştaki/sondaki boşluk kırpılır. Aynı ad (Türkçe kurallarla büyük/küçük harf farkı gözetilmez: `Işık` = `ışık`, `İnce` = `ince`) başka kategoride varsa `409` (`errors.name`). Ad boşsa artık `Yeni Kategori` gibi bir ad uydurulmaz, `422` döner.

### 3.3 Kategori Güncelle
- **Metot:** `PUT`
- **Endpoint:** `/api/v1/categories/{id}`
- **Yetki:** Yalnızca `admin`.
- **Request Body (JSON):** `{ "name": "Sanat & Hobi" }` (3.2'deki kurallar; kategorinin kendi adı çakışma sayılmaz)

### 3.4 Kategori Sil
- **Metot:** `DELETE`
- **Endpoint:** `/api/v1/categories/{id}`
- **Yetki:** Yalnızca `admin` (KAdmin ve öğrenci `403`, oturumsuz `401`).
- **Yanıt:** `200`, `data: { "id": 7 }`. Kategoride ürün varsa `409` ("Bu kategoride ürün var. Önce ürünleri başka bir kategoriye taşıyın."); kontrolü veritabanındaki yabancı anahtar (`urun.kategori_id`) yapar. Kategori yoksa `404`, kimlik sayı değilse `400`.
- **Web:** `POST /categories/delete` (panel formu, `id` alanı, CSRF zorunlu); sonuç sayfada mesajla gösterilir.

---

## 🛒 4. Hızlı Satış (POS): kaldırıldı

POS ve satış uç noktaları (`/api/v1/pos/...`) temizlik planının 4. aşamasında kaldırıldı; ayrıntı 13. bölümde. Öğrenci siparişleri 10. bölümde, iade talebi 10.5'te.

---

## 👥 5. Üyeler API'si

Üyeler, sisteme kayıtlı öğrencilerdir (Supabase `kullanici` tablosu). Bu uç noktalar salt okunurdur ve yalnızca Genel Admin kullanabilir. Üyeler kendileri kayıt olur (bkz. 7.2).

### 5.1 Üyeleri Listele & Ara
- **Metot:** `GET`
- **Endpoint:** `/api/v1/customers` (Filtre: `?q=ahmet` veya `?search=ahmet`; ad, soyad, e-posta, telefon ve üniversite adında arar)
- **Web (2026-12-17):** Genel Admin'in `GET /customers` sayfası artık yalnızca öğrencileri değil, bütün hesapları (öğrenci, kırtasiye yöneticisi, Genel Admin) rolleriyle listeler; `?role=uye|kadmin|admin` ve `?search=` ile filtrelenir. Bu API uç noktası değişmedi, yalnızca öğrencileri döner.

**Başarılı Yanıt Örneği (`200 OK`):**
```json
{
  "success": true,
  "message": "Üyeler listelendi",
  "data": [
    {
      "id": "3f1c…",
      "first_name": "Ali",
      "last_name": "Kaya",
      "university_id": 1,
      "university_name": "İstanbul Teknik Üniversitesi",
      "email": "ali.kaya@itu.edu.tr",
      "phone": "0532 111 22 33",
      "city": "İstanbul",
      "district": "Sarıyer",
      "neighborhood": null,
      "street": null,
      "zip_code": null
    }
  ]
}
```
Veritabanında boş olan alanlar `null` döner.

### 5.2 Üye Detayı
- **Metot:** `GET`
- **Endpoint:** `/api/v1/customers/{id}` (`id`: üyenin `kullanici_id` değeri; pozitif tam sayı veya UUID olmalıdır, aksi hâlde `400` döner)
- Liste uç noktasında `?q=` (veya `?search=`) en fazla 100 karakter olabilir; daha uzunsa `400` döner.

---

## 📊 6. Raporlar API'si

- **Günlük sipariş raporu:** `GET /api/v1/reports/daily-z-report?date=2026-11-18` → `{"date": "2026-11-18", "total_orders_count": 2, "total_revenue": 1050.0}`. İptal edilen siparişler sayılmaz. Gün Europe/Istanbul saatiyle 00:00'dan ertesi 00:00'a kadardır. Tarih `YYYY-AA-GG` değilse veya takvimde yoksa (ör. `2026-02-30`) `422`.
- **En Çok Satan Ürünler:** `GET /api/v1/reports/top-selling?limit=10` (iptal edilen siparişler hariç; adı bulunamayan ürünün `product_name` değeri `null`)
- **Tahmini Stok Satış Değeri:** `GET /api/v1/reports/inventory-valuation` (`estimated_retail_value`: her stok satırının miktarı × o kırtasiyedeki fiyatı)
- **Kırtasiye seçimi:** Üç rapor da `?store_id=` alır (2.1'deki kural). **Davranış değişikliği (2026-12-12):** Kırtasiye Yöneticisi önceden yalnızca ilk atandığı kırtasiyenin raporunu alabiliyordu; artık atandığı her kırtasiyeyi seçebilir, atanmadığı kırtasiye `403`. Genel Admin `store_id` vermezse rapor önceki gibi tüm kırtasiyeleri kapsar.

---

## 🔐 7. Kimlik Doğrulama & Kullanıcı API'si (`/auth`)

API istemcileri bu uç üzerinden giriş yapar ve bir `Bearer` token alır. Bu uç PHP oturumu (çerez) açmaz; tarayıcıdan giriş `POST /login` formuyla yapılır. Korumalı uç noktalara istek atarken bu token `Authorization: Bearer <token>` başlığıyla iletilmelidir.

- **Token nedir:** Supabase Auth'un verdiği oturum token'ıdır (JWT). Sunucu token saklamaz; her istekte token Supabase Auth'a sorulur (istek başına bir kez). Biçimi bozuk veya süresi dolmuş token Supabase'e sorulmadan reddedilir.
- **Süre:** Token **1 saat** geçerlidir (`expires_in`, `expires_at`). Süre dolunca `POST /api/v1/auth/refresh` ile yenilenir.
- **Giriş yalnızca e-posta ve şifreyle** yapılır; kullanıcı adıyla giriş desteklenmez (`username` alanı yok sayılır).
- **Yanıt kodları (Bearer token ile gelen korumalı istekler):** `401` token geçersiz, süresi dolmuş veya çıkışla kapatılmış; yenileyin ya da yeniden giriş yapın. `502` Supabase Auth'a ulaşılamadı; token'ın geçerliliği bilinmiyor, **token'ı silmeyin**, biraz sonra tekrar deneyin. Bu kodlar okuma ve yazma isteklerinde aynıdır; yazma isteğinde CSRF'in `403`'ü yerine bunlar döner.
- **Eski token'lar:** 5. aşamadan önce verilen `cs_...` biçimindeki token'ların hiçbiri artık geçerli değildir (`401`). İstemciler yeniden giriş yapmalıdır.

### 7.1 Giriş Yap (Login)
- **Metot:** `POST`
- **Endpoint:** `/api/v1/auth/login`
- **CSRF:** Muaf.
- **Request Body:**
```json
{
  "email": "ogrenci@ornek.edu.tr",
  "password": "GucluBirSifre!"
}
```

**Başarılı Yanıt Örneği (`200 OK`):**
```json
{
  "success": true,
  "message": "Giriş başarılı",
  "data": {
    "token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "token_type": "Bearer",
    "expires_in": 3600,
    "expires_at": "2026-12-11T11:45:52+03:00",
    "refresh_token": "v1.MbUx...",
    "user": {
      "id": "5c0b8d1e-2f4a-4a8e-9c1d-1b2c3d4e5f60",
      "username": "ogrenci",
      "email": "ogrenci@ornek.edu.tr",
      "first_name": "Ali",
      "last_name": "Kaya",
      "phone": "05321112233",
      "title": "Üye (Öğrenci)",
      "role_id": 3,
      "role_slug": "uye",
      "role_name": "Üye (Öğrenci / Müşteri)",
      "store_ids": []
    }
  }
}
```
- **Yanıt değişikliği (5. aşama):** `token` artık Supabase oturum token'ıdır (önceden 30 gün geçerli `cs_...`). `expires_at` ISO 8601 biçimindedir (önceden `2026-12-23 19:58:25`). Yeni alanlar: `expires_in` (saniye) ve `refresh_token`.
- **Yanıt değişikliği (2026-12-11):** `user.kirtasiye_id` ve `user.kirtasiye_ids` alanlarının adı `store_id` ve `store_ids` oldu.
- **Yanıt değişikliği (2026-12-12):** `user.store_id` kaldırıldı; `store_ids[0]`'ı tekrar ediyordu. Kırtasiye atamaları yalnızca `store_ids` dizisindedir (üyede boş dizi).
- **401:** E-posta veya şifre yanlış. **422:** E-posta veya şifre boş. **502:** Supabase Auth'a ulaşılamadı.
- **429 (giriş denemesi sınırı, 2026-12-13):** Aynı e-posta ve aynı IP'den son 15 dakikada 5 giriş denemesi yapıldıysa 6. deneme, şifre Supabase'e gönderilmeden reddedilir. Deneme şifre denetlenmeden önce kaydedilir; aynı anda gönderilen istekler sınırı aşamaz. Supabase'in şifreyi hiç denetlemediği deneme (bağlantı hatası, zaman aşımı, Supabase'in kendi `429` sınırı veya 5xx; yanıt `502`) sayılmaz. `Retry-After` başlığı ve `errors.retry_after` kaç saniye sonra yeniden denenebileceğini söyler. Başarılı giriş sayacı sıfırlar. Web girişi (`POST /login`) aynı sınırı kullanır ve "Çok fazla hatalı giriş denemesi" mesajıyla giriş sayfasına döner. Cloudflare arkasında (`TRUST_PROXY=true`, Render) IP, Cloudflare'in her istekte kendisi yazdığı `CF-Connecting-IP` başlığından okunur; `X-Forwarded-For` ve `True-Client-IP` istemci tarafından yazılabildiği için kullanılmaz.
- **422 (2026-12-13'ten beri):** E-posta biçimi bozuksa (`errors.email`: "Geçerli bir e-posta adresi girin."). Önceden `401` dönüyordu. Bu istek sayılmaz.

### 7.1a Token Yenile (Refresh)
- **Metot:** `POST`
- **Endpoint:** `/api/v1/auth/refresh`
- **CSRF:** Muaf (Bearer token gerekmez).
- **Request Body:**
```json
{ "refresh_token": "v1.MbUx..." }
```
- **200:** Girişle aynı biçimde yeni `token` ve yeni `refresh_token` döner. Her yenilemede dönen yeni `refresh_token`'ı saklayın; Supabase yenileme token'larını tek kullanımlık sayar (rotation). Gerçek Supabase'de aynı yenileme token'ı hemen ikinci kez denendiğinde kabul edildi (Supabase'in kısa tekrar kullanım aralığı); istemci buna güvenmemeli.
- **Eski token:** Yenileme, aynı oturumun önceki token'ını kapatmaz; o token kendi süresi dolana kadar geçerli kalır (gerçek Supabase'de doğrulandı).
- **401:** Yenileme token'ı geçersiz, kullanılmış veya oturum çıkışla kapatılmış. **422:** `refresh_token` boş. **502:** Supabase Auth'a ulaşılamadı.

### 7.2 Öğrenci / Müşteri Kaydı (Register)
- **Metot:** `POST`
- **Endpoint:** `/api/v1/auth/register`
- **Header:** `X-CSRF-Token: <kayıt sayfasındaki belirteç>` (yoksa veya yanlışsa `403`)
- **Request Body:**
```json
{
  "first_name": "Ali",
  "last_name": "Kaya",
  "email": "ali.kaya@itu.edu.tr",
  "password": "GucluSifre123",
  "password_confirmation": "GucluSifre123",
  "phone": "0544 123 45 67",
  "university_id": 3,
  "city": "Sivas",
  "district": "Merkez",
  "neighborhood": "Kampüs Mahallesi",
  "street": "Cumhuriyet Üniversitesi Yerleşkesi",
  "zipcode": "58140",
  "privacy_consent": true
}
```
- **Kurallar:** Tüm alanlar zorunludur. `privacy_consent` aydınlatma metninin (`GET /kvkk`) okunduğunun onayıdır; `true`, `1`, `"1"`, `"on"` veya `"true"` olmalıdır, değilse `422` ve `errors.privacy_consent` döner (2026-12-13; onay veritabanına yazılmaz). Parola 8–72 karakter, en az bir harf ve bir rakam. Telefon `05XX XXX XX XX` (boşluk ve `+90` kabul edilir, `05XXXXXXXXX` olarak saklanır). Posta kodu 5 hane. Üniversite listede olmalıdır.
- **201:** Hesap oluşturulur, oturum açılmaz.
```json
{ "success": true, "message": "Hesabınız oluşturuldu, giriş yapabilirsiniz.", "data": { "id": "<uuid>", "email": "ali.kaya@itu.edu.tr", "first_name": "Ali" } }
```
- **422:** Alan hataları `errors` içinde alan adına göre döner.
```json
{ "success": false, "message": "2 alanı düzeltmeniz gerekiyor.", "errors": { "email": "Geçerli bir e-posta adresi girin.", "zipcode": "Posta kodu 5 haneli olmalıdır." } }
```
- **409:** E-posta veya telefon başka bir hesapta kayıtlı (`errors.email` ya da `errors.phone`).

### 7.3 Aktif Kullanıcı Profilini Getir (Me)
- **Metot:** `GET`
- **Endpoint:** `/api/v1/auth/me`
- **Header:** `Authorization: Bearer <token>`
- **200:** Token sahibinin profili. **401:** Token yok, geçersiz, süresi dolmuş veya çıkışla kapatılmış (oturum çereziyle çağrılırsa oturumdaki kullanıcı döner). **502:** Supabase Auth'a ulaşılamadı.
- **Davranış değişikliği (019, 2026-12-18):** Posta kodu il ve ilçeyi belirler; veritabanında ayrı `posta_kodu` tablosundadır (3NF). Aynı `zipcode` daha önce başka bir `city`/`district` ile kaydedildiyse (büyük-küçük harf ve Türkçe karakter farkı sayılmaz) kayıt `422` döner ve `errors.zipcode` "Bu posta kodu girdiğiniz il ve ilçeyle eşleşmiyor." olur; Auth hesabı açılmaz. İstek ve yanıt biçimi değişmedi.
- **Yanıt değişikliği (2026-12-11):** Profil anahtarları İngilizcedir: `kirtasiye_id` → `store_id`, `kirtasiye_ids` → `store_ids`, `universite_id` → `university_id`, `il`/`ilce`/`mahalle`/`sokak`/`zipcode` → `city`/`district`/`neighborhood`/`street`/`zip_code`. Veritabanında karşılığı olmayan `status` (her zaman `active`) kaldırıldı; boş telefon ve adres alanları `null` döner.
- **Yanıt değişikliği (2026-12-12):** `store_id` kaldırıldı (yalnızca `store_ids`); üye profilinde `store_ids` boş dizidir.

### 7.4 Çıkış Yap (Logout)
- **Metot:** `POST`
- **Endpoint:** `/api/v1/auth/logout`
- **Header:** `Authorization: Bearer <token>`
- Supabase Auth'taki **yalnızca bu oturum** kapatılır (`scope=local`); kullanıcının başka cihazlardaki oturumları açık kalır.
- **Çıkıştan sonra token hemen geçersizdir.** Bu, gerçek Supabase'e karşı `tests/supabase_auth_check.php` ile doğrulandı: çıkış yapılan token ve aynı oturumun yenilemeden önceki token'ı Supabase Auth'tan `403` alır (*"Session from session_id claim in JWT does not exist"*), API'de `401` döner; oturumun yenileme token'ı da reddedilir. Token'ın kendi süresi (`exp`) henüz dolmamış olsa bile durum budur.
- Süresi dolmuş veya kapatılmış bir token ile `logout` çağrısı CSRF muafiyeti sağlamadığı için `403` döner; token zaten kullanılamaz, istemci kendi kaydını silebilir.
- **502:** Supabase Auth'a ulaşılamadı (Supabase oturumu kapatılamadı; varsa PHP oturumu yine de kapatılır).

---

## 🎓 8. Üniversiteler & Kampüsler API'si (`/universities`)

Öğrenciler uygulamaya girdiğinde kendi üniversitelerini ve kampüslerini seçer.

### 8.1 Üniversiteleri Listele
- **Metot:** `GET`
- **Endpoint:** `/api/v1/universities`
- **Oturum yoksa:** Kayıt formu için herkese açık liste; yalnızca `id`, `name`, `city` döner, ada göre sıralıdır.
- **Oturum varsa:** Genel Admin tüm üniversiteleri, öğrenci kendi üniversitesini, Kırtasiye Yöneticisi atandığı kırtasiyelerin üniversitelerini görür. Görmediği üniversitenin detayı ve mağaza listesi (8.2, 8.3) `404` döner. **Davranış değişikliği (2026-12-12):** Kırtasiye Yöneticisi önceden yalnızca ilk atandığı kırtasiyenin üniversitesini görüyordu.

### 8.2 Üniversite Detayı
- **Metot:** `GET`
- **Endpoint:** `/api/v1/universities/{id}`
- **Alanlar:** `id`, `name`, `city`, `address`, `phone` (adres ve telefon bilinmiyorsa `null`). **Yanıt değişikliği (2026-12-11):** Supabase'de karşılığı olmayan `code` (addan türetiliyordu) ve `is_active` (her zaman `1`) kaldırıldı; `?all` parametresinin etkisi yoktu, kalktı. Türkçe tekrarlar (`universite_id`, `ad`, `il`, `adres`, `telefon`) 7. aşamada kaldırıldı.

### 8.3 Üniversiteye Ait Mağazaları Listele
- **Metot:** `GET`
- **Endpoint:** `/api/v1/universities/{id}/stores`
- **Davranış değişikliği (2026-12-12):** Kırtasiye Yöneticisi bu listede yalnızca atandığı kırtasiyeleri görür (`/api/v1/stores` ile aynı kural); önceden üniversitedeki bütün kırtasiyeler dönüyordu.

### 8.4 Üniversite Ekle
- **Metot:** `POST`
- **Endpoint:** `/api/v1/universities`
- **Yetki:** Yalnızca `admin` (yazma kuralları 3. bölümdeki nottadır).
- **Request Body (JSON):**
```json
{ "name": "Ege Üniversitesi", "city": "İzmir", "address": "Bornova", "phone": "0232 311 10 10" }
```
- **Kurallar:** `name` (en fazla 150) ve `city` (en fazla 60) zorunlu; `address` (255) ve `phone` (30) isteğe bağlı, boşsa `null`.

### 8.5 Üniversite Güncelle
- **Metot:** `PUT`
- **Endpoint:** `/api/v1/universities/{id}`
- **Yetki:** Yalnızca `admin`. Gövde ve kurallar 8.4 ile aynı.

### 8.6 Üniversite Sil
- **Metot:** `DELETE`
- **Endpoint:** `/api/v1/universities/{id}`
- **Yetki:** Yalnızca `admin` (KAdmin ve öğrenci `403`, oturumsuz `401`).
- **Yanıt:** `200`, `data: { "id": 5 }`. Üniversiteye bağlı kırtasiye (`kirtasiye.universite_id`) veya öğrenci (`kullanici.universite_id`) varsa `409`; yoksa `404`, kimlik sayı değilse `400`.
- **Web:** `POST /universities/delete` (panel formu, `id` alanı, CSRF zorunlu).

---

## 🏪 9. Kampüs Mağazaları API'si (`/stores`)

Kampüs içinde yer alan kırtasiye mağazalarını listeler.

### 9.1 Mağazaları Listele
- **Metot:** `GET`
- **Endpoint:** `/api/v1/stores`
- **Query Parametreleri:** `?university_id=1`
- **Kim neyi görür:** Genel Admin tüm kırtasiyeleri, Kırtasiye Yöneticisi atandığı kırtasiyeleri, öğrenci kendi üniversitesindekileri; `university_id` bu listeyi ayrıca süzer. Görmediği kırtasiyenin detayı ve ürünleri (9.2, 9.3) `404` döner. **Davranış değişikliği (2026-12-12):** Kırtasiye Yöneticisi önceden yalnızca ilk atandığı kırtasiyeyi görüyordu ve `university_id` onun için yok sayılıyordu.

### 9.2 Mağaza Detayı
- **Metot:** `GET`
- **Endpoint:** `/api/v1/stores/{id}`
- **Alanlar:** `id`, `university_id`, `university_name`, `name`, `address`, `phone`, `tax_number`, `opens_at`, `closes_at` (Supabase'deki `calisma_saatleri` "08:30 - 19:00" metninden ayrılır). Bilinmeyen alan `null` döner. **Yanıt değişikliği (2026-12-11):** `is_active` (her zaman `1`) kaldırıldı; çalışma saati boşken uydurulan `08:30`/`19:00`, üniversite adı bulunamazken `Üniversite #id` ve `Bağımsız Şube` yerine `null` döner. Türkçe tekrarlar (`kirtasiye_id`, `universite_id`, `ad`, `adres`, `telefon`, `vergi_no`) ve `calisma_saatleri` 7. aşamada kaldırıldı. **Yanıt değişikliği (2026-12-12):** `opens_at` ve `closes_at` her zaman `SS:DD` biçimindedir; Supabase'de kısa yazılmış saatler çevrilir ("9-18" → `09:00`, `18:00`; önceden `9`, `18` dönüyordu). Tanınmayan metin olduğu gibi döner.

### 9.3 Mağazadaki Ürünleri Listele (Vitrin / Arama)
- **Metot:** `GET`
- **Endpoint:** `/api/v1/stores/{id}/products`
- **Query Parametreleri:** `?search=defter`, `?category_id=1`, `?page=1`, `?per_page=20` (en fazla 100)
- **Yanıt değişikliği (2026-12-11):** `page` ve `per_page` önceden yok sayılıyordu ve tüm ürünler dönüyordu; artık sayfa başına varsayılan 20 ürün döner. `store.slug` alanı kırtasiyede hiç yoktu (her zaman `null`), kaldırıldı.

### 9.4 Kırtasiye Ekle
- **Metot:** `POST`
- **Endpoint:** `/api/v1/stores`
- **Yetki:** Yalnızca `admin` (yazma kuralları 3. bölümdeki nottadır). KAdmin atandığı kırtasiyeyi de düzenleyemez.
- **Request Body (JSON):**
```json
{
  "university_id": 3,
  "name": "Boğaziçi Kuzey Kırtasiye",
  "address": "Kuzey Kampüs",
  "phone": "0212 359 00 00",
  "tax_number": "5554443332",
  "opens_at": "09:00",
  "closes_at": "17:30"
}
```
- **Kurallar:** `university_id` (var olan bir üniversite, yoksa `422` `errors.university_id`) ve `name` (en fazla 150) zorunlu. `opens_at` / `closes_at` `SS:DD` biçiminde (`08:30`); Supabase'de `calisma_saatleri` kolonuna "09:00 - 17:30" olarak yazılır. `tax_number` (en fazla 20) başka bir kırtasiyede kayıtlıysa `409` (`errors.tax_number`). Boş isteğe bağlı alanlar `null`.

### 9.5 Kırtasiye Güncelle
- **Metot:** `PUT`
- **Endpoint:** `/api/v1/stores/{id}`
- **Yetki:** Yalnızca `admin`. Gövde ve kurallar 9.4 ile aynı; kırtasiyenin kendi vergi numarası çakışma sayılmaz.

### 9.6 Kırtasiye Sil
- **Metot:** `DELETE`
- **Endpoint:** `/api/v1/stores/{id}`
- **Yetki:** Yalnızca `admin` (KAdmin ve öğrenci `403`, oturumsuz `401`).
- **Yanıt:** `200`, `data: { "id": 4 }`. Kırtasiyenin stok satırı (`stok`), siparişi (`siparis`) veya yöneticisi (`kadmin`) varsa `409`: sipariş geçmişi korunur. Yoksa `404`, kimlik sayı değilse `400`.
- **Web:** `POST /stores/delete` (panel formu, `id` alanı, CSRF zorunlu).

---

## 📦 10. Öğrenci Siparişleri: Gel-Al ve Kargo (`/orders`)

Öğrenci sipariş verirken teslimat türünü seçer (K2):
- **Gel-Al (`pickup`):** Ücretsiz. Sipariş kırtasiyeden **teslim koduyla** (`CS-0012-7K3P-M4QX`) teslim alınır. Kodun başı sipariş kimliği, sonundaki 8 karakter sunucunun `APP_KEY` anahtarıyla alınmış imzadır (`App\Services\PickupCode`); kod veritabanında tutulmaz, sipariş numarasından tahmin edilemez. Kodu yalnızca siparişin sahibi öğrenci görür (10.2).
- **Kargo (`shipping`):** Kargo ücreti **49,90 TL**; ara toplam **500 TL ve üstündeyse ücretsiz**. Ücret yalnızca sunucuda belirlenir (`App\Enums\DeliveryType`). Kargolu siparişin Gel-Al kodu yoktur (`pickup_code: null`).

Birim fiyat ve stok her zaman sunucuda `stok` tablosundan (kırtasiye × ürün) okunur. İstekte gelen `unit_price`, `line_total`, `discount_amount`, `final_amount` gibi alanlar **yok sayılır**. Supabase'de sipariş, kalemler, stok düşme, kargo kaydı ve ödeme `campusstock_create_student_order` RPC'sinde (008) tek işlemde yazılır; RPC fiyatı kilit altında yeniden okur ve fiyat bu arada değiştiyse siparişi reddeder (`409`).

### 10.1 Yeni Sipariş Oluştur
- **Metot:** `POST`
- **Endpoint:** `/api/v1/orders`
- **Yetki:** Yalnızca `uye`. `Authorization: Bearer <token>` (yoksa oturum + `X-CSRF-Token`). Kırtasiye öğrencinin üniversitesinde ve aktif olmalı, yoksa `403`.
- **Request Body:**
```json
{
  "store_id": 1,
  "delivery_type": "shipping",
  "items": [
    { "product_id": 1, "quantity": 2 },
    { "product_id": 5, "quantity": 1 }
  ]
}
```
- `delivery_type`: `pickup` (alan yoksa varsayılan) veya `shipping`. Başka bir değer (metin olmayan değerler dahil) `422`.
- API'de ödeme teslimde yapılır: Gel-Al'da kırtasiyede (`Gel-Al (Teslimde)`), kargoda kapıda (`Kapıda Ödeme`). `payment_method` alanı yok sayılır. Demo kart yalnızca `/shop` formunda vardır.
- Aynı ürün birden fazla kez gelirse adetleri tek kalemde toplanır. Miktar pozitif tam sayı olmalı.
- **Hatalar:** `422` geçersiz kalem, bilinmeyen ürün, yetersiz stok; `409` fiyat sipariş sırasında değişti; `500` beklenmeyen hata (teknik ayrıntı dönmez, sunucu logunda).

**Başarılı Yanıt Örneği (`201 Created`):**
```json
{
  "success": true,
  "message": "Siparişiniz alındı. Kargoyla gönderilecek; ödeme kapıda yapılacak.",
  "data": {
    "id": 12,
    "order_no": "SIP-00012",
    "pickup_code": null,
    "delivery_type": "shipping",
    "shipping_fee": 49.9,
    "student_id": "2f6c…",
    "store_id": 1,
    "store_name": "Merkez Kırtasiye",
    "total_amount": 115.0,
    "discount_amount": 0.0,
    "final_amount": 164.9,
    "payment_status": "Bekliyor",
    "payment_method": "Kapıda Ödeme",
    "order_status": "Hazırlanıyor",
    "items": [
      { "product_id": 1, "product_name": "Tükenmez Kalem", "quantity": 2, "unit_price": 25.0, "line_total": 50.0 }
    ]
  }
}
```
- `total_amount` kalemlerin toplamıdır, `final_amount` = `total_amount` + `shipping_fee`. Gel-Al'da `shipping_fee` `0`. Kargo ücreti bilinmeyen (eski) bir kargo kaydında `null`.
- Sipariş listesi ve detayı (`GET /api/v1/orders`, `GET /api/v1/orders/{id}`) da aynı `delivery_type` ve `shipping_fee` alanlarını döner. `pickup_code` yalnızca öğrencinin kendi siparişinde döner; KAdmin ve Genel Admin yanıtında bu alan yoktur.
- **Yanıt değişikliği (2026-12-13):** Sipariş listesi ve detayına `shipping_address` eklendi. Kargolu siparişte `{ "street", "neighborhood", "district", "city", "zip_code" }` nesnesidir (bilinmeyen parça `null`); Gel-Al siparişinde `null`. Şemada siparişe özel adres olmadığından öğrencinin profilindeki **güncel** adres döner (sipariş anındaki adresin kopyası değildir). Öğrencinin telefonu zaten `student_phone` alanındadır. Kırtasiye ve Genel Admin bu alanları yalnızca erişebildiği siparişlerde görür.
- **Yanıt değişikliği (2026-12-13):** `pickup_code` biçimi `CS-0012` yerine imzalı `CS-0012-7K3P-M4QX` oldu (ortadaki tire yazılmasa da kabul edilir); eski kodlar geçersizdir. Yönetici yanıtlarından `pickup_code` kaldırıldı.
- **Yanıt değişikliği (2026-12-11):** Kalemlerde ürün kimliğini tekrar eden `id` alanı kaldırıldı; ürün kimliği yalnızca `product_id`'dedir.
- **Yanıt değişikliği (2026-12-11):** Bilinmeyen alan uydurulmaz, `null` döner: ödeme kaydı yoksa `payment_method`/`payment_status` (önceden "Nakit"/"Bekliyor"), öğrencisi bulunamayan siparişte `student_id`, `student_full_name` (önceden "Misafir Kullanıcı"), `student_phone`, `student_email`; kırtasiye adı bulunamazsa `store_name` (önceden "Şube #id").
- **Yanıt değişikliği (2026-12-12):** Ürünü artık bulunamayan bir kalemde `product_name` `null` döner (önceden "Ürün #id").
### 10.2 Gel-Al Teslim Kodu
Öğrenci kasada teslim kodunu söyler; kırtasiye kodu girer, siparişi görür ve teslim eder. Gel-Al siparişi **yalnızca bu yolla** `Teslim edildi` olur; durum ucu (10.4) Gel-Al siparişinde `Teslim edildi` isteğini `422` ile reddeder.

Kod hiçbir uçta adreste (URL) taşınmaz; tarayıcı geçmişine ve sunucu loglarına düşmesin diye her zaman istek gövdesinde gelir.

**Kodla bul**
- **Metot:** `POST` (durum değiştirmez)
- **Endpoint:** `/api/v1/orders/pickup/lookup`
- **Request Body:** `{ "pickup_code": "CS-0012-7K3P-M4QX" }` (küçük harf ve baştaki/sondaki boşluk kabul). Bearer token yoksa `X-CSRF-Token` zorunlu.
- **Yetki:** yalnızca `kadmin`; yalnızca atandığı kırtasiyenin siparişini bulur. Genel Admin ve öğrenci `403` ("Teslim kodu yalnızca kırtasiye yöneticisi tarafından kullanılır."), oturumsuz `401`.
- **Değişiklik (2026-12-17):** Teslim kodu kasada kırtasiyenin işi olduğu için Genel Admin'e kapatıldı; önceden Genel Admin de kullanabiliyordu.
- **200:** sipariş (10.1'deki alanlar, kalemlerle). Siparişin durumu ne olursa olsun döner; teslim edilip edilmediği `order_status`'tan görülür.
- **404:** kod yanlış, imza tutmuyor, sipariş kargolu ya da başka kırtasiyenin. Hangisi olduğu söylenmez. **422:** `pickup_code` yok, metin değil ya da 30 karakterden uzun (`errors.pickup_code`).
- **Değişiklik (2026-12-13):** Önceki `GET /api/v1/orders/pickup/{code}` kaldırıldı (kod adreste taşınıyordu).

**Kodla teslim et**
- **Metot:** `POST`
- **Endpoint:** `/api/v1/orders/verify-pickup`
- **Yetki:** Bulma ile aynı. Bearer token yoksa `X-CSRF-Token` zorunlu.
- **Request Body:**
```json
{ "pickup_code": "CS-0012-7K3P-M4QX" }
```
- **200:** `data: {"id": 12, "order_no": "SIP-00012", "order_status": "Teslim edildi"}`. Teslimde ödenecek siparişin ödemesi aynı işlemde `Ödendi` olur (013).
- **422:** `pickup_code` yok veya boş (`errors.pickup_code`), ya da sipariş teslim edilebilecek durumda değil (zaten teslim edildi, iptal edildi). **404** ve **403** bulma ile aynı.
- **Web:** `GET /orders/pickup` (KAdmin panelinde "Teslim Kodu" sayfası, boş form; Genel Admin'in menüsünde yoktur, adresi açarsa uyarıyla Siparişler'e döner), `POST /orders/pickup/find` (`code` alanı; siparişi gösterir) ve `POST /orders/pickup` (`code` alanı; teslim eder). İkisinde de CSRF zorunlu. Teslim başarılıysa sayfa boş forma döner; hata olursa yönlendirme yapılmadan kodla yeniden çizilir.
- **Değişiklik (2026-12-13):** Bu uç önceden herkese `403` dönüyordu; artık çalışıyor.
### 10.3 Siparişleri Listele & Filtrele
- **Metot:** `GET`
- **Endpoint:** `/api/v1/orders` (Öğrenci yalnızca kendi siparişlerini, KAdmin yalnızca atandığı kırtasiyelerin siparişlerini, Genel Admin tümünü görür)
- **Query Parametreleri:** `?status=Hazırlanıyor`, `?store_id=1`, `?page=1`, `?per_page=30` (en fazla 100). `?search` desteklenmez.
- **Yanıt:** Sipariş satırında Türkçe tekrar `siparis_id` yok (7. aşamada kaldırıldı); kimlik `id`'dedir.
- **KAdmin:** Birden fazla kırtasiyeye atandıysa hepsinin siparişleri listelenir. Atanmadığı bir `store_id` isterse veya hiçbir kırtasiyeye atanmamışsa boş liste döner. `GET /api/v1/orders/{id}` atandığı her kırtasiyenin siparişini gösterir, diğerlerine `404` döner.

### 10.4 Sipariş Durumunu Güncelle
- **Metot:** `PUT` veya `POST`
- **Endpoint:** `/api/v1/orders/{id}/status`
- **Yetki:** `admin` veya `kadmin` (`order_management` yetkisi). KAdmin yalnızca atandığı kırtasiyenin siparişini, Genel Admin hepsini değiştirir. Öğrenci `403`; atanmadığı kırtasiyenin siparişi `404`. Panel (`/orders/detail` → `POST /orders/status`) aynı kuralları kullanır (`OrderStatusService`).
- Geçerli Bearer token yoksa (oturumla çağrılıyorsa) `X-CSRF-Token` başlığı zorunludur.
- **Request Body:** `{"status": "İptal edildi"}`. Kargoya verirken kargo bilgisi de gönderilir:
```json
{ "status": "Kargoya verildi", "carrier": "Yurtiçi Kargo", "tracking_no": "YK-1234567", "estimated_delivery": "2026-12-18" }
```
- `carrier`: `Yurtiçi Kargo`, `Aras Kargo`, `MNG Kargo`, `PTT Kargo`, `Sürat Kargo`, `Diğer` (`App\Enums\ShippingCarrier`). `tracking_no`: 5-30 karakter, harf, rakam, tire; büyük harfe çevrilir. `estimated_delivery`: isteğe bağlı, `YYYY-AA-GG`, bugünden (İstanbul) 60 gün sonrasına kadar.
- **200:** `{"id": 12, "order_status": "Kargoya verildi", "carrier": "Yurtiçi Kargo", "tracking_no": "YK-1234567", "estimated_delivery": "2026-12-18"}`; diğer durumlarda yalnızca `id` ve `order_status`. · **422** geçersiz durum, izin verilmeyen geçiş ya da hatalı kargo alanı (`errors.carrier`, `errors.tracking_no`, `errors.estimated_delivery`).
- Kargo bilgisi ve durum tek işlemde yazılır (`campusstock_ship_order`, 018); veritabanı da kargo bilgisi olmadan "Kargoya verildi"yi reddeder. Panel: sipariş detayındaki "Kargoya ver" formu (`POST /orders/ship`: `id`, `carrier`, `tracking_no`, `estimated_delivery`, CSRF zorunlu); durum listesinde "Kargoya verildi" yoktur.
- Sipariş satırında (10.1, 10.3) kargo alanları da döner: `carrier`, `tracking_no`, `estimated_delivery`, `shipment_status` (`kargo.kargo_durumu`). Gel-Al siparişinde ve girilmemişse `null`.
- **Değişiklik (2026-12-13):** `{"status": "Kargoya verildi"}` kargo alanları olmadan artık `422` döner. Kargolu sipariş artık yalnızca `Kargoya verildi` durumundan `Teslim edildi` olur; `Hazırlanıyor`'dan doğrudan teslim `422` ("Kargolu sipariş önce kargoya verilir, sonra teslim edilir."). Veritabanı da (018) aynı kuralı uygular.
- **Durumlar** (Supabase `siparis_durum_check`): `Beklemede`, `Onaylandı`, `Hazırlanıyor`, `Kargoya verildi`, `Teslim edildi`, `İptal edildi`. Yeni siparişler `Hazırlanıyor` ile başlar.
- **İzinli geçişler:** Beklemede → Onaylandı / İptal edildi; Onaylandı → Hazırlanıyor / İptal edildi; Hazırlanıyor → Kargoya verildi / Teslim edildi (yalnızca Gel-Al, teslim koduyla) / İptal edildi; Kargoya verildi → Teslim edildi. Teslim edildi ve İptal edildi son durumdur. İptalde stok geri eklenir. Gel-Al siparişi (kargo kaydı olmayan) `Kargoya verildi` yapılamaz (`422`); `Teslim edildi` de yalnızca teslim koduyla yapılır (10.2), bu uçtan `422`.
- **Aynı işlemde (012, 013):** kargolu siparişte `kargo.kargo_durumu` güncellenir (Kargoya verildi → `Kargoya verildi`, Teslim edildi → `Teslim edildi`, İptal edildi → `Teslim edilemedi`; kargo kaydı `Hazırlanıyor` ile başlar). Ödeme: Teslim edildi + `Bekliyor` → `Ödendi`; İptal edildi + `Ödendi` → `İade edildi`.

### 10.4b Mağaza formu (`POST /shop/checkout`, web)
`/shop` ve `/shop/products/{id}` sayfalarındaki sipariş formu öğrencinin sunucudaki sepetinin **tamamından** sipariş verir. Sepetteki her kırtasiye için ayrı sipariş oluşur ve ya hepsi oluşur ya hiçbiri (`POST /api/v1/cart/checkout` ile aynı kural, bkz. 10.6). Alanlar: `delivery_type` (`pickup` | `shipping`), `payment_method` (`pay_on_delivery` | `online_card_demo`; eski `cash_pickup` kodu kaldırıldı), demo kartta `demo_payment_confirmed=1`, `card_holder` (1-100 karakter) ve `card_last4` (4 rakam; tarayıcı kart numarasından yalnızca son 4 haneyi gönderir). İsteğe bağlı `return_product_id` alanı, hata olursa dönülecek ürün sayfasını belirtir. `store_id` alanı artık yoktur. Teslimde ödemede kart alanları yok sayılır. Tam kart numarası ve CVV sunucuya gönderilmez. Sipariş edilen ürünler sepetten aynı işlemde silinir. Eski tek kırtasiyeli form (`POST /shop/orders`) kaldırıldı ve artık 404 döner.

Ödeme kaydı (`odeme.odeme_yontemi`): Gel-Al + teslimde → `Gel-Al (Teslimde)`, kargo + teslimde → `Kapıda Ödeme`, demo kart → `Kart (Demo)` (durum `Ödendi`; `kart_sahibi` ve `kart_son4` dolu). Teslimde ödemede durum `Bekliyor`.

### 10.5 İade Talebi Oluştur (Öğrenci)
- **Metot:** `POST`
- **Endpoint:** `/api/v1/orders/{id}/returns`
- **Yetki:** Yalnızca `uye`. Geçerli Bearer token yoksa (oturumla çağrılıyorsa) `X-CSRF-Token` başlığı zorunludur, yoksa `403` (merkezi CSRF kontrolü).
- **Request Body:**
```json
{
  "product_id": 1,
  "reason": "Kalem ucu kırık geldi"
}
```
- **Kurallar:** Sipariş öğrencinin kendisine ait ve `Teslim edildi` durumunda olmalı; ürün siparişte bulunmalı; aynı ürün satırı için daha önce talep açılmamış olmalı (reddedilmiş olsa bile). İade satırın tamamını kapsar; tutar sunucuda `adet × birim fiyat` olarak hesaplanır. Neden 1–500 karakter.
- **201:** `{"id": 7, "order_id": 12, "product_id": 1, "status": "Talep edildi"}`
- **404:** Sipariş öğrenciye ait değil veya yok; ürün siparişte yok.
- **422:** Sipariş teslim edilmemiş, talep zaten var, neden geçersiz veya alan hataları (`errors`).
- İade durumları (Supabase `iade_durumu_check`): `Talep edildi`, `Onaylandı`, `Reddedildi`, `Tamamlandı`. Onay/ret panelden (`POST /returns/status`) yapılır; onayda ürünler stoğa geri eklenir.

### 10.6 Sepet (`/cart`)
Öğrencinin sunucuda tutulan tek sepeti. Sepet kırtasiyeye göre gruplanır ve her grup ayrı sipariş olur. Aynı ürün iki farklı kırtasiyeden sepette bulunabilir; bu yüzden kalem işlemleri `store_id` alır. `/shop` ve `/shop/products/{id}` sayfaları sepeti bu uçlarla sayfa yenilenmeden değiştirir (kartlardaki ve satıcı satırlarındaki **Sepete ekle** ve **− adet +** düğmeleri, sepet şeridi). JS çalışmazsa aynı formlar `POST /shop/cart/add|update|remove` web rotalarına gider.

- **Yetki:** Yalnızca `uye`. Oturumsuz `401`; KAdmin ve Genel Admin `403`. Üniversitesi seçilmemiş öğrenci `422`. Geçerli Bearer token yoksa (oturumla çağrılıyorsa) `X-CSRF-Token` başlığı zorunludur.
- Kırtasiye öğrencinin üniversitesinde değilse `403`. Fiyat ve stok her yanıtta `stok` tablosundan okunur. Başka üniversitedeki bir kırtasiyeden kalan sepet satırı (öğrenci üniversitesini değiştirdiyse) yanıtta yer almaz ve siparişe girmez.

| Metot | Endpoint | Gövde / sorgu | Başarı |
|---|---|---|---|
| `GET` | `/api/v1/cart` | — | `200` |
| `POST` | `/api/v1/cart/items` | `{"store_id": 1, "product_id": 5, "quantity": 1}` (ürün o kırtasiyeden sepette varsa adet artar) | `201` |
| `PUT` | `/api/v1/cart/items/{productId}` | `{"store_id": 1, "quantity": 3}` (`0` ürünü çıkarır) | `200` |
| `DELETE` | `/api/v1/cart/items/{productId}?store_id=1` | — | `200` |
| `POST` | `/api/v1/cart/checkout` | `{"delivery_type": "pickup", "payment_method": "pay_on_delivery"}` | `201` |

Sepet uçlarının her başarılı yanıtı sepetin son hâlini döner:
```json
{
  "success": true,
  "message": "Ürün sepete eklendi.",
  "data": {
    "groups": [
      {
        "store_id": 1,
        "store_name": "Merkez Kırtasiye",
        "items": [
          {"product_id": 5, "store_id": 1, "name": "Kurşun Kalem", "image_url": "", "unit_price": 12.5, "quantity": 2, "line_total": 25.0, "stock": 40, "available": true}
        ],
        "quantity": 2,
        "total": 25.0
      },
      {
        "store_id": 2,
        "store_name": "Kuzey Kırtasiye",
        "items": [
          {"product_id": 8, "store_id": 2, "name": "Klasör", "image_url": "", "unit_price": 40.0, "quantity": 1, "line_total": 40.0, "stock": 12, "available": true}
        ],
        "quantity": 1,
        "total": 40.0
      }
    ],
    "quantity": 3,
    "total": 65.0,
    "can_checkout": true,
    "delivery_options": [
      {"type": "pickup", "label": "Gel-Al", "fee": 0, "total": 65.0},
      {"type": "shipping", "label": "Kargo", "fee": 99.8, "total": 164.8}
    ]
  }
}
```
- `groups`: kırtasiye kimliğine göre artan sırada. Her grup sipariş anında ayrı bir sipariş olur.
- `delivery_options[].fee`: kargo ücreti her grubun kendi ara toplamıyla hesaplanır ve toplanır. Örnekteki iki grubun ikisi de ücretsiz kargo eşiğinin altında olduğu için ücret iki kez alınır. Tutarları sunucu hesaplar.
- `can_checkout`: sepet boş değil ve her gruptaki her kalem satışta ve stokta yeterli. Sipariş anında sunucu yeniden denetler.
- **400:** Yoldaki ürün kimliği geçersiz.
- **422:** Alan hataları (`errors`: `store_id`, `product_id`, `quantity`), stoğu aşan adet ("Yetersiz stok: … en fazla N adet eklenebilir.") veya satışta olmayan ürün. Hata durumunda sepete hiçbir şey yazılmaz.

#### Sepetten sipariş (`POST /api/v1/cart/checkout`)
Sepetin tamamından, her kırtasiye için ayrı sipariş oluşturur. Bütün siparişler tek veritabanı işleminde yazılır (`campusstock_create_student_orders`, 017): biri reddedilirse (fiyat değişti, stok yetmedi) hiçbir sipariş, stok hareketi, ödeme veya kargo kaydı yazılmaz ve sepet değişmez. Teslimat türü, ödeme yöntemi ve demo kart bilgisi bütün siparişlerde aynıdır.

- **Gövde:** `delivery_type` (`pickup` | `shipping`), `payment_method` (`pay_on_delivery` | `online_card_demo`), demo kartta `card_holder` (1-100 karakter) ve `card_last4` (4 rakam). Tam kart numarası ve CVV gönderilmez.
- **201:**
```json
{
  "success": true,
  "message": "Her kırtasiye için ayrı sipariş oluşturuldu.",
  "data": {
    "orders": [
      {"id": 41, "order_no": "SIP-00041", "store_id": 1, "store_name": "Merkez Kırtasiye", "final_amount": 25.0, "pickup_code": "CS-0041-7K3P-M4QX"},
      {"id": 42, "order_no": "SIP-00042", "store_id": 2, "store_name": "Kuzey Kırtasiye", "final_amount": 40.0, "pickup_code": "CS-0042-H8ZD-2WQR"}
    ]
  }
}
```
- **403:** Öğrenci değil, ya da sepette üniversite dışı bir kırtasiye var (veritabanı da denetler: `CS_STORE_OUTSIDE_UNIVERSITY`).
- **409:** Sepetteki bir ürünün fiyatı sipariş anında değişmiş. Hiçbir sipariş oluşmaz.
- **422:** Sepet boş, stok yetersiz, geçersiz teslimat türü veya ödeme yöntemi, kart bilgisi hatalı.

### 10.6b Ürünü satan kırtasiyeler (`GET /api/v1/products/{id}/stores`)
Öğrencinin üniversitesinde ürünü **stokta** tutan kırtasiyeler: fiyata göre artan, fiyat eşitse stoğu çok olan önce, o da eşitse kırtasiye adına göre. Stoğu 0 olan kırtasiye listelenmez. Fiyat ve stok yalnızca `stok` tablosundan okunur. Mağazadaki ürün kartının "en düşük fiyatı" bu listenin ilk satırıdır.

- **Yetki:** Yalnızca `uye`. Oturumsuz `401`; KAdmin ve Genel Admin `403`. Üniversitesi seçilmemiş öğrenci `422`.
- **200:**
```json
{
  "success": true,
  "message": "Ürünü satan kırtasiyeler getirildi.",
  "data": {
    "product": {"id": 1, "name": "Kurşun Kalem", "description": "HB", "category_name": "Kalem & Yazı Gereçleri", "image_url": ""},
    "stores": [
      {"store_id": 2, "store_name": "Kuzey Kırtasiye", "store_address": "B Blok", "price": 11.0, "stock": 10},
      {"store_id": 1, "store_name": "Merkez Kırtasiye", "store_address": null, "price": 12.5, "stock": 40}
    ]
  }
}
```
- Ürün katalogda var ama kampüste stokta değilse `stores` boş dizidir (`200`).
- **400:** Yoldaki ürün kimliği geçersiz. **404:** Ürün bulunamadı.

### 10.6c Mağaza web adresleri (`/shop`)
| Adres | Ne yapar |
|---|---|
| `GET /shop` | Öğrencinin girişten sonraki başlangıç sayfası. Kampüsteki bütün kırtasiyelerin stoktaki ürünleri; her kartta kampüsteki en ucuz fiyat, onu veren kırtasiye ve bağlantısız satıcı sayısı ("2 kırtasiyede") görünür. Kartın tamamı ürün detayına gider; karttaki sepet düğmeleri gitmez. `?store_id=` verilirse yalnızca o kırtasiyenin ürünleri, o kırtasiyenin fiyatıyla listelenir (başka üniversitenin kırtasiyesiyse mesajla `/shop`'a döner). |
| `GET /shop/products/{id}` | Ürün detayı ve satıcı listesi (10.6b ile aynı sıra); her satırdan o kırtasiyeden sepete eklenir. Ürün yoksa "Ürün bulunamadı." mesajıyla `/shop`'a döner. |
| `GET /shop/stock-snapshot` | Kartlar için her ürünün güncel en uygun teklifi: `{"products": [{"id", "price", "store_id", "store_name", "stock", "seller_count"}], "updated_at"}`. Stoğu biten ürün listede yer almaz. `?store_id=` süzgeci `/shop` ile aynıdır. Sayfa 15 saniyede bir çağırır. |

### 10.7 Kırtasiye başvuruları (`/store-applications`)
Öğrenci kendi üniversitesinde kırtasiye açmak için başvurur; Genel Admin onaylar veya gerekçesiyle reddeder. Onayda kırtasiye öğrencinin üniversitesinde açılır ve öğrencinin hesabı (aynı e-posta ve şifre) o kırtasiyenin KAdmin'i olur. Kırtasiye, yönetici ve atama tek veritabanı fonksiyonunda yazılır (`campusstock_approve_store_application`, 016). Başvurular şimdilik sunucuda geçici bir dosyada tutulur; Supabase'de tablo planlanıyor.

| Metot | Endpoint | Kim | Gövde | Başarı |
|---|---|---|---|---|
| `GET` | `/api/v1/store-applications` | Genel Admin (hepsi, bekleyenler önce), öğrenci (kendininkiler) | — | `200` |
| `GET` | `/api/v1/store-applications/{id}` | Genel Admin, başvuru sahibi | — | `200` |
| `POST` | `/api/v1/store-applications` | Öğrenci | `{"store_name": "Maslak Kırtasiye", "address": "...", "phone": "0212 111 22 33", "tax_number": "5555555555", "opens_at": "08:30", "closes_at": "19:00"}` | `201` |
| `PUT` | `/api/v1/store-applications/{id}` | Genel Admin | `{"status": "Onaylandı"}` veya `{"status": "Reddedildi", "reason": "Vergi levhası eksik."}` | `200` |
| `DELETE` | `/api/v1/store-applications/{id}` | Başvuru sahibi, yalnızca bekleyen başvuru | — | `200` |

Başvuru satırı:
```json
{
  "id": 1, "user_id": "uuid", "university_id": 1, "university_name": "İTÜ",
  "store_name": "Maslak Kırtasiye", "address": "...", "phone": "0212 111 22 33", "tax_number": "5555555555",
  "opens_at": "08:30", "closes_at": "19:00",
  "status": "Beklemede", "rejection_reason": null, "store_id": null,
  "created_at": "2026-12-12 10:00:00", "decided_at": null, "decided_by": null,
  "applicant_name": "Ali Kaya", "applicant_email": "ali.kaya@itu.edu.tr"
}
```
- `status`: `Beklemede`, `Onaylandı` veya `Reddedildi`. Onaydan sonra `store_id` açılan kırtasiyedir.
- **400:** Yoldaki başvuru kimliği geçersiz.
- **401:** Oturum veya Bearer token yok.
- **403:** Öğrenci olmayan başvuru yapamaz; Genel Admin olmayan onaylayamaz veya reddedemez.
- **404:** Başvuru yok ya da başkasına ait (öğrenci başkasının başvurusunu göremez).
- **409:** Bekleyen başvurusu olan ikinci kez başvuramaz; vergi no başka kırtasiyede ya da bekleyen başvuruda kayıtlı; sonuçlanmış başvuru onaylanamaz, reddedilemez, geri çekilemez; hesap zaten yönetici.
- **422:** Alan hataları (`errors`: `store_name`, `address`, `phone`, `tax_number` 10–11 hane, `opens_at`/`closes_at` SS:DD, kapanış açılıştan sonra), gerekçesiz ret, geçersiz `status`, üniversitesi seçilmemiş öğrenci.

Web karşılıkları: öğrenci `GET/POST /store-application`, `POST /store-application/withdraw`; Genel Admin `GET /store-applications`, `POST /store-applications/approve`, `POST /store-applications/reject` (gövdede `id`, retde `reason`).

### 10.8 Ürün puanı ve yorumu
Öğrenci kendi **teslim edilmiş** siparişindeki bir ürün satırına 1-5 puan ve isteğe bağlı yorum verir; sonra değiştirebilir ya da silebilir. Puan ayrı bir tabloda değil, sipariş satırında tutulur (`siparis_detay.puan`, `yorum`, `yorum_tarihi`; `puan` için veritabanında 1-5 kısıtı var). Kurallar `App\Services\ReviewService`'tedir.

| Metot | Endpoint | Kim | Gövde | Başarı |
|---|---|---|---|---|
| `PUT` | `/api/v1/orders/{id}/items/{productId}/review` | `uye` (kendi siparişi) | `{"rating": 5, "comment": "Çok iyi yazıyor"}` | `200` |
| `DELETE` | `/api/v1/orders/{id}/items/{productId}/review` | `uye` (kendi siparişi) | — | `200` |
| `GET` | `/api/v1/products/{id}/reviews` | oturum açmış herkes | — | `200` |

- **PUT** aynı satırda daha önce puan varsa onu değiştirir (oluşturma ve güncelleme aynı uçtur). `comment` isteğe bağlı, en fazla 500 karakter; baştaki ve sondaki boşluk kırpılır, boş yorum `null` olur. Yanıt: `data: {"order_id": 1, "product_id": 5, "rating": 5, "comment": "Çok iyi yazıyor"}`.
- **GET** yanıtı: `data: {"average": 4.5, "count": 2, "reviews": [{"rating": 5, "comment": "...", "reviewed_at": "2026-12-13T10:00:00+03:00", "author": "Ali K.", "store_name": "Merkez Kırtasiye"}]}`. `average` bir ondalıklıdır, puan yoksa `null`; `reviews` en yeni 10 değerlendirmedir. Yazarın yalnızca adı ve soyadının baş harfi döner; bilinmiyorsa `null`.
- **400:** yoldaki kimlik pozitif tam sayı değil. **401:** oturum yok. **403:** öğrenci olmayan hesap puan veremez. **404:** sipariş yok ya da başkasının, ürün siparişte yok, silinecek değerlendirme yok. **422:** sipariş teslim edilmemiş; ürünün iadesi onaylanmış ("İade edilen ürün değerlendirilemez."; var olan puan yalnızca silinebilir); alan hataları (`errors.rating`: 1-5 arası JSON tam sayı ya da `"3"` gibi rakam; `true`, `3.0`, `"3.0"` kabul edilmez; `errors.comment`: metin, en fazla 500 karakter).
- Bearer token yoksa (oturumla çağrılıyorsa) yazma uçlarında `X-CSRF-Token` zorunludur.
- **Web:** `POST /account/orders/{id}/reviews` (`product_id`, `rating`, `comment`) ve `POST /account/orders/{id}/reviews/delete` (`product_id`); CSRF zorunlu. Formlar "Siparişlerim" sayfasında teslim edilen ürün satırlarındadır; ortalama ve yorumlar ürün sayfasında (`/shop/products/{id}`) görünür.

---

## 🖨️ 11. Baskı hizmeti: belgeden kaldırıldı

Bu bölüm önceden `/api/v1/print-jobs` uçlarını (baskı fiyat tarifesi, maliyet hesabı, baskı talebi) anlatıyordu. Bu uçlar kodda hiç yoktu (istekleri **404** döner) ve baskı işi alan modelinin dışındadır. Bölüm 2026-12-13'te kaldırıldı; uygulamanın davranışı değişmedi.

---

## 💻 12. Frontend Entegrasyon Örneği (JavaScript / Fetch)

```javascript
const API_URL = "http://localhost:8000/api/v1";

// 1. Giriş yapma ve Token saklama:
async function login(email, password) {
    const res = await fetch(`${API_URL}/auth/login`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ email, password })
    });
    const result = await res.json();
    if (result.success) {
        localStorage.setItem("token", result.data.token);
        localStorage.setItem("refresh_token", result.data.refresh_token);
        localStorage.setItem("user", JSON.stringify(result.data.user));
    }
}

// 1a. Token'ın süresi dolunca (401) yenileme. 502 gelirse token'ı silmeyin, biraz sonra tekrar deneyin:
async function refreshToken() {
    const res = await fetch(`${API_URL}/auth/refresh`, {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ refresh_token: localStorage.getItem("refresh_token") })
    });
    const result = await res.json();
    if (!result.success) return false; // yeniden giriş gerekir
    localStorage.setItem("token", result.data.token);
    localStorage.setItem("refresh_token", result.data.refresh_token);
    return true;
}

// 2. Token ile Korumalı İstek Atma:
async function getMyProfile() {
    const token = localStorage.getItem("token");
    const res = await fetch(`${API_URL}/auth/me`, {
        headers: { "Authorization": `Bearer ${token}` }
    });
    return await res.json();
}

// 3. Sipariş Oluşturma (Gel-Al veya kargo):
async function submitCampusOrder(storeId, cartItems) {
    const token = localStorage.getItem("token");
    const res = await fetch(`${API_URL}/orders`, {
        method: "POST",
        headers: {
            "Content-Type": "application/json",
            "Authorization": `Bearer ${token}`
        },
        body: JSON.stringify({
            store_id: storeId,
            delivery_type: "pickup", // veya "shipping" (kargo ücreti sunucuda eklenir)
            items: cartItems.map(item => ({ product_id: item.id, quantity: item.qty }))
        })
    });
    const data = await res.json();
    if (data.success) {
        alert(data.data.pickup_code
            ? `Siparişiniz alındı! Gel-Al Teslimat Kodunuz: ${data.data.pickup_code}`
            : `Siparişiniz alındı! Ödenecek tutar (kargo dahil): ${data.data.final_amount} ₺`);
    }
}
```


---

## 🗑️ 13. Kaldırılan Web Adresleri

**Değişen web adresi (2026-12-12):** `GET /` artık girişe veya panele yönlendirmez; herkese açık ana sayfayı (`HomeController::index`) **200** ile döndürür. Oturum açmış kullanıcı sayfada başlangıç sayfasının bağlantısını görür (öğrenci "Mağazaya git", yönetici "Panele git"). `/api/v1` uçlarında değişiklik yok.

**Yeni web adresi (2026-12-13):** `GET /kvkk` kişisel verilerin işlenmesine ilişkin aydınlatma metnini (`HomeController::privacy`) herkese açık olarak **200** ile döndürür. Kayıt formundaki zorunlu onay kutusu ve ana sayfanın alt bilgisi buraya bağlanır. Kayıt ucunun yeni zorunlu alanı `privacy_consent` için bkz. 7.2.

**Değişen web adresleri (2026-12-17), arama motoru dosyaları:** `GET /robots.txt` ve `GET /sitemap.xml` artık proje kökündeki statik dosyalar değil, `HomeController::robots` ve `HomeController::sitemap` rotalarıdır. Eski dosyalar `http://localhost:8000` adresini ve giriş gerektiren sayfaları taşıyordu; adresler artık `.env`'deki `APP_URL`'den üretilir.

| Adres | Yanıt |
|---|---|
| `GET /robots.txt` | **200**, `text/plain`. `Disallow: /api/`; `APP_URL` `http(s)://` ile başlıyorsa `Sitemap: <APP_URL>/sitemap.xml` satırı da yazılır |
| `GET /sitemap.xml` | **200**, `application/xml`: giriş gerektirmeyen sayfalar (`/`, `/login`, `/register`, `/kvkk`), tam adresle. `APP_URL` tanımlı değilse **404** ve boş gövde (adres uydurulmaz) |

`robots.txt` bir güvenlik önlemi değildir; gizli dosyaları `.htaccess` ve `router.php` korur. `/api/v1` uçlarında değişiklik yok.

**Değişen web adresleri (2026-12-13), öğrencinin panosu kaldırıldı:**

| Adres | Önce | Şimdi |
|---|---|---|
| `POST /login` (başarılı) | Herkes `/dashboard`'a gider | Öğrenci `/shop`'a, KAdmin ve Genel Admin `/dashboard`'a gider (`Auth::homePath()`) |
| `GET /login`, `GET /register` (oturum açıkken) | `/dashboard` | Kullanıcının başlangıç sayfası |
| `GET /dashboard` (öğrenci) | Öğrenci panosu (kırtasiyeler, son siparişler) | **302** → `/shop`. KAdmin ve Genel Admin için değişmedi |
| `POST /account/university` (başarılı) | `/dashboard` | `/shop` |
| Yetkisiz sayfa (`requirePermission`) | `/dashboard` ve hata mesajı | Başlangıç sayfası ve hata mesajı |

Öğrenci sayfaları (`/shop`, `/shop/products/{id}`, `/account/orders`, `/account/university`, `/account/email`, `/store-application`) kenar menü yerine üst çubukla açılır. `/api/v1` uçlarında değişiklik yok.

Temizlik planının 2. aşamasında eski öğrenci mağazası (`MagazaController`) silindi. Aşağıdaki web adresleri eskiden `/shop`, `/account/orders` veya `/dashboard`'a yönlendiriyordu; artık **404** döner. Öğrenci mağazası `/shop`, sipariş geçmişi `/account/orders` adresindedir.

| Eski adres | Eskiden yönlendirdiği yer |
|---|---|
| `GET /kirtasiyeler` | `/shop` |
| `GET /kirtasiye/{id}/urunler` | `/shop?store_id={id}#products` |
| `GET /urun/{id}?kirtasiye={storeId}` | `/shop?store_id={storeId}#products` |
| `GET /sepet`, `GET /odeme` | Dolu sepetin olduğu kırtasiye: `/shop?store_id={id}#cart` |
| `GET /siparisler`, `GET /siparis/{id}`, `GET /siparis/{id}/tamamlandi`, `GET /iadeler` | `/account/orders` |
| `GET /profil` | `/dashboard` |

Bu adresler web rotalarıydı; `/api/v1` uç noktalarında değişiklik yok.

Temizlik planının 3. aşamasında müşteri cari hesabı (bakiye, veresiye, tahsilat) ve panelden müşteri ekleme kaldırıldı. Aşağıdaki adresler artık **404** döner:

| Kaldırılan adres | Ne yapıyordu |
|---|---|
| `POST /customers/store` | Panelden müşteri / cari ekleme |
| `POST /customers/payment` | Cari bakiye tahsilatı |
| `POST /api/v1/customers` | Müşteri ekleme (zaten her zaman 403 dönüyordu) |
| `POST /api/v1/customers/{id}/payment` | Cari tahsilat (zaten her zaman 403 dönüyordu) |

`GET /api/v1/customers` artık `balance`, `credit_limit`, `discount_rate`, `customer_type`, `company_name`, `kullanici_id` ve `status` alanlarını döndürmez; üniversite adı `university_name` alanındadır. `?has_balance` ve `?type` filtreleri kaldırıldı. Ürün yanıtlarından (`/api/v1/products`) `code`, `barcode`, `unit`, `purchase_price`, `wholesale_price`, `tax_rate`, `min_stock` ve `shelf_location` alanları kaldırıldı; bunların veritabanında karşılığı yoktu. Ürün yanıtlarındaki tekrar anahtarlar da kaldırıldı (2026-12-11): miktar yalnızca `current_stock`, fiyat yalnızca `sale_price`, görsel yalnızca `image_url` anahtarındadır (`quantity`, `unit_price`, `image_path` gelmez).

Temizlik planının 4. aşamasında POS (kasa satışı) kaldırıldı. Aşağıdaki adresler artık **404** döner:

| Kaldırılan adres | Ne yapıyordu | Yerine |
|---|---|---|
| `GET /pos` | Kasa satış ekranı | — |
| `GET /sales`, `GET /sales/detail` | Sipariş listesi ve detayı | `GET /orders`, `GET /orders/detail?id={id}` |
| `POST /sales/return` | Satıştan iade alma | Öğrenci talebi: `POST /account/orders/{id}/returns` veya `POST /api/v1/orders/{id}/returns`; panel onayı: `POST /returns/status` |
| `POST /api/v1/pos/calculate`, `POST /api/v1/pos/checkout` | Kasa sepeti ve satış | — |
| `GET /api/v1/pos/sales`, `GET /api/v1/pos/sales/{id}` | Satış listesi ve detayı | `GET /api/v1/orders`, `GET /api/v1/orders/{id}` |
| `POST /api/v1/pos/sales/{id}/return` | Satış iadesi | `POST /api/v1/orders/{id}/returns` |

Yeni web adresleri: `GET /orders`, `GET /orders/detail?id={id}`, `POST /orders/status` (KAdmin yalnızca atandığı kırtasiye, CSRF zorunlu) ve `POST /account/orders/{id}/returns` (öğrenci, CSRF zorunlu). `POST /returns/status` artık CSRF ister ve yalnızca `Onaylandı` veya `Reddedildi` kararını, yalnızca `Talep edildi` durumundaki talep için kabul eder.

Temizlik planının 4b aşamasında CSRF doğrulaması router'a taşındı. Davranış değişiklikleri: panel formları (`/products/*`, `/categories/store`, `/stores/store`, `/universities/store`, `/users/*`) ve oturumla çağrılan tüm API yazma uçları artık belirteç ister; belirteçsiz istek `403` alır (web formlarında açıklayıcı bir sayfa, API ve AJAX isteklerinde JSON). `GET /logout` → `POST /logout` (CSRF zorunlu; eski GET adresi hiçbir şey yapmadan `/login`'e yönlendirir). `GET /setup` kaldırıldı (**404**; yerel SQLite/MySQL kurulumunu çalıştırıyordu). `POST /api/v1/auth/login` artık PHP oturumu açmaz. Süresi dolmuş veya iptal edilmiş bir token ile `POST /api/v1/auth/logout` artık `403` döner (geçersiz token muafiyet sağlamaz; token zaten kullanılamaz, istemci kendi kaydını silebilir). Form `_method` alanı yalnızca `PUT`, `PATCH` veya `DELETE` olabilir; başka bir değer yok sayılır.

Temizlik planının 5. aşamasında yerel veritabanı (SQLite/MySQL) kaldırıldı ve API girişi Supabase Auth'a taşındı. Davranış değişiklikleri:
- **Daha önce verilmiş tüm API token'ları (`cs_...`) geçersizdir; istemciler yeniden giriş yapmalıdır.**
- `POST /api/v1/auth/login` Supabase Auth oturum token'ı (1 saat) ve `refresh_token` döndürür; `expires_at` ISO 8601 biçiminde, yeni alan `expires_in`. Yalnızca e-postayla giriş yapılır.
- Yeni uç: `POST /api/v1/auth/refresh` (CSRF'ten muaf).
- `POST /api/v1/auth/logout` Supabase oturumunu kapatır; token hemen geçersiz olur.
- Yerel modda (Supabase kapalı) `login`, `refresh` ve Bearer token taşıyan korumalı API istekleri (okuma ve yazma) `503` döner. Önceden yerel modda giriş bir token döndürüyor ama bu token hiçbir istekte kabul edilmiyordu.
- Supabase Auth'a ulaşılamadığında Bearer token'lı istekler `401` yerine `502` döner (token silinmemeli).
- `GET /api/v1/orders`: KAdmin'in sipariş listesi atandığı **tüm** kırtasiyeleri kapsar (önceden yalnızca ilki). Ataması olmayan KAdmin önceden tüm kırtasiyelerin siparişlerini görüyordu; artık boş liste alır. Belgelenmemiş `?search` parametresi kaldırıldı (Supabase modunda zaten yok sayılıyordu). `GET /api/v1/orders/{id}` KAdmin'in atandığı her kırtasiyenin siparişini gösterir.
- API girişi parolanın başındaki ve sonundaki boşluğu web girişi gibi kırpar.
- `GET /api/health` yanıtındaki `database` alanı yerel modda `mock` döner (önceden `.env`'deki `DB_CONNECTION` değeri, ör. `sqlite`).
- Yerel modda siparişler (`/orders`, `/account/orders`, `GET /api/v1/orders`, iadeler, dashboard, raporlar) tek kaynaktan (örnek veri) okunur; yeni siparişler `Hazırlanıyor` durumuyla başlar.

Temizlik planının 7. aşamasında yerel mod kaldırıldı (K7). Davranış değişiklikleri:
- Uygulama yalnızca Supabase ile çalışır. `.env` içinde `SUPABASE_URL` veya `SUPABASE_SERVICE_KEY` eksikse her istek `503` alır: API istekleri (`/api/...`) her zamanki JSON hata biçiminde (`errors.missing_settings` eksik ayarların adları), diğer sayfalar açıklayıcı bir HTML sayfası; `DB_CONNECTION` ayarı artık okunmaz.
- API'de `503` (yerel mod) yanıtı kalktı: `login`, `refresh` ve Bearer token'lı istekler her zaman Supabase Auth'a gider.
- `GET /api/health` yanıtındaki `database` alanı her zaman `supabase`.
- Web girişi (`POST /login`) yalnızca `email` alanını okur; kullanıcı adıyla giriş (`username_or_email`) kalktı.
- Günlük ve aylık sipariş özetleri (`daily-z-report`, dashboard, raporlar) gün sınırını Europe/Istanbul saatiyle hesaplar. Önceden sınır UTC gece yarısıydı ve 00:00–03:00 arasındaki siparişler önceki güne sayılıyordu. Takvimde olmayan tarih (`2026-02-30`) artık `422` döner (önceden 2 Mart sayılıyordu).

Panelden katalog yazma kararıyla (K10, 2026-12-12) ürün ekleme, düzenleme ve silme bir süre kaldırıldı. Aynı gün alınan yeni kararla yeniden açıldı; güncel adresler 2.4–2.8'dedir. Yalnızca `POST /api/v1/products/update` geri gelmedi. O sırada kaldırılan adresler:

| Kaldırılan adres | Ne yapıyordu |
|---|---|
| `GET /products/create`, `POST /products/store` | Panelden ürün ekleme |
| `POST /products/update` | Panelden ürün düzenleme |
| `POST /products/delete` | Panelden ürün silme |
| `POST /api/v1/products` | API'den ürün ekleme |
| `PUT /api/v1/products/{id}`, `POST /api/v1/products/update` | API'den ürün güncelleme |
| `DELETE /api/v1/products/{id}` | API'den ürün silme |

Aynı kararla Genel Admin'e açılan ve eklenen adresler: `POST /categories/store` ve yeni `POST /categories/update`; `POST /universities/store` ve yeni `POST /universities/update`; `POST /stores/store` ve yeni `POST /stores/update` (panel formları, CSRF zorunlu, kayıt kimliği `id` alanında). Bunlar önceden `403` dönüyordu. KAdmin ve öğrenci `403` alır. Hatalı form aynı sayfaya hata mesajıyla döner. API karşılıkları 3.2–3.3, 8.4–8.5 ve 9.4–9.5'tedir. `POST /api/v1/products/adjust-stock` değişmedi (`403`). `POST /api/v1/orders/verify-pickup` 2026-12-13'te açıldı (10.2).

`GET /api/v1/reports/daily-z-report` yanıtı değişti: `total_sales_count` → `total_orders_count`; `cash_total` ve `card_total` kaldırıldı (ödeme yöntemine göre uydurma bir nakit/kart ayrımıydı); iptal edilen siparişler artık sayılmıyor.
