<?php

declare(strict_types=1);

/**
 * Öğrenci sayfalarının üst çubuğu: mağaza, ürün detayı, siparişler, üniversite, e-posta ve kırtasiye
 * başvurusu. Öğrencinin ayrı bir panosu ve kenar menüsü yoktur; başlangıç sayfası mağazadır
 * (Auth::homePath). Sağda Mağaza ve Siparişlerim düğmeleri, hesap menüsünde üniversite, başvuru,
 * e-posta ve çıkış vardır. Telefonda düğme metinleri gizlenir ama ekran okuyucu için durur.
 * Bulunulan sayfa aria-current="page" ile işaretlenir. Stil public/assets/css/student.css; Defter
 * temasında (defter.css) çubuk koyu defter kapağı gibi görünür, marka el yazısıyla yazılır.
 *
 * @var array $currentUser
 */
$topbarUri = rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
$topbarBase = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
if ($topbarBase !== '/' && $topbarBase !== '.' && str_starts_with($topbarUri, $topbarBase)) {
    $topbarUri = substr($topbarUri, strlen($topbarBase));
}
$topbarPath = '/' . trim($topbarUri, '/');
$topbarIsCurrent = static fn (string $prefix): bool => $topbarPath === $prefix || str_starts_with($topbarPath, $prefix . '/');
// Hesap menüsü iki grup: hesap ayarları ve kırtasiye başvurusu (ayrı iş). Çıkış en altta.
$topbarMenuGroups = [
    [
        ['/account/university', 'icon-mortarboard', 'Üniversitem'],
        ['/account/email', 'icon-envelope', 'E-posta ayarları'],
    ],
    [
        ['/store-application', 'icon-shop-window', 'Kırtasiye başvurusu'],
    ],
];
$topbarMenuActive = false;
foreach (array_merge(...$topbarMenuGroups) as [$topbarHref]) {
    $topbarMenuActive = $topbarMenuActive || $topbarIsCurrent($topbarHref);
}
$topbarName = trim((string)($currentUser['first_name'] ?? ''));
$topbarFullName = trim($topbarName . ' ' . trim((string)($currentUser['last_name'] ?? '')));
// Avatar: adın ve soyadın baş harfleri (Türkçe büyük harf: i → İ).
$topbarInitial = static fn (string $word): string => mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], mb_substr($word, 0, 1)), 'UTF-8');
$topbarInitials = implode('', array_map($topbarInitial, array_slice(preg_split('/\s+/u', $topbarFullName, -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 2)));
?>
<header class="student-topbar">
    <a class="student-brand" href="<?= e(base_url('shop')) ?>" aria-label="CampusStock kampüs mağazası">
        <span class="student-brand-mark" aria-hidden="true"><i class="icon icon-journal-richtext"></i></span>
        <span class="student-brand-text">CampusStock<span class="student-brand-dot" aria-hidden="true">.</span></span>
    </a>
    <nav class="student-nav" aria-label="Öğrenci menüsü">
        <a class="btn btn-light border" href="<?= e(base_url('shop')) ?>"<?php if ($topbarIsCurrent('/shop')): ?> aria-current="page"<?php endif; ?>>
            <i class="icon icon-bag" aria-hidden="true"></i><span class="student-nav-label">Mağaza</span>
        </a>
        <a class="btn btn-light border" href="<?= e(base_url('account/orders')) ?>"<?php if ($topbarIsCurrent('/account/orders')): ?> aria-current="page"<?php endif; ?>>
            <i class="icon icon-receipt" aria-hidden="true"></i><span class="student-nav-label">Siparişlerim</span>
        </a>
        <div class="dropdown">
            <button class="btn btn-light border dropdown-toggle<?= $topbarMenuActive ? ' is-active' : '' ?>" type="button"
                    id="student-account-menu" data-ui-toggle="dropdown" aria-expanded="false">
                <i class="icon icon-person-circle" aria-hidden="true"></i><span class="visually-hidden">Hesap menüsü: </span><span class="student-nav-label"><?= e($topbarName !== '' ? $topbarName : 'Hesabım') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end student-menu" aria-labelledby="student-account-menu">
                <li class="student-menu-header">
                    <span class="student-menu-avatar" aria-hidden="true"><?= e($topbarInitials !== '' ? $topbarInitials : '?') ?></span>
                    <span class="student-menu-identity">
                        <strong class="student-menu-name"><?= e($topbarFullName !== '' ? $topbarFullName : 'Hesabım') ?></strong>
                        <?php if (!empty($currentUser['email'])): ?>
                            <small class="student-menu-email"><?= e($currentUser['email']) ?></small>
                        <?php endif; ?>
                    </span>
                </li>
                <?php foreach ($topbarMenuGroups as $topbarGroup): ?>
                    <li><hr class="dropdown-divider"></li>
                    <?php foreach ($topbarGroup as [$topbarHref, $topbarIcon, $topbarLabel]): ?>
                        <li>
                            <?php if ($topbarIsCurrent($topbarHref)): ?>
                                <a class="dropdown-item active" href="<?= e(base_url(ltrim($topbarHref, '/'))) ?>" aria-current="page">
                            <?php else: ?>
                                <a class="dropdown-item" href="<?= e(base_url(ltrim($topbarHref, '/'))) ?>">
                            <?php endif; ?>
                                <i class="icon <?= e($topbarIcon) ?>" aria-hidden="true"></i><?= e($topbarLabel) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                <?php endforeach; ?>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <?php $logoutButtonClass = 'dropdown-item student-menu-logout'; $logoutLabel = 'Çıkış yap'; $logoutFormClass = 'm-0'; include __DIR__ . '/logout-form.php'; ?>
                </li>
            </ul>
        </div>
    </nav>
</header>
