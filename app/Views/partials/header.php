<?php

declare(strict_types=1);

/**
 * Bütün sayfaların ortak iskeleti, 1. parça: <head> ve <body> açılışı. Kapanış partials/scripts.php'dedir
 * (panelde partials/footer.php onu çağırır). Hata sayfaları (errors/) bilerek bağımsızdır.
 *
 * Sayfanın verebileceği değişkenler:
 * - $pageTitle, $pageDescription: başlık ve açıklama
 * - $pageStyles: sayfaya özel stiller, ör. ['css/shop.css'] (public/assets altına göre)
 * - $bodyClass: <body> sınıfı (varsayılan bg-light)
 * - $robots: arama motoru yönergesi (varsayılan index, follow)
 * - $defterTheme: true ise satış tarafının "Defter" teması açılır: Nunito ve Caveat yazı tipleri,
 *   sayfa stillerinden sonra css/defter.css ve <body>'de defter sınıfı. Yönetim paneli bunu kullanmaz.
 *
 * CDN dosyaları sabit sürümle ve SRI bütünlük kontrolüyle yüklenir: dosya değişirse tarayıcı çalıştırmaz.
 * Sürüm yükseltilirse integrity değeri de yeniden hesaplanır (dosyanın sha384 özeti, base64).
 * Google Fonts CSS'i tarayıcıya göre değiştiği için SRI alamaz; yalnızca yazı tipi indirir.
 */
$versionedAsset = static fn (string $path): string => asset($path) . '?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/' . $path);
$defterTheme = !empty($defterTheme);
$pageStyles = $pageStyles ?? [];
if ($defterTheme) {
    $pageStyles[] = 'css/defter.css';
}
$bodyClass = $defterTheme ? trim(($bodyClass ?? '') . ' defter') : ($bodyClass ?? 'bg-light');
// Açık/koyu tema yalnızca yönetim panelindedir (düğmesi panel üst çubuğunda). Öğrenci sayfaları,
// giriş ve Defter teması her zaman açık renklidir; kayıtlı koyu tema onlara taşınmaz.
$panelTheme = !$defterTheme && \App\Helpers\Auth::hasRole(['admin', 'kadmin']);
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(\App\Helpers\Csrf::token()) ?>">
    <meta name="app-base" content="<?= e(rtrim(base_url(), '/') . '/') ?>">
    <meta name="theme-color" content="<?= $defterTheme ? '#2b2a33' : '#367f75' ?>">
    <title><?= e($pageTitle ?? 'CampusStock Kırtasiye | Kampüs Stok & Sipariş Yönetim Sistemi') ?></title>
    <meta name="description" content="<?= e($pageDescription ?? 'CampusStock — Üniversite kampüs kırtasiyeleri için stok takibi, öğrenci siparişleri ve iade yönetim platformu.') ?>">
    <meta name="robots" content="<?= e($robots ?? 'index, follow') ?>">
    <link rel="canonical" href="<?= e(rtrim(base_url(), '/') . strtok((string)($_SERVER['REQUEST_URI'] ?? '/'), '?')) ?>">

    <meta property="og:type" content="website">
    <meta property="og:locale" content="tr_TR">
    <meta property="og:title" content="<?= e($pageTitle ?? 'CampusStock Kırtasiye') ?>">
    <meta property="og:description" content="<?= e($pageDescription ?? 'Üniversitelere özel kırtasiye stok ve sipariş platformu.') ?>">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <?php if ($defterTheme): ?>
        <link href="https://fonts.googleapis.com/css2?family=Caveat:wght@600;700&family=Nunito:wght@400;600;700;800&display=swap" rel="stylesheet">
    <?php else: ?>
        <link href="https://fonts.googleapis.com/css2?family=Nunito+Sans:wght@400..900&display=swap" rel="stylesheet">
    <?php endif; ?>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH" crossorigin="anonymous">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">

    <link rel="stylesheet" href="<?= e($versionedAsset('css/style.css')) ?>">
    <?php foreach ($pageStyles as $pageStyle): ?>
        <link rel="stylesheet" href="<?= e($versionedAsset($pageStyle)) ?>">
    <?php endforeach; ?>

    <?php if ($panelTheme): ?>
        <?php /* Tema, sayfa çizilmeden uygulanmalı; bu yüzden ertelenmeden yüklenir. */ ?>
        <script src="<?= e($versionedAsset('js/theme-init.js')) ?>"></script>
    <?php endif; ?>
</head>
<body class="<?= e($bodyClass) ?>">
    <a href="#main-content" class="skip-link visually-hidden-focusable">Ana içeriğe atla</a>
