<?php
/**
 * Sipariş onayı (FR-41, UI 7.6): sipariş numarası, tarih, tutar, kırtasiye ve sonraki adımlar.
 * İçeriği siparis-tamamlandi.js doldurur.
 */
?>
        <div id="onay-durum"></div>

        <section class="kart siparis-onayi" id="siparis-onayi" aria-labelledby="onay-baslik" hidden>
            <span class="siparis-onayi__simge" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
            <h1 id="onay-baslik" tabindex="-1">Siparişiniz alındı</h1>
            <p class="siparis-onayi__no">Sipariş No: <strong id="onay-no"></strong></p>

            <dl class="bilgi-listesi">
                <div><dt>Tarih</dt><dd id="onay-tarih"></dd></div>
                <div><dt>Kırtasiye</dt><dd id="onay-kirtasiye"></dd></div>
                <div><dt>Ödeme</dt><dd id="onay-odeme"></dd></div>
                <div><dt>Tutar</dt><dd id="onay-tutar"></dd></div>
                <div><dt>Teslimat adresi</dt><dd id="onay-adres"></dd></div>
            </dl>

            <p class="siparis-onayi__not">Siparişinizin durumunu ve kargo bilgisini Siparişlerim sayfasından takip edebilirsiniz.</p>

            <div class="siparis-onayi__eylemler">
                <a class="btn btn-primary btn-lg" id="siparisi-goruntule">Siparişimi Görüntüle</a>
                <a class="btn btn-outline-primary btn-lg" id="alisverise-devam">Alışverişe Devam Et</a>
            </div>
        </section>
