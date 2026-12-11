<?php

declare(strict_types=1);

use App\Helpers\Auth;

$pageModules = Auth::isAdmin() ? ['js/users.js'] : [];
include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <!-- Sidebar Partial -->
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <!-- Main Content Area -->
    <main class="main-content">
        <div class="container-fluid p-0">

            <!-- Flash Messages -->
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success alert-dismissible fade show d-flex align-items-center gap-2 p-3 mb-4 border-0 rounded-3 shadow-sm" role="alert">
                    <i class="bi bi-check-circle-fill fs-4 text-success flex-shrink-0"></i>
                    <div><?= e($flashSuccess) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>
            <?php if (!Auth::isAdmin()): ?>
                <span class="text-muted">Salt okunur</span>
            <?php endif; ?>

            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger alert-dismissible fade show d-flex align-items-center gap-2 p-3 mb-4 border-0 rounded-3 shadow-sm" role="alert">
                    <i class="bi bi-exclamation-triangle-fill fs-4 text-danger flex-shrink-0"></i>
                    <div><?= e($flashError) ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Kapat"></button>
                </div>
            <?php endif; ?>

            <!-- Page Title & Header Actions -->
            <div class="d-md-flex align-items-center justify-content-between mb-4">
                <div>
                    <h4 class="fw-bold mb-1 text-dark">Kullanıcı ve Rol Yönetimi (RBAC)</h4>
                    <p class="text-muted mb-0 fs-7">Kullanıcı Hesapları, Rol Tanımları ve Modül Yetki Matrisi</p>
                </div>
                <?php if (Auth::isAdmin()): ?>
                <div class="mt-3 mt-md-0 d-flex gap-2">
                    <button class="btn btn-primary btn-sm rounded-2 d-flex align-items-center gap-1" data-bs-toggle="modal" data-bs-target="#userFormModal">
                        <i class="bi bi-person-plus"></i> Yeni Kullanıcı Hesabı Ekle
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <!-- Tab Navigation Bar -->
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-header bg-white pt-3 pb-0 border-bottom-0">
                    <ul class="nav nav-tabs card-header-tabs border-bottom-0" id="userTabs" role="tablist">
                        <li class="nav-item">
                            <button class="nav-link <?= ($activeTab === 'users') ? 'active fw-bold' : '' ?>" id="users-tab" data-bs-toggle="tab" data-bs-target="#users-pane" type="button">
                                <i class="bi bi-person-workspace text-primary me-1"></i> Kullanıcı Hesapları (<?= count($usersList) ?>)
                            </button>
                        </li>
                        <li class="nav-item">
                            <button class="nav-link <?= ($activeTab === 'roles') ? 'active fw-bold' : '' ?>" id="roles-tab" data-bs-toggle="tab" data-bs-target="#roles-pane" type="button">
                                <i class="bi bi-shield-check text-success me-1"></i> Rol ve Yetki Matrisi (<?= count($rolesList) ?> Rol)
                            </button>
                        </li>
                    </ul>
                </div>

                <div class="card-body p-0">
                    <div class="tab-content" id="userTabContent">
                        
                        <!-- TAB 1: KULLANICI HESAPLARI -->
                        <?php include __DIR__ . '/partials/users-table.php'; ?>

                        <!-- TAB 2: ROL VE YETKİ MATRİSİ -->
                        <?php include __DIR__ . '/partials/roles-matrix.php'; ?>

                    </div>
                </div>
            </div>

        </div>
    </main>
</div>

<?php if (Auth::isAdmin()): ?>
<?php include __DIR__ . '/partials/user-form-modal.php'; ?>
<?php include __DIR__ . '/partials/delete-user-modal.php'; ?>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
