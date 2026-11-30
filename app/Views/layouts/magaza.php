<?php
/**
 * Öğrenci mağazası ana yerleşimi. MagazaController::sayfa() ile gösterilir.
 *
 * İçeriğe atla, üst menü (Kırtasiyeler, Sepetim, Siparişlerim, Profilim, Çıkış),
 * isteğe bağlı seçili kırtasiye şeridi ve konum yolu, bildirim alanı ve alt bilgi.
 * Kişisel sayfalar arama motorlarına kapalıdır (noindex). Satır içi stil ve betik yoktur.
 *
 * @var string      $baslik   Sekme başlığının ilk kısmı ("Sepetim")
 * @var string      $sablon   app/Views/magaza/ altındaki sayfa şablonu
 * @var string|null $betik    public/assets/js/magaza/ altındaki sayfa modülü
 * @var string      $aktif    menüde işaretlenecek yol ("/kirtasiyeler")
 * @var array       $kullanici oturumdaki kullanıcı
 * @var list<array{0: string, 1: ?string}> $konum konum yolu: [ad, adres|null]
 * @var bool        $kirtasiyeSeridi seçili kırtasiye şeridi gösterilsin mi
 * @var int|null    $kirtasiyeId     şeridin ve sayfanın kırtasiyesi
 * @var array<string, string> $profil gösterim ve teslimat için profil (data-profil)
 */
$konum = $konum ?? [];
// Tarayıcıda saklanan sepet/sipariş verisi kullanıcıya özel anahtarla tutulur; kimliğin kendisi açık yazılmaz
$kullaniciAnahtari = substr(hash('sha256', (string)($kullanici['id'] ?? '')), 0, 16);
$profilVerisi = $profil;
unset($profilVerisi['_id']);
$betik = $betik ?? null;
$kirtasiyeSeridi = $kirtasiyeSeridi ?? false;
$kirtasiyeId = $kirtasiyeId ?? null;
$surum = static fn(string $yol): string => (string)@filemtime(dirname(__DIR__, 3) . '/public/assets/' . $yol);
$menu = [
    ['/kirtasiyeler', 'Kırtasiyeler', 'bi-shop'],
    ['/sepet', 'Sepetim', 'bi-bag'],
    ['/siparisler', 'Siparişlerim', 'bi-receipt'],
    ['/profil', 'Profilim', 'bi-person'],
];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($baslik) ?> | CampusStock Kırtasiye</title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="<?= e(\App\Helpers\Csrf::token()) ?>">
    <meta name="app-base" content="<?= e(rtrim(base_url(), '/') . '/') ?>">
    <meta name="theme-color" content="#1d4ed8">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= asset('css/magaza.css') ?>?v=<?= $surum('css/magaza.css') ?>">
    <script type="module" src="<?= asset('js/magaza/ortak.js') ?>?v=<?= $surum('js/magaza/ortak.js') ?>"></script>
<?php if ($betik !== null): ?>
    <script type="module" src="<?= asset('js/magaza/' . $betik) ?>?v=<?= $surum('js/magaza/' . $betik) ?>"></script>
<?php endif; ?>
</head>
<body class="magaza" data-kullanici="<?= e($kullaniciAnahtari) ?>" data-profil="<?= e(json_encode($profilVerisi, JSON_UNESCAPED_UNICODE)) ?>"<?= $kirtasiyeId !== null ? ' data-kirtasiye-id="' . (int)$kirtasiyeId . '"' : '' ?><?= isset($urunId) ? ' data-urun-id="' . (int)$urunId . '"' : '' ?><?= isset($siparisId) ? ' data-siparis-id="' . (int)$siparisId . '"' : '' ?>>
    <a class="icerige-atla" href="#icerik">İçeriğe atla</a>

    <header class="ust-bant">
        <div class="container ust-bant__ic">
            <a class="logo" href="<?= e(base_url('kirtasiyeler')) ?>" aria-label="CampusStock, kırtasiyeler sayfası">
                <span class="logo__isaret" aria-hidden="true"><i class="bi bi-book-half"></i></span>
                <span>CampusStock</span>
            </a>

            <button class="menu-dugmesi" type="button" aria-expanded="false" aria-controls="ana-menu">
                <i class="bi bi-list" aria-hidden="true"></i> Menü
            </button>

            <nav id="ana-menu" class="ana-menu" aria-label="Ana menü">
                <ul class="ana-menu__liste">
<?php foreach ($menu as [$yol, $ad, $simge]): ?>
                    <li>
                        <a class="ana-menu__baglanti" href="<?= e(base_url(ltrim($yol, '/'))) ?>"<?= $aktif === $yol ? ' aria-current="page"' : '' ?>>
                            <i class="bi <?= $simge ?>" aria-hidden="true"></i> <?= e($ad) ?>
<?php if ($yol === '/sepet'): ?>
                            <span class="sepet-rozeti" data-sepet-rozeti hidden></span>
<?php endif; ?>
                        </a>
                    </li>
<?php endforeach; ?>
                    <li class="ana-menu__kullanici">
                        <span class="gorsel-gizli">Oturum açan: </span><?= e(trim($profil['ad'] . ' ' . $profil['soyad'])) ?>
                    </li>
                    <li><a class="ana-menu__baglanti" href="<?= e(base_url('logout')) ?>"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Çıkış</a></li>
                </ul>
            </nav>
        </div>
    </header>

<?php if ($kirtasiyeSeridi): ?>
    <!-- Alışveriş sayfalarında hangi kırtasiyede olunduğunu gösterir; adı ortak.js doldurur -->
    <div class="kirtasiye-seridi" data-kirtasiye-seridi hidden>
        <div class="container kirtasiye-seridi__ic">
            <span><i class="bi bi-shop" aria-hidden="true"></i> Alışveriş yaptığınız kırtasiye: <strong data-kirtasiye-adi></strong></span>
            <a href="<?= e(base_url('kirtasiyeler')) ?>">Değiştir</a>
        </div>
    </div>
<?php endif; ?>

    <main id="icerik" class="container sayfa" tabindex="-1">
<?php if ($konum !== []): ?>
<?php require dirname(__DIR__) . '/partials/konum.php'; ?>
<?php endif; ?>
<?php require dirname(__DIR__) . '/magaza/' . $sablon . '.php'; ?>
    </main>

    <footer class="alt-bant">
        <div class="container">
            <p>CampusStock Kırtasiye · Üniversitenize özel kampüs kırtasiyesi siparişi</p>
        </div>
    </footer>

    <!-- Boş ve hata durumları için ortak şablon (bicim.js → durumKutusu) -->
    <template id="durum-sablonu">
        <div class="kart durum-kutusu">
            <i class="bi durum-kutusu__simge" aria-hidden="true" data-alan="simge"></i>
            <h2 data-alan="baslik"></h2>
            <p data-alan="metin"></p>
            <div class="durum-kutusu__eylem" data-alan="eylem"></div>
        </div>
    </template>

    <!-- Bildirimler ui.js ile buraya eklenir; bölge sayfa açılışında var olmalı ki ekran okuyucu duyursun -->
    <div id="toast-alani" class="toast-alani" aria-live="polite"></div>
</body>
</html>
