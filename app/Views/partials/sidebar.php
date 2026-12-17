<?php

declare(strict_types=1);

use App\Helpers\Auth;
use App\Models\Product;
use App\Models\ReturnRequest;

/*
 * Yönetim paneli kenar menüsü (Genel Admin ve KAdmin). Öğrencinin kenar menüsü yoktur; öğrenci
 * sayfaları partials/student-topbar.php üst çubuğunu kullanır (partials/page-start.php).
 */
$currentUri = rawurldecode((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
$scriptName = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
if ($scriptName !== '/' && str_starts_with($currentUri, $scriptName)) {
    $currentUri = substr($currentUri, strlen($scriptName));
}
$currentPath = '/' . trim($currentUri, '/');
$queryString = $_SERVER['QUERY_STRING'] ?? '';
$isManager = Auth::hasRole(['admin', 'kadmin']);
$isGeneralAdmin = Auth::hasRole('admin');
$isStoreAdmin = Auth::hasRole('kadmin');
$requestedStoreId = array_key_exists('store_id', $_GET) ? (int)$_GET['store_id'] : null;
$storeId = $isStoreAdmin ? Auth::resolveStoreId($requestedStoreId) : null;
$storeQuery = $isStoreAdmin && $storeId !== null ? '?store_id=' . $storeId : '';
$criticalCount = $isManager && (!$isStoreAdmin || $storeId !== null)
    ? (new Product())->getCriticalStockCount($storeId)
    : 0;
$returnsCount = $isManager && (!$isStoreAdmin || $storeId !== null)
    ? count(array_filter((new ReturnRequest())->getAll($storeId), fn(array $r): bool => ($r['status'] ?? null) === \App\Enums\ReturnStatus::Requested->value))
    : 0;
?>
<aside id="sidebar" aria-label="Yönetim menüsü">
    <div class="sidebar-brand">
        <div class="sidebar-brand-icon"><i class="bi bi-book-half"></i></div>
        <div class="sidebar-brand-text">
            <div class="sidebar-brand-title">CAMPUSSTOCK</div>
            <div class="sidebar-brand-subtitle">Yönetim Paneli</div>
        </div>
        <!-- Telefonda açılan menüyü kapatır; geniş ekranda gizlidir -->
        <button type="button" class="header-btn d-lg-none ms-auto" id="sidebarClose" aria-label="Menüyü kapat">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </div>

    <div class="sidebar-content py-2" style="overflow-y: auto; height: calc(100vh - 75px);">
        <ul class="sidebar-nav">
            <?php if ($isManager): ?>
            <li class="nav-header"><?= $isGeneralAdmin ? 'Genel Yönetim' : 'Kırtasiye Yönetimi' ?></li>
            <li class="nav-item">
                <a href="<?= e(base_url('dashboard')) ?>" class="nav-link <?= ($currentPath === '/' || $currentPath === '/dashboard') ? 'active' : '' ?>">
                    <i class="bi bi-speedometer2"></i><span>Kontrol Paneli</span>
                </a>
            </li>

            <li class="nav-header">Siparişler & İadeler</li>
            <li class="nav-item">
                <a href="<?= e(base_url('orders' . $storeQuery)) ?>" class="nav-link <?= (str_starts_with($currentPath, '/orders') && $currentPath !== '/orders/pickup') ? 'active' : '' ?>">
                    <i class="bi bi-receipt"></i><span>Siparişler</span>
                </a>
            </li>
            <?php if ($isStoreAdmin): ?>
            <li class="nav-item">
                <a href="<?= e(base_url('orders/pickup')) ?>" class="nav-link <?= $currentPath === '/orders/pickup' ? 'active' : '' ?>">
                    <i class="bi bi-upc-scan"></i><span>Teslim Kodu</span>
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <a href="<?= e(base_url('returns' . $storeQuery)) ?>" class="nav-link <?= str_starts_with($currentPath, '/returns') ? 'active' : '' ?> d-flex justify-content-between">
                    <span class="nav-label"><i class="bi bi-arrow-return-left me-2"></i><span>İade Talepleri</span></span>
                    <?php if ($returnsCount > 0): ?><span class="ds-badge ds-badge-warning"><?= $returnsCount ?></span><?php endif; ?>
                </a>
            </li>

            <li class="nav-header">Kırtasiye Stoğu</li>
            <li class="nav-item">
                <a href="<?= e(base_url('products' . $storeQuery)) ?>" class="nav-link <?= (str_starts_with($currentPath, '/products') && !str_contains($currentPath, '/movements') && !str_contains($queryString, 'tab=critical')) ? 'active' : '' ?>">
                    <i class="bi bi-boxes"></i><span>Kırtasiye Ürünleri</span>
                </a>
            </li>
            <?php if ($isGeneralAdmin): ?>
            <li class="nav-item">
                <a href="<?= e(base_url('categories')) ?>" class="nav-link <?= str_starts_with($currentPath, '/categories') ? 'active' : '' ?>">
                    <i class="bi bi-bookmark"></i><span>Kategoriler</span>
                </a>
            </li>
            <?php endif; ?>
            <li class="nav-item">
                <a href="<?= e(base_url('products/movements' . $storeQuery)) ?>" class="nav-link <?= str_starts_with($currentPath, '/products/movements') ? 'active' : '' ?>">
                    <i class="bi bi-arrow-left-right"></i><span>Stok Hareketleri</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= e(base_url('products?tab=critical' . ($storeId !== null ? '&store_id=' . $storeId : ''))) ?>" class="nav-link <?= (str_starts_with($currentPath, '/products') && str_contains($queryString, 'tab=critical')) ? 'active' : '' ?> d-flex justify-content-between">
                    <span class="nav-label"><i class="bi bi-exclamation-triangle me-2"></i><span>Kritik Stoklar</span></span>
                    <?php if ($criticalCount > 0): ?><span class="ds-badge ds-badge-danger"><?= $criticalCount ?></span><?php endif; ?>
                </a>
            </li>

                <?php if ($isGeneralAdmin): ?>
                <li class="nav-header">Kampüs & Yönetim</li>
                <li class="nav-item">
                    <a href="<?= e(base_url('stores')) ?>" class="nav-link <?= str_starts_with($currentPath, '/stores') ? 'active' : '' ?>">
                        <i class="bi bi-shop"></i><span>Üniversite & Kırtasiyeler</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= e(base_url('store-applications')) ?>" class="nav-link <?= str_starts_with($currentPath, '/store-applications') ? 'active' : '' ?>">
                        <i class="bi bi-envelope-paper"></i><span>Kırtasiye Başvuruları</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= e(base_url('customers')) ?>" class="nav-link <?= str_starts_with($currentPath, '/customers') ? 'active' : '' ?>">
                        <i class="bi bi-people"></i><span>Üyeler</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= e(base_url('users')) ?>" class="nav-link <?= str_starts_with($currentPath, '/users') ? 'active' : '' ?>">
                        <i class="bi bi-shield-lock"></i><span>Yöneticiler & Roller</span>
                    </a>
                </li>
                <?php endif; ?>

            <li class="nav-header">Raporlama</li>
            <li class="nav-item">
                <a href="<?= e(base_url('reports' . $storeQuery)) ?>" class="nav-link <?= str_starts_with($currentPath, '/reports') ? 'active' : '' ?>">
                    <i class="bi bi-bar-chart-line"></i><span>Raporlar</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </div>
</aside>
<!-- Telefonda menü açıkken sayfayı karartır; dokununca menü kapanır -->
<div class="sidebar-backdrop" id="sidebarBackdrop" hidden></div>
