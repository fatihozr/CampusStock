<?php
/**
 * İade taleplerim (FR-52, UI 7.8): İncelemede (turuncu), Onaylandı (yeşil), Reddedildi (kırmızı).
 * Listeyi iadeler.js çizer.
 */
?>
        <div class="sayfa-baslik">
            <h1>İade Taleplerim</h1>
            <p>Teslim edilen siparişleriniz için oluşturduğunuz iade talepleri ve durumları.</p>
        </div>

        <div class="siparis-listesi" id="iade-listesi"></div>

        <template id="iade-sablonu">
            <article class="kart siparis-karti">
                <div class="siparis-karti__ust">
                    <h2 data-alan="baslik"></h2>
                    <span class="rozet" data-alan="durum"></span>
                </div>
                <dl class="bilgi-listesi bilgi-listesi--yatay">
                    <div><dt>Talep tarihi</dt><dd data-alan="tarih"></dd></div>
                    <div><dt>Sipariş</dt><dd><a data-alan="siparis"></a></dd></div>
                    <div><dt>Ürünler</dt><dd data-alan="urunler"></dd></div>
                    <div><dt>İade tutarı</dt><dd class="fw-bold" data-alan="tutar"></dd></div>
                </dl>
                <p class="iade-nedeni"><span class="fw-semibold">Neden:</span> <span data-alan="neden"></span></p>
                <p class="guven-notu mb-0" data-alan="not" hidden></p>
            </article>
        </template>
