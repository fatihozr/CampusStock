<?php
/**
 * Sepetim (FR-31 – FR-35, UI 7.5): kalemler, adet güncelleme, silme, sepeti boşaltma ve özet.
 * İçeriği sepet.js çizer. Fiyat ve toplam her zaman veri katmanından gelir.
 */
?>
        <div class="sayfa-baslik">
            <h1>Sepetim</h1>
            <p id="sepet-kirtasiye" hidden></p>
        </div>

        <div id="sepet-durum"></div>

        <div class="sepet-duzen" id="sepet-icerik" hidden>
            <section class="sepet-kalemleri" aria-labelledby="kalemler-baslik">
                <h2 class="gorsel-gizli" id="kalemler-baslik">Sepetteki ürünler</h2>
                <ul class="sepet-listesi" id="sepet-listesi"></ul>
                <div class="sepet-kalemleri__alt">
                    <a class="btn btn-outline-primary" id="alisverise-devam"><i class="bi bi-arrow-left" aria-hidden="true"></i> Alışverişe devam et</a>
                    <button class="btn btn-outline-danger" type="button" id="sepeti-bosalt"><i class="bi bi-trash" aria-hidden="true"></i> Sepeti Boşalt</button>
                </div>
            </section>

            <aside class="kart siparis-ozeti" aria-labelledby="ozet-baslik">
                <h2 id="ozet-baslik">Sipariş özeti</h2>
                <dl class="ozet-satirlari" aria-live="polite">
                    <div><dt>Ara toplam <span id="ozet-adet"></span></dt><dd id="ozet-ara-toplam"></dd></div>
                    <div><dt>Kargo</dt><dd id="ozet-kargo"></dd></div>
                    <div class="ozet-satirlari__toplam"><dt>Toplam</dt><dd id="ozet-toplam"></dd></div>
                </dl>
                <p class="ozet-notu" id="kargo-notu"></p>
                <a class="btn btn-primary btn-lg w-100" id="siparisi-tamamla">Siparişi Tamamla <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </aside>
        </div>

        <template id="kalem-sablonu">
            <li class="kart sepet-kalemi">
                <img class="sepet-kalemi__gorsel" data-alan="gorsel" alt="">
                <div class="sepet-kalemi__bilgi">
                    <a class="sepet-kalemi__ad" data-alan="ad"></a>
                    <span class="sepet-kalemi__kategori" data-alan="kategori"></span>
                    <span class="sepet-kalemi__birim" data-alan="birim"></span>
                </div>
                <div class="adet-secici adet-secici--kucuk" role="group" data-alan="adetGrubu">
                    <button class="adet-secici__dugme" type="button" data-alan="azalt"><i class="bi bi-dash-lg" aria-hidden="true"></i></button>
                    <output class="adet-secici__deger" data-alan="adet"></output>
                    <button class="adet-secici__dugme" type="button" data-alan="artir"><i class="bi bi-plus-lg" aria-hidden="true"></i></button>
                </div>
                <div class="sepet-kalemi__tutar">
                    <span class="spinner-border spinner-border-sm" data-alan="yukleniyor" role="status" hidden><span class="gorsel-gizli">Güncelleniyor</span></span>
                    <strong data-alan="tutar"></strong>
                </div>
                <button class="sepet-kalemi__sil" type="button" data-alan="sil"><i class="bi bi-trash" aria-hidden="true"></i></button>
            </li>
        </template>
