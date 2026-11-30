<?php
/**
 * Kırtasiyenin ürünleri (FR-13 – FR-16, UI 7.3). Listeyi, filtreleri ve sayfalamayı urunler.js çizer.
 */
?>
        <div class="sayfa-baslik">
            <h1 data-sayfa-basligi>Ürünler</h1>
            <p>Fiyatlar ve stoklar bu kırtasiyeye aittir. Sepetinize yalnızca tek kırtasiyeden ürün ekleyebilirsiniz.</p>
        </div>

        <div class="urun-araclari">
            <form class="arama-kutusu" id="arama-formu" role="search">
                <label class="gorsel-gizli" for="urun-ara">Ürün ara</label>
                <i class="bi bi-search" aria-hidden="true"></i>
                <input class="form-control" type="search" id="urun-ara" name="q" maxlength="50" autocomplete="off"
                       placeholder="Ürün ara, örn. defter" aria-describedby="arama-ipucu">
                <p class="gorsel-gizli" id="arama-ipucu">En az 2 harf yazın; sonuçlar yazdıkça güncellenir.</p>
            </form>
            <div class="kategori-dugmeleri" id="kategori-dugmeleri" role="group" aria-label="Kategoriye göre filtrele"></div>
        </div>

        <p class="sonuc-ozeti" id="sonuc-ozeti" aria-live="polite"></p>
        <div id="urun-listesi" class="izgara izgara--urun"></div>
        <nav class="sayfalama" id="sayfalama" aria-label="Sayfalar" hidden></nav>

        <template id="urun-sablonu">
            <article class="kart urun-karti">
                <a class="urun-karti__gorsel" data-alan="gorselBaglanti" tabindex="-1" aria-hidden="true">
                    <img data-alan="gorsel" alt="">
                </a>
                <div class="urun-karti__govde">
                    <span class="urun-karti__kategori" data-alan="kategori"></span>
                    <h2 class="urun-karti__ad"><a data-alan="baglanti"></a></h2>
                    <div class="urun-karti__puan" data-alan="puan"></div>
                    <div class="urun-karti__alt">
                        <span class="urun-karti__fiyat" data-alan="fiyat"></span>
                        <span class="rozet" data-alan="stok"></span>
                    </div>
                    <button class="btn btn-primary w-100" type="button" data-alan="sepete">
                        <i class="bi bi-bag-plus" aria-hidden="true"></i>
                        <span data-dugme-metin>Sepete Ekle</span><span class="gorsel-gizli" data-alan="sepeteUrun"></span>
                    </button>
                </div>
            </article>
        </template>
