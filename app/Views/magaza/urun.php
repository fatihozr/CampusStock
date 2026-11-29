<?php
/**
 * Ürün detayı (FR-17, FR-18, UI 7.4): görsel, fiyat, stok rozeti, adet seçici, Sesli Oku,
 * açıklama ve değerlendirmeler. İçeriği urun.js doldurur; yüklenene kadar iskelet görünür.
 * data-sesli işaretli öğeler Sesli Oku sırasıyla okunur.
 */
?>
        <div class="urun-detay-yukleniyor" id="urun-yukleniyor" aria-busy="true">
            <span class="gorsel-gizli">Ürün yükleniyor…</span>
            <div class="iskelet iskelet--kare" aria-hidden="true"></div>
            <div aria-hidden="true">
                <div class="iskelet iskelet--satir mb-3"></div>
                <div class="iskelet iskelet--satir iskelet--kisa mb-3"></div>
                <div class="iskelet iskelet--satir iskelet--kisa"></div>
            </div>
        </div>

        <div id="urun-hata"></div>

        <article class="urun-detay" id="urun-detay" hidden>
            <div class="urun-detay__gorsel kart">
                <img id="urun-gorsel" alt="">
            </div>

            <div class="urun-detay__bilgi">
                <span class="rozet rozet--bilgi" id="urun-kategori"></span>
                <h1 class="urun-detay__ad" id="urun-adi" data-sesli></h1>
                <div class="urun-detay__puan" id="urun-puan" data-sesli></div>

                <p class="urun-detay__fiyat" id="urun-fiyat" data-sesli></p>
                <p class="urun-detay__stok"><span class="rozet" id="urun-stok" data-sesli></span></p>

                <div class="urun-detay__satin-al" id="satin-al">
                    <div class="adet-secici" role="group" aria-labelledby="adet-etiketi">
                        <span class="adet-secici__etiket" id="adet-etiketi">Adet</span>
                        <button class="adet-secici__dugme" type="button" id="adet-azalt" aria-label="Adedi azalt"><i class="bi bi-dash-lg" aria-hidden="true"></i></button>
                        <input class="adet-secici__deger" type="text" id="adet" value="1" inputmode="numeric" aria-labelledby="adet-etiketi" aria-describedby="adet-siniri">
                        <button class="adet-secici__dugme" type="button" id="adet-artir" aria-label="Adedi artır"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
                    </div>
                    <p class="adet-siniri" id="adet-siniri" aria-live="polite"></p>
                    <button class="btn btn-primary btn-lg w-100" type="button" id="sepete-ekle">
                        <i class="bi bi-bag-plus" aria-hidden="true"></i> <span data-dugme-metin>Sepete Ekle</span>
                    </button>
                </div>

<?php require dirname(__DIR__) . '/partials/sesli-oku.php'; ?>

                <section class="urun-detay__aciklama" aria-labelledby="aciklama-baslik">
                    <h2 id="aciklama-baslik">Ürün açıklaması</h2>
                    <p id="urun-aciklama" data-sesli></p>
                </section>
            </div>
        </article>

        <section class="yorumlar" id="yorumlar" aria-labelledby="yorumlar-baslik" hidden>
            <h2 id="yorumlar-baslik">Değerlendirmeler</h2>
            <p class="yorumlar__ozet" id="yorum-ozeti"></p>
            <ul class="yorumlar__liste" id="yorum-listesi"></ul>
        </section>

        <template id="yorum-sablonu">
            <li class="kart yorum">
                <div class="yorum__ust">
                    <strong data-alan="kullanici"></strong>
                    <span data-alan="puan"></span>
                    <time class="yorum__tarih" data-alan="tarih"></time>
                </div>
                <p class="yorum__metin" data-alan="yorum"></p>
            </li>
        </template>
