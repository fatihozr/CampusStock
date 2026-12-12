<?php

declare(strict_types=1);

/**
 * Öğrenci sayfalarının üst çubuğu: mağaza, ürün detayı, siparişler, üniversite, e-posta ve kırtasiye
 * başvurusu. Öğrencinin ayrı bir panosu ve kenar menüsü yoktur; başlangıç sayfası mağazadır
 * (Auth::homePath). Sağda Mağaza ve Siparişlerim düğmeleri, hesap menüsünde üniversite, başvuru,
 * e-posta ve çıkış vardır. Telefonda düğme metinleri gizlenir ama ekran okuyucu için durur.
 * Bulunulan sayfa aria-current="page" ile işaretlenir. Stil public/assets/css/student.css.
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
$topbarMenu = [
    ['/account/university', 'bi-mortarboard', 'Üniversitem'],
    ['/store-application', 'bi-shop-window', 'Kırtasiye başvurusu'],
    ['/account/email', 'bi-envelope', 'E-posta ayarları'],
];
$topbarMenuActive = false;
foreach ($topbarMenu as [$topbarHref]) {
    $topbarMenuActive = $topbarMenuActive || $topbarIsCurrent($topbarHref);
}
$topbarName = trim((string)($currentUser['first_name'] ?? ''));
?>
<header class="student-topbar">
    <a class="student-brand" href="<?= e(base_url('shop')) ?>" aria-label="CampusStock kampüs mağazası">
        <span class="student-brand-mark" aria-hidden="true"><i class="bi bi-journal-richtext"></i></span>
        <span>CampusStock</span>
    </a>
    <nav class="student-nav" aria-label="Öğrenci menüsü">
        <a class="btn btn-light border" href="<?= e(base_url('shop')) ?>"<?php if ($topbarIsCurrent('/shop')): ?> aria-current="page"<?php endif; ?>>
            <i class="bi bi-bag" aria-hidden="true"></i><span class="student-nav-label">Mağaza</span>
        </a>
        <a class="btn btn-light border" href="<?= e(base_url('account/orders')) ?>"<?php if ($topbarIsCurrent('/account/orders')): ?> aria-current="page"<?php endif; ?>>
            <i class="bi bi-receipt" aria-hidden="true"></i><span class="student-nav-label">Siparişlerim</span>
        </a>
        <div class="dropdown">
            <button class="btn btn-light border dropdown-toggle<?= $topbarMenuActive ? ' is-active' : '' ?>" type="button"
                    id="student-account-menu" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="bi bi-person-circle" aria-hidden="true"></i><span class="visually-hidden">Hesap menüsü: </span><span class="student-nav-label"><?= e($topbarName !== '' ? $topbarName : 'Hesabım') ?></span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm" aria-labelledby="student-account-menu">
                <?php if (!empty($currentUser['email'])): ?>
                    <li><span class="dropdown-item-text small text-muted"><?= e($currentUser['email']) ?></span></li>
                    <li><hr class="dropdown-divider"></li>
                <?php endif; ?>
                <?php foreach ($topbarMenu as [$topbarHref, $topbarIcon, $topbarLabel]): ?>
                    <li>
                        <?php if ($topbarIsCurrent($topbarHref)): ?>
                            <a class="dropdown-item active" href="<?= e(base_url(ltrim($topbarHref, '/'))) ?>" aria-current="page">
                        <?php else: ?>
                            <a class="dropdown-item" href="<?= e(base_url(ltrim($topbarHref, '/'))) ?>">
                        <?php endif; ?>
                            <i class="bi <?= e($topbarIcon) ?> me-2" aria-hidden="true"></i><?= e($topbarLabel) ?>
                        </a>
                    </li>
                <?php endforeach; ?>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <?php $logoutButtonClass = 'dropdown-item text-danger'; $logoutLabel = 'Çıkış yap'; $logoutFormClass = 'm-0'; include __DIR__ . '/logout-form.php'; ?>
                </li>
            </ul>
        </div>
    </nav>
</header>
