<?php

declare(strict_types=1);

/**
 * Öğrenci kayıt sayfası (FR-01). AuthController::register gösterir.
 *
 * Form JavaScript ile POST /api/v1/auth/register ucuna JSON olarak gönderilir (register.js).
 * Satır içi stil ve betik yoktur; görünüm auth.css, davranış register.js içindedir.
 * Her alanın kalıcı etiketi, ipucu ve hata alanı aria-describedby ile bağlıdır (UI 8).
 *
 * @var string $pageTitle
 * @var string $pageDescription
 */

/**
 * Tek bir metin alanını etiket, ipucu ve hata alanıyla basar.
 *
 * @param array<string, string> $ek input'a eklenecek öznitelikler (type, autocomplete, inputmode, maxlength)
 */
$alan = static function (string $ad, string $etiket, array $ek = [], ?string $ipucu = null): void {
    $tanimlar = trim(($ipucu !== null ? $ad . '-ipucu ' : '') . $ad . '-hata');
    $ozellikler = '';
    foreach ($ek + ['type' => 'text'] as $k => $v) {
        $ozellikler .= ' ' . e($k) . '="' . e($v) . '"';
    }
    ?>
            <div class="kayit-alan">
                <label class="form-label" for="<?= e($ad) ?>"><?= e($etiket) ?> <span class="zorunlu" aria-hidden="true">*</span></label>
                <input class="form-control" id="<?= e($ad) ?>" name="<?= e($ad) ?>" required aria-describedby="<?= e($tanimlar) ?>"<?= $ozellikler ?>>
<?php if ($ipucu !== null): ?>
                <p class="alan-ipucu" id="<?= e($ad) ?>-ipucu"><?= e($ipucu) ?></p>
<?php endif; ?>
                <p class="alan-hatasi" id="<?= e($ad) ?>-hata" hidden></p>
            </div>
<?php
};

/** Parola alanı: göster/gizle düğmesiyle. */
$parolaAlani = static function (string $ad, string $etiket, ?string $ipucu = null): void {
    $tanimlar = trim(($ipucu !== null ? $ad . '-ipucu ' : '') . $ad . '-hata');
    ?>
            <div class="kayit-alan">
                <label class="form-label" for="<?= e($ad) ?>"><?= e($etiket) ?> <span class="zorunlu" aria-hidden="true">*</span></label>
                <div class="parola-kutusu">
                    <input class="form-control" type="password" id="<?= e($ad) ?>" name="<?= e($ad) ?>" required
                           minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="<?= e($tanimlar) ?>">
                    <button class="parola-goster" type="button" data-parola-goster="<?= e($ad) ?>"
                            aria-label="Parolayı göster" aria-pressed="false">
                        <i class="bi bi-eye" aria-hidden="true"></i>
                    </button>
                </div>
<?php if ($ipucu !== null): ?>
                <p class="alan-ipucu" id="<?= e($ad) ?>-ipucu"><?= e($ipucu) ?></p>
<?php endif; ?>
                <p class="alan-hatasi" id="<?= e($ad) ?>-hata" hidden></p>
            </div>
<?php
};
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <meta name="description" content="<?= e($pageDescription) ?>">
    <link rel="canonical" href="<?= e(base_url('register')) ?>">
    <meta name="csrf-token" content="<?= e(\App\Helpers\Csrf::token()) ?>">
    <meta name="app-base" content="<?= e(rtrim(base_url(), '/') . '/') ?>">
    <meta name="theme-color" content="#367f75">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400..900&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= asset('css/auth.css') ?>?v=<?= filemtime(dirname(__DIR__, 3) . '/public/assets/css/auth.css') ?>">
    <script type="module" src="<?= asset('js/register.js') ?>?v=<?= filemtime(dirname(__DIR__, 3) . '/public/assets/js/register.js') ?>"></script>
</head>
<body class="auth-govde">
    <a class="icerige-atla" href="#icerik">İçeriğe atla</a>

    <main id="icerik" class="kayit-kap" tabindex="-1">
        <div class="auth-kart">
            <header class="auth-baslik">
                <div class="auth-marka" aria-hidden="true"><i class="bi bi-book-half"></i></div>
                <h1>Kayıt Ol</h1>
                <p>Üniversitenizdeki kampüs kırtasiyelerinden sipariş vermek için hesap oluşturun.</p>
            </header>

            <noscript>
                <p class="form-ozet form-ozet--hata">Kayıt formu için tarayıcınızda JavaScript açık olmalıdır.</p>
            </noscript>

            <!-- Gönderimde hata varsa özet burada gösterilir ve ekran okuyucu hemen okur -->
            <div class="form-ozet form-ozet--hata" id="form-ozet" role="alert" tabindex="-1" hidden></div>

            <form id="kayit-formu" novalidate>
                <p class="zorunlu-not"><span aria-hidden="true">*</span> ile işaretli alanların tümü zorunludur.</p>

                <fieldset class="kayit-grup">
                    <legend>Hesap bilgileri</legend>
                    <div class="kayit-izgara">
<?php
$alan('first_name', 'Ad', ['autocomplete' => 'given-name', 'maxlength' => '50']);
$alan('last_name', 'Soyad', ['autocomplete' => 'family-name', 'maxlength' => '50']);
$alan('email', 'E-posta', ['type' => 'email', 'autocomplete' => 'email', 'inputmode' => 'email', 'maxlength' => '254', 'spellcheck' => 'false']);
// Telefon ve posta kodunda maxlength yok: yapıştırılan "+90 (532) …" veya "58 140" kesilmeden önce
// register.js tarafından temizlenip kısaltılır; asıl uzunluk kontrolü sunucudadır.
$alan('phone', 'Telefon', ['type' => 'tel', 'autocomplete' => 'tel-national', 'inputmode' => 'numeric', 'placeholder' => '05XX XXX XX XX'], '05 ile başlayan 11 haneli numara');
?>
                        <div class="kayit-alan kayit-alan--genis">
                            <label class="form-label" for="university_id">Üniversite <span class="zorunlu" aria-hidden="true">*</span></label>
                            <select class="form-select" id="university_id" name="university_id" required disabled
                                    aria-describedby="university_id-ipucu university_id-hata">
                                <option value="">Üniversiteler yükleniyor…</option>
                            </select>
                            <p class="alan-ipucu" id="university_id-ipucu">Üniversitenizi kayıttan sonra değiştiremezsiniz.</p>
                            <p class="alan-hatasi" id="university_id-hata" hidden></p>
                            <button class="btn btn-link p-0 tekrar-dene" type="button" id="universite-tekrar" hidden>Tekrar dene</button>
                        </div>
<?php
$parolaAlani('password', 'Parola', 'En az 8 karakter, bir harf ve bir rakam');
$parolaAlani('password_confirmation', 'Parola tekrarı');
?>
                    </div>
                </fieldset>

                <fieldset class="kayit-grup">
                    <legend>Teslimat adresi</legend>
                    <div class="kayit-izgara">
<?php
$alan('city', 'İl', ['autocomplete' => 'address-level1', 'maxlength' => '50']);
$alan('district', 'İlçe', ['autocomplete' => 'address-level2', 'maxlength' => '50']);
$alan('neighborhood', 'Mahalle', ['autocomplete' => 'address-level3', 'maxlength' => '100']);
$alan('zipcode', 'Posta kodu', ['autocomplete' => 'postal-code', 'inputmode' => 'numeric', 'placeholder' => '58140'], '5 haneli');
?>
                        <div class="kayit-alan kayit-alan--genis">
                            <label class="form-label" for="street">Açık adres <span class="zorunlu" aria-hidden="true">*</span></label>
                            <textarea class="form-control" id="street" name="street" rows="2" required maxlength="200"
                                      autocomplete="street-address" aria-describedby="street-ipucu street-hata"></textarea>
                            <p class="alan-ipucu" id="street-ipucu">Sokak, bina ve daire numarası</p>
                            <p class="alan-hatasi" id="street-hata" hidden></p>
                        </div>
                    </div>
                </fieldset>

                <button class="btn btn-primary w-100 kayit-gonder" type="submit" id="kayit-gonder">
                    <span data-dugme-metin>Hesap Oluştur</span>
                </button>
            </form>

            <p class="auth-alt">Zaten hesabınız var mı? <a href="<?= e(base_url('login')) ?>">Giriş yapın</a></p>
        </div>
    </main>
</body>
</html>
