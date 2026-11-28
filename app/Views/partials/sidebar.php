<?php
use App\Helpers\Auth;
use App\Models\Product;
use App\Models\ReturnRequest;

$currentUri = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$scriptName = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? ''));
if ($scriptName !== '/' && str_starts_with($currentUri, $scriptName)) {
    $currentUri = substr($currentUri, strlen($scriptName));
}
$currentPath = '/' . trim($currentUri, '/');
$queryString = $_SERVER['QUERY_STRING'] ?? '';
$isStudent = Auth::hasRole('uye');
$isManager = Auth::hasRole(['admin', 'kadmin']);
$isGeneralAdmin = Auth::hasRole('admin');
$storeId = Auth::hasRole('kadmin') ? (int)(Auth::user()['kirtasiye_id'] ?? 0) : null;
$criticalCount = $isManager ? (new Product())->getCriticalStockCount($storeId) : 0;
$returnsCount = $isManager ? count((new ReturnRequest())->getAll($storeId)) : 0;
?>
<aside id="sidebar">
    <div class="sidebar-brand">
        <div class="sidebar-brand-icon"><i class="bi bi-book-half"></i></div>
        <div class="sidebar-brand-text">
            <div class="sidebar-brand-title">CAMPUSSTOCK</div>
            <div class="sidebar-brand-subtitle"><?= $isStudent ? 'Öğrenci Alanı' : 'Yönetim Paneli' ?></div>
        </div>
    </div>

    <div class="sidebar-content py-2" style="overflow-y: auto; height: calc(100vh - 75px);">
        <ul class="sidebar-nav">
            <?php if ($isStudent): ?>
                <li class="nav-header">Öğrenci</li>
                <li class="nav-item">
                    <a href="<?= base_url('dashboard') ?>" class="nav-link <?= ($currentPath === '/' || $currentPath === '/dashboard') ? 'active' : '' ?>">
                        <i class="bi bi-speedometer2"></i><span>Kontrol Paneli</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= base_url('shop') ?>" class="nav-link <?= str_starts_with($currentPath, '/shop') ? 'active' : '' ?>">
                        <i class="bi bi-shop"></i><span>Kırtasiye Mağazası</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= base_url('account/orders') ?>" class="nav-link <?= str_starts_with($currentPath, '/account/orders') ? 'active' : '' ?>">
                        <i class="bi bi-receipt"></i><span>Siparişlerim</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= base_url('account/university') ?>" class="nav-link <?= str_starts_with($currentPath, '/account/university') ? 'active' : '' ?>">
                        <i class="bi bi-mortarboard"></i><span>Üniversitem</span>
                    </a>
                </li>
            <?php elseif ($isManager): ?>
            <li class="nav-header">Operasyon Merkezi</li>
            <li class="nav-item">
                <a href="<?= base_url('dashboard') ?>" class="nav-link <?= ($currentPath === '/' || $currentPath === '/dashboard') ? 'active' : '' ?>">
                    <i class="bi bi-speedometer2"></i><span>Kontrol Paneli</span>
                </a>
            </li>

            <li class="nav-header">Siparişler & İadeler</li>
            <li class="nav-item">
                <a href="<?= base_url('sales') ?>" class="nav-link <?= str_starts_with($currentPath, '/sales') ? 'active' : '' ?>">
                    <i class="bi bi-receipt"></i><span>Siparişler & Satışlar</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= base_url('returns') ?>" class="nav-link <?= str_starts_with($currentPath, '/returns') ? 'active' : '' ?> d-flex justify-content-between">
                    <span><i class="bi bi-arrow-return-left me-2"></i>İade Talepleri</span>
                    <?php if ($returnsCount > 0): ?><span class="ds-badge ds-badge-warning"><?= $returnsCount ?></span><?php endif; ?>
                </a>
            </li>

            <li class="nav-header">Kırtasiye Stoğu</li>
            <li class="nav-item">
                <a href="<?= base_url('products') ?>" class="nav-link <?= (str_starts_with($currentPath, '/products') && !str_contains($currentPath, '/movements') && !str_contains($queryString, 'tab=critical')) ? 'active' : '' ?>">
                    <i class="bi bi-boxes"></i><span>Kırtasiye Ürünleri</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= base_url('categories') ?>" class="nav-link <?= str_starts_with($currentPath, '/categories') ? 'active' : '' ?>">
                    <i class="bi bi-bookmark"></i><span>Kategoriler</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= base_url('products/movements') ?>" class="nav-link <?= str_starts_with($currentPath, '/products/movements') ? 'active' : '' ?>">
                    <i class="bi bi-arrow-left-right"></i><span>Stok Hareketleri</span>
                </a>
            </li>
            <li class="nav-item">
                <a href="<?= base_url('products?tab=critical') ?>" class="nav-link <?= (str_starts_with($currentPath, '/products') && str_contains($queryString, 'tab=critical')) ? 'active' : '' ?> d-flex justify-content-between">
                    <span><i class="bi bi-exclamation-triangle me-2"></i>Kritik Stoklar</span>
                    <?php if ($criticalCount > 0): ?><span class="ds-badge ds-badge-danger"><?= $criticalCount ?></span><?php endif; ?>
                </a>
            </li>

                <?php if ($isGeneralAdmin): ?>
                <li class="nav-header">Kampüs & Yönetim</li>
                <li class="nav-item">
                    <a href="<?= base_url('stores') ?>" class="nav-link <?= str_starts_with($currentPath, '/stores') ? 'active' : '' ?>">
                        <i class="bi bi-shop"></i><span>Üniversite & Kırtasiyeler</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= base_url('customers') ?>" class="nav-link <?= str_starts_with($currentPath, '/customers') ? 'active' : '' ?>">
                        <i class="bi bi-people"></i><span>Üyeler & Müşteriler</span>
                    </a>
                </li>
                <li class="nav-item">
                    <a href="<?= base_url('users') ?>" class="nav-link <?= str_starts_with($currentPath, '/users') ? 'active' : '' ?>">
                        <i class="bi bi-shield-lock"></i><span>Yöneticiler & Roller</span>
                    </a>
                </li>
                <?php endif; ?>

            <li class="nav-header">Raporlama</li>
            <li class="nav-item">
                <a href="<?= base_url('reports') ?>" class="nav-link <?= str_starts_with($currentPath, '/reports') ? 'active' : '' ?>">
                    <i class="bi bi-bar-chart-line"></i><span>Raporlar</span>
                </a>
            </li>
            <?php endif; ?>
        </ul>
    </div>
</aside>
