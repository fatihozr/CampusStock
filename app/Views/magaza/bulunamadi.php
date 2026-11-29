<?php
/**
 * Mağaza içinde bulunamayan sayfa (geçersiz ürün, sipariş veya kırtasiye kimliği). Yanıt kodu 404'tür.
 */
?>
        <div class="kart durum-kutusu">
            <i class="bi bi-signpost-split durum-kutusu__simge" aria-hidden="true"></i>
            <h1>Aradığınız sayfa bulunamadı.</h1>
            <p>Adres yanlış yazılmış ya da sayfa kaldırılmış olabilir.</p>
            <a class="btn btn-primary" href="<?= e(base_url('kirtasiyeler')) ?>">Kırtasiyelere dön</a>
        </div>
