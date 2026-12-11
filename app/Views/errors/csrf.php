<?php

declare(strict_types=1);

/**
 * CSRF doğrulaması başarısız olduğunda gösterilir (CsrfGuard::reject, HTTP 403).
 * 500 sayfası gibi bağımsızdır; header/footer parçalarını kullanmaz.
 *
 * @var string $message kullanıcıya gösterilen mesaj
 * @var string $backUrl aynı sunucudaki önceki sayfa ya da ana sayfa
 */
?>
<!doctype html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Güvenlik doğrulaması | CampusStock Kırtasiye</title>
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="hata-sayfasi-govde">
    <main class="hata-sayfasi">
        <p class="hata-sayfasi__kod" aria-hidden="true">403</p>
        <h1><?= e($message) ?></h1>
        <p>Sayfa uzun süre açık kaldıysa ya da oturumunuz yenilendiyse bu olabilir. İşleminiz kaydedilmedi.</p>
        <p><a class="hata-sayfasi__dugme" href="<?= e($backUrl) ?>">Önceki sayfaya dön</a></p>
    </main>
</body>
</html>
