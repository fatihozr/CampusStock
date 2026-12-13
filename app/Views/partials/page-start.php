<?php

declare(strict_types=1);

/**
 * Sayfa gövdesinin açılışı; kapanışı partials/page-end.php'dedir. Role göre iki düzen vardır:
 * - Öğrenci: üst çubuk (partials/student-topbar.php), kenar menü yok. Stil css/student.css.
 * - Genel Admin ve KAdmin: üst navbar ve kenar menü (yönetim paneli).
 * Hem öğrencinin hem yöneticinin açtığı sayfalar (ör. /account/email) böylece doğru düzende açılır.
 *
 * @var array       $currentUser
 * @var string|null $shellClass öğrenci düzeninde dış kutuya eklenecek sınıf (ör. mağazada shop-shell)
 */
$isStudentLayout = \App\Helpers\Auth::hasRole('uye');
$shellClass ??= '';
?>
<?php if ($isStudentLayout): ?>
<div class="student-shell container-fluid py-4<?= $shellClass !== '' ? ' ' . e($shellClass) : '' ?>">
    <?php include __DIR__ . '/student-topbar.php'; ?>
    <main id="main-content" class="student-main">
<?php else: ?>
<?php include __DIR__ . '/navbar.php'; ?>
<div class="app-wrapper">
    <?php include __DIR__ . '/sidebar.php'; ?>
    <main class="main-content" id="main-content">
<?php endif; ?>
