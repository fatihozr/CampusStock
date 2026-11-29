<?php
/**
 * Sipariş detayı (FR-48 – FR-58, UI 7.7): durum adımları, kargo takibi, ürünler, ödeme,
 * teslimat adresi, iade talebi ve ürün değerlendirmesi. İçeriği siparis.js doldurur.
 * data-sesli işaretli öğeler Sesli Oku ile okunur.
 *
 * @var int $siparisId
 */
?>
        <div id="siparis-durum"></div>

        <div class="siparis-detay" id="siparis-detay" hidden>
            <div class="sayfa-baslik sayfa-baslik--eylemli">
                <div>
                    <h1 data-sesli id="siparis-baslik">Sipariş #<?= (int)$siparisId ?></h1>
                    <p><span class="rozet" id="siparis-durumu" data-sesli></span> <span id="siparis-tarihi"></span> · <span id="siparis-kirtasiye"></span></p>
                </div>
<?php require dirname(__DIR__) . '/partials/sesli-oku.php'; ?>
            </div>

            <!-- Durum adımları (UI 7.7) -->
            <section class="kart detay-bolumu" aria-labelledby="durum-baslik">
                <h2 id="durum-baslik">Sipariş durumu</h2>
                <ol class="durum-adimlari" id="durum-adimlari"></ol>
            </section>

            <div class="detay-izgara">
                <!-- Kargo -->
                <section class="kart detay-bolumu" aria-labelledby="kargo-baslik">
                    <h2 id="kargo-baslik"><i class="bi bi-truck" aria-hidden="true"></i> Kargo takibi</h2>
                    <dl class="bilgi-listesi" id="kargo-bilgisi" hidden>
                        <div><dt>Kargo firması</dt><dd id="kargo-firma" data-sesli></dd></div>
                        <div>
                            <dt>Takip numarası</dt>
                            <dd class="takip-no">
                                <code id="kargo-takip"></code>
                                <button class="btn btn-sm btn-outline-primary" type="button" id="takip-kopyala">
                                    <i class="bi bi-clipboard" aria-hidden="true"></i> <span data-dugme-metin>Kopyala</span>
                                </button>
                            </dd>
                        </div>
                        <div><dt>Tahmini teslim</dt><dd id="kargo-teslim" data-sesli></dd></div>
                        <div><dt>Kargo durumu</dt><dd id="kargo-durum"></dd></div>
                    </dl>
                    <p class="bos-not" id="kargo-yok" hidden>Kargo bilgisi sipariş kargoya verildiğinde burada görünecek.</p>
                    <p class="gorsel-gizli" id="kopyalandi-duyurusu" aria-live="polite"></p>
                </section>

                <!-- Ödeme ve teslimat -->
                <section class="kart detay-bolumu" aria-labelledby="odeme-bilgi-baslik">
                    <h2 id="odeme-bilgi-baslik"><i class="bi bi-credit-card" aria-hidden="true"></i> Ödeme ve teslimat</h2>
                    <dl class="bilgi-listesi">
                        <div><dt>Ödeme yöntemi</dt><dd id="odeme-yontemi"></dd></div>
                        <div><dt>Ödeme durumu</dt><dd id="odeme-durumu"></dd></div>
                        <div><dt>Teslimat adresi</dt><dd id="teslimat-adresi"></dd></div>
                    </dl>
                </section>
            </div>

            <!-- Ürünler ve tutar -->
            <section class="kart detay-bolumu" aria-labelledby="urunler-baslik">
                <h2 id="urunler-baslik">Ürünler</h2>
                <ul class="siparis-kalemleri" id="siparis-kalemleri"></ul>
                <dl class="ozet-satirlari ozet-satirlari--dar">
                    <div><dt>Ara toplam</dt><dd id="tutar-ara"></dd></div>
                    <div><dt>Kargo</dt><dd id="tutar-kargo"></dd></div>
                    <div class="ozet-satirlari__toplam"><dt>Toplam</dt><dd id="tutar-toplam" data-sesli></dd></div>
                </dl>
            </section>

            <!-- İade -->
            <section class="kart detay-bolumu" aria-labelledby="iade-baslik">
                <h2 id="iade-baslik"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> İade</h2>
                <div id="iade-alani"></div>
            </section>
        </div>

        <template id="kalem-sablonu">
            <li class="siparis-kalemi">
                <img class="siparis-kalemi__gorsel" data-alan="gorsel" alt="">
                <div class="siparis-kalemi__bilgi">
                    <strong data-alan="ad"></strong>
                    <span class="siparis-kalemi__adet" data-alan="adet"></span>
                    <div class="siparis-kalemi__degerlendirme" data-alan="degerlendirme"></div>
                </div>
                <strong class="siparis-kalemi__tutar" data-alan="tutar"></strong>
            </li>
        </template>
