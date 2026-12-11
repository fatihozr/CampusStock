---
paths:
  - "database/**"
  - "app/Repositories/**"
  - "app/Services/SupabaseClient.php"
---
# Veritabanı kuralları

- Tek veritabanı Supabase'dir. Yeni SQLite/MySQL tablosu veya PDO sorgusu eklenmez (yerel veritabanı katmanı 5. aşamada kaldırıldı).
- `database/supabase/` altındaki mevcut numaralı betikler değiştirilmez. Her şema değişikliği bir sonraki numarayla yeni dosyada yapılır (ör. `008_api_token.sql`).
- Her betik tekrar çalıştırılabilir olmalıdır (`IF NOT EXISTS`, `CREATE OR REPLACE`, `DROP ... IF EXISTS`).
- Yeni tablo veya kolon yalnızca alan modelinde (CLAUDE.md, `docs/er-diyagrami.drawio`) karşılığı varsa eklenir. ER diyagramı da aynı değişiklikte güncellenir.
- Birden fazla tabloya yazan işlemler (sipariş oluşturma, stok düşme, iade) tek bir veritabanı fonksiyonunda (RPC) atomik olarak yapılır. Uygulama bunları art arda ayrı isteklerle yapmaz (örnek: 003 numaralı betik).
- Yeni betik eklendiğinde README'deki Supabase kurulum adımlarına da eklenir.
