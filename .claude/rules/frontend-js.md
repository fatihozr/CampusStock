---
paths:
  - "public/assets/js/**/*.js"
---
# JavaScript kuralları

- Tarayıcı Supabase'e doğrudan bağlanmaz. Supabase JS kütüphanesi, anon key veya RLS'e dayanan bir çözüm kullanılmaz. Veri her zaman PHP üzerinden gelir.
- `public/assets/js/magaza/` ölü koddur (hiçbir sayfa yüklemiyor). Yeni kod buraya yazılmaz, buradan örnek alınmaz.
- ES modülleri (`import`/`export`) kullanılır. Global değişken tanımlanmaz.
- Sunucuya yapılan her istek `api.js` üzerinden geçer; başka yerde doğrudan `fetch` yazılmaz. Mevcut doğrudan `fetch` çağrıları dosyaya dokunulduğunda `api.js`'e taşınır.
- Fiyat, stok, sipariş durumu, kargo ücreti ve ödeme sonucu tarayıcıda belirlenmez. Bunlara sunucu karar verir, tarayıcı yalnızca gösterir.
- Tam kart numarası ve CVV sunucuya gönderilmez, localStorage'a yazılmaz, loglanmaz. Yalnızca son 4 hane kullanılır.
- Kullanıcıdan gelen metin DOM'a `textContent` ile yazılır. `innerHTML` yalnızca sabit şablonlarda kullanılır.
- Bir fonksiyon tek iş yapar; ~50 satırı geçen fonksiyon bölünür.
