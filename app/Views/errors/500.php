<?php

declare(strict_types=1);

/**
 * Beklenmeyen hata sayfası. ErrorHandler tarafından gösterilir.
 *
 * Bilerek bağımsızdır: header/footer parçalarını ve CDN'leri kullanmaz; hata o
 * parçalardan birinde olsa bile sayfa açılabilsin.
 *
 * @var string      $mesaj   kullanıcıya gösterilen genel mesaj
 * @var string|null $ayrinti yalnızca APP_DEBUG=true iken dolu
 */
$anaSayfa = function_exists('base_url') ? base_url('/') : '/';
$stil = function_exists('asset') ? asset('css/style.css') : '/public/assets/css/style.css';
// Öğrenci oturumunda Defter teması. Oturum yalnızca okunur (başlatılmaz); hata anında yan etki olmaz.
$defter = session_status() === PHP_SESSION_ACTIVE
    && strtolower((string)($_SESSION['user']['role_slug'] ?? '')) === 'uye';
$defterStil = function_exists('asset') ? asset('css/defter.css') : '/public/assets/css/defter.css';
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Hata | CampusStock Kırtasiye</title>
    <link rel="stylesheet" href="<?= htmlspecialchars($stil, ENT_QUOTES, 'UTF-8') ?>">
<?php if ($defter): ?>
    <link rel="stylesheet" href="<?= htmlspecialchars($defterStil, ENT_QUOTES, 'UTF-8') ?>">
<?php endif; ?>
</head>
<body class="hata-sayfasi-govde<?= $defter ? ' defter' : '' ?>">
    <main class="hata-sayfasi">
        <p class="hata-sayfasi__kod" aria-hidden="true">500</p>
        <h1><?= htmlspecialchars($mesaj, ENT_QUOTES, 'UTF-8') ?></h1>
        <p>Sorun kaydedildi. Birkaç dakika sonra tekrar deneyebilirsiniz.</p>
        <p><a class="hata-sayfasi__dugme" href="<?= htmlspecialchars($anaSayfa, ENT_QUOTES, 'UTF-8') ?>">Ana sayfaya dön</a></p>
<?php if ($ayrinti !== null): ?>
        <details class="hata-sayfasi__ayrinti" open>
            <summary>Geliştirici ayrıntısı (APP_DEBUG açık; canlıda kapatın)</summary>
            <pre><?= htmlspecialchars($ayrinti, ENT_QUOTES, 'UTF-8') ?></pre>
        </details>
<?php endif; ?>
    </main>
</body>
</html>
