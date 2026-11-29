<?php
/**
 * Ana yerleşim: tüm sayfalar bunun içinde gösterilir.
 *
 * @var string      $baslik   Sekme başlığının ilk kısmı ("Sepetim")
 * @var string|null $aciklama meta description (yalnızca herkese açık sayfalar)
 * @var bool        $korunan  true ise noindex
 * @var list<string> $betikler sayfaya özel JS modülleri
 * @var string      $icerik   sayfanın kendi HTML'i
 */
$kullanici = $_SESSION['kullanici'] ?? null; // Faz 2'de oturum açılınca dolar
$platform = 'Kırtasiye Sipariş ve Stok Yönetim Platformu';
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $baslik !== '' ? e($baslik) . ' | ' : '' ?><?= e($platform) ?></title>
<?php if ($aciklama !== null): ?>
    <meta name="description" content="<?= e($aciklama) ?>">
<?php endif; ?>
<?php if ($korunan): ?>
    <meta name="robots" content="noindex, nofollow">
<?php endif; ?>
    <meta name="theme-color" content="#1F4E79">
    <link rel="icon" href="<?= varlik('img/favicon.svg') ?>" type="image/svg+xml">
    <link rel="stylesheet" href="<?= varlik('css/app.css') ?>">
    <script type="module" src="<?= varlik('js/main.js') ?>"></script>
<?php foreach ($betikler as $betik): ?>
    <script type="module" src="<?= varlik('js/' . $betik) ?>"></script>
<?php endforeach; ?>
</head>
<body>
    <a class="icerige-atla" href="#icerik">İçeriğe atla</a>

    <header class="ust-bant">
        <div class="kap ust-bant__ic">
            <a class="logo" href="/" aria-label="CampusStock ana sayfa">
                <span class="logo__isaret" aria-hidden="true">CS</span>
                <span class="logo__ad">CampusStock</span>
            </a>

            <button class="menu-dugmesi" type="button" aria-expanded="false" aria-controls="ana-menu">
                <span class="menu-dugmesi__simge" aria-hidden="true"></span>
                Menü
            </button>

            <nav id="ana-menu" class="ana-menu" aria-label="Ana menü">
                <ul class="ana-menu__liste">
<?php if ($kullanici === null): ?>
                    <li><a href="/giris"<?= aktif_mi('/giris') ?>>Giriş Yap</a></li>
                    <li><a class="ana-menu__vurgu" href="/kayit"<?= aktif_mi('/kayit') ?>>Kayıt Ol</a></li>
<?php else: ?>
                    <li><a href="/kirtasiyeler"<?= aktif_mi('/kirtasiyeler') ?>>Kırtasiyeler</a></li>
                    <li>
                        <a href="/sepet"<?= aktif_mi('/sepet') ?>>
                            Sepetim
                            <span class="sepet-rozeti" data-sepet-rozeti aria-live="polite" hidden></span>
                        </a>
                    </li>
                    <li><a href="/siparisler"<?= aktif_mi('/siparisler') ?>>Siparişlerim</a></li>
                    <li><a href="/profil"<?= aktif_mi('/profil') ?>>Profilim</a></li>
                    <li><button class="ana-menu__cikis" type="button" data-cikis>Çıkış</button></li>
<?php endif; ?>
                </ul>
            </nav>
        </div>
    </header>

    <main id="icerik" class="kap sayfa" tabindex="-1">
<?= $icerik ?>
    </main>

    <footer class="alt-bant">
        <div class="kap">
            <p>CampusStock · Üniversiteye özel kırtasiye sipariş ve stok yönetim platformu</p>
        </div>
    </footer>

    <!-- Bildirimler ui.js ile buraya eklenir; bölge sayfa açılışında var olmalı ki ekran okuyucu duyursun -->
    <div id="toast-alani" class="toast-alani" aria-live="polite"></div>
</body>
</html>
