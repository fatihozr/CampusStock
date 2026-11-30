<?php
/**
 * Profilim (FR-05, FR-06, UI 7.9): "Kişisel bilgiler" ve "Teslimat adresi" kartları, her birinin
 * kendi Kaydet düğmesi var. Üniversite salt okunurdur (FR-03). Değerleri profil.js doldurur.
 *
 * @var array<string, string> $profil
 */

/** Etiket, alan ve hata metniyle tek form alanı */
$alan = static function (string $ad, string $etiket, array $ek = [], ?string $ipucu = null, bool $genis = false): void {
    $tanimlar = trim(($ipucu !== null ? $ad . '-ipucu ' : '') . $ad . '-hata');
    $ozellikler = '';
    foreach ($ek + ['type' => 'text'] as $k => $v) {
        $ozellikler .= ' ' . e($k) . '="' . e($v) . '"';
    }
    ?>
                    <div class="form-alan<?= $genis ? ' form-alan--genis' : '' ?>">
                        <label class="form-label" for="<?= e($ad) ?>"><?= e($etiket) ?> <span class="zorunlu" aria-hidden="true">*</span></label>
                        <input class="form-control" id="<?= e($ad) ?>" name="<?= e($ad) ?>" required aria-describedby="<?= e($tanimlar) ?>"<?= $ozellikler ?>>
<?php if ($ipucu !== null): ?>
                        <p class="alan-ipucu" id="<?= e($ad) ?>-ipucu"><?= e($ipucu) ?></p>
<?php endif; ?>
                        <p class="alan-hatasi" id="<?= e($ad) ?>-hata" hidden></p>
                    </div>
<?php
};
?>
        <div class="sayfa-baslik">
            <h1>Profilim</h1>
            <p>Kişisel bilgilerinizi ve siparişlerinizin gönderileceği adresi güncel tutun.</p>
        </div>

        <div class="profil-izgara">
            <!-- Kişisel bilgiler -->
            <section class="kart profil-karti" aria-labelledby="kisisel-baslik">
                <h2 id="kisisel-baslik"><i class="bi bi-person" aria-hidden="true"></i> Kişisel bilgiler</h2>
                <div class="form-ozet" id="kisisel-ozet" role="alert" tabindex="-1" hidden></div>
                <form id="kisisel-formu" novalidate>
                    <div class="form-izgara">
<?php
$alan('first_name', 'Ad', ['autocomplete' => 'given-name', 'maxlength' => '50']);
$alan('last_name', 'Soyad', ['autocomplete' => 'family-name', 'maxlength' => '50']);
$alan('phone', 'Telefon', ['type' => 'tel', 'autocomplete' => 'tel-national', 'inputmode' => 'numeric', 'placeholder' => '05XX XXX XX XX'], null, true);
?>
                        <div class="form-alan form-alan--genis">
                            <label class="form-label" for="email">E-posta</label>
                            <input class="form-control" id="email" type="email" readonly aria-describedby="email-ipucu" value="<?= e($profil['email']) ?>">
                            <p class="alan-ipucu" id="email-ipucu">E-posta adresiniz giriş için kullanılır; değişiklik doğrulama gerektirir.</p>
                        </div>
                        <div class="form-alan form-alan--genis">
                            <label class="form-label" for="universite">Üniversite</label>
                            <input class="form-control" id="universite" type="text" readonly aria-describedby="universite-ipucu" value="<?= e($profil['universite']) ?>">
                            <p class="alan-ipucu" id="universite-ipucu">Üniversitenizi kayıttan sonra değiştiremezsiniz.</p>
                        </div>
                    </div>
                    <button class="btn btn-primary" type="submit"><span data-dugme-metin>Kişisel Bilgileri Kaydet</span></button>
                </form>
            </section>

            <!-- Teslimat adresi -->
            <section class="kart profil-karti" aria-labelledby="adres-baslik">
                <h2 id="adres-baslik"><i class="bi bi-geo-alt" aria-hidden="true"></i> Teslimat adresi</h2>
                <div class="form-ozet" id="adres-ozet" role="alert" tabindex="-1" hidden></div>
                <form id="adres-formu" novalidate>
                    <div class="form-izgara">
<?php
$alan('city', 'İl', ['autocomplete' => 'address-level1', 'maxlength' => '50']);
$alan('district', 'İlçe', ['autocomplete' => 'address-level2', 'maxlength' => '50']);
$alan('neighborhood', 'Mahalle', ['autocomplete' => 'address-level3', 'maxlength' => '100']);
$alan('zipcode', 'Posta kodu', ['autocomplete' => 'postal-code', 'inputmode' => 'numeric'], '5 haneli');
?>
                        <div class="form-alan form-alan--genis">
                            <label class="form-label" for="street">Açık adres <span class="zorunlu" aria-hidden="true">*</span></label>
                            <textarea class="form-control" id="street" name="street" rows="2" maxlength="200" required autocomplete="street-address" aria-describedby="street-hata"></textarea>
                            <p class="alan-hatasi" id="street-hata" hidden></p>
                        </div>
                    </div>
                    <button class="btn btn-primary" type="submit"><span data-dugme-metin>Adresi Kaydet</span></button>
                </form>
            </section>
        </div>
