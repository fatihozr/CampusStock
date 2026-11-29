<?php
/**
 * Siparişlerim (FR-47, UI 7.7): durum rozetli sipariş kartları, en yeni üstte. Listeyi siparisler.js çizer.
 */
?>
        <div class="sayfa-baslik sayfa-baslik--eylemli">
            <div>
                <h1>Siparişlerim</h1>
                <p>Siparişlerinizin durumunu, kargo bilgisini ve iade taleplerinizi buradan takip edebilirsiniz.</p>
            </div>
            <a class="btn btn-outline-primary" href="<?= e(base_url('iadeler')) ?>"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> İade Taleplerim</a>
        </div>

        <div class="siparis-listesi" id="siparis-listesi"></div>

        <template id="siparis-sablonu">
            <article class="kart siparis-karti">
                <div class="siparis-karti__ust">
                    <h2><a data-alan="baglanti"></a></h2>
                    <span class="rozet" data-alan="durum"></span>
                </div>
                <dl class="bilgi-listesi bilgi-listesi--yatay">
                    <div><dt>Tarih</dt><dd data-alan="tarih"></dd></div>
                    <div><dt>Kırtasiye</dt><dd data-alan="kirtasiye"></dd></div>
                    <div><dt>Ürünler</dt><dd data-alan="urunler"></dd></div>
                    <div><dt>Tutar</dt><dd class="fw-bold" data-alan="tutar"></dd></div>
                </dl>
                <div class="siparis-karti__alt">
                    <span data-alan="iade"></span>
                    <a class="btn btn-outline-primary" data-alan="detay">Detayı Gör <i class="bi bi-chevron-right" aria-hidden="true"></i></a>
                </div>
            </article>
        </template>
