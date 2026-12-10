---
paths:
  - "app/Views/**/*.php"
---
# View kuralları

- Ekrana basılan her dinamik değer `e()` ile kaçırılır. Ham `<?= $degisken ?>` yazılmaz.
- View içinde model, service veya `SupabaseClient` çağrılmaz. Gereken veri controller'dan `view()` ile gelir.
- Sayfaya özel JavaScript `public/assets/js/`, CSS `public/assets/css/` altında ayrı dosyada durur. Yeni inline `<script>` veya `<style>` eklenmez; var olanlar, dosyaya dokunulduğunda dışarı taşınır.
- Tekrar eden parçalar (ürün kartı, tablo, sayfalama, boş durum, konum yolu) `app/Views/partials/` altında tutulur.
- Her formda `Csrf::field()` bulunur.
- 300 satırı geçen view partial'lara bölünür.
- Alan dışı alanlar gösterilmez: barkod, raf, KDV, alış/toptan fiyat, cari bakiye. Veritabanında olmayan bir değer için "—" gösterilir, değer uydurulmaz.
- Erişilebilirlik: her form alanının `<label>`'ı, her görselin anlamlı bir `alt` metni olur. Yalnızca ikon içeren butonlara `aria-label` verilir.
- `app/Views/magaza/` ve `layouts/magaza.php` ölü koddur; yeni kod buraya yazılmaz.
