<?php
/**
 * Kırtasiye seçimi (FR-11, UI 7.2). Kartları kirtasiyeler.js çizer.
 * Tek kırtasiye olsa bile bu ekran gösterilir; öğrenci nereden alışveriş yaptığını bilir.
 *
 * @var array<string, string> $profil
 */
?>
        <div class="sayfa-baslik">
            <h1><?= $profil['universite'] !== '' ? e($profil['universite']) . ' Kırtasiyeleri' : 'Kırtasiyeler' ?></h1>
            <p>Kampüsünüzdeki kırtasiyelerden birini seçin; ürünler ve stoklar seçtiğiniz kırtasiyeye göre listelenir.</p>
        </div>

        <div id="kirtasiye-listesi" class="izgara izgara--kirtasiye"></div>

        <template id="kirtasiye-sablonu">
            <article class="kart kirtasiye-karti">
                <div class="kirtasiye-karti__ust">
                    <span class="kirtasiye-karti__simge" aria-hidden="true"><i class="bi bi-shop"></i></span>
                    <div>
                        <h2 data-alan="ad"></h2>
                        <span class="rozet rozet--bilgi mt-1" data-alan="urunSayisi"></span>
                    </div>
                </div>
                <ul class="kirtasiye-karti__bilgi">
                    <li><i class="bi bi-geo-alt" aria-hidden="true"></i><span class="gorsel-gizli">Adres: </span><span data-alan="adres"></span></li>
                    <li><i class="bi bi-clock" aria-hidden="true"></i><span class="gorsel-gizli">Çalışma saatleri: </span><span data-alan="calismaSaatleri"></span></li>
                    <li><i class="bi bi-telephone" aria-hidden="true"></i><span class="gorsel-gizli">Telefon: </span><a data-alan="telefon"></a></li>
                </ul>
                <a class="btn btn-primary w-100" data-alan="baglanti">Alışverişe Başla <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
            </article>
        </template>
