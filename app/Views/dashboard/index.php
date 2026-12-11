<?php

declare(strict_types=1);

use App\Helpers\Auth;

$pageModules = ['js/dashboard.js'];
include dirname(__DIR__) . '/partials/header.php';
?>
<?php include dirname(__DIR__) . '/partials/navbar.php'; ?>

<div class="app-wrapper">
    <!-- Sidebar Partial -->
    <?php include dirname(__DIR__) . '/partials/sidebar.php'; ?>

    <!-- Main Content Area -->
    <main class="main-content">
        <div class="container-fluid p-0">

            <!-- Page Title & Header Actions -->
            <div class="d-md-flex align-items-center justify-content-between mb-4 fade-up delay-1">
                <div>
                    <h4 class="fw-bold mb-1 text-dark" style="letter-spacing: -0.5px;">
                        Günaydın 👋
                    </h4>
                    <p class="text-muted mb-0 fs-7">Kırtasiye stok ve siparişlerine genel bakış</p>
                </div>
                <?php if (Auth::canWriteManagementData()): ?>
                <div class="mt-3 mt-md-0 d-flex gap-2">
                    <button class="ds-btn ds-btn-primary hover-lift shadow-sm" data-bs-toggle="modal" data-bs-target="#quickActionModal">
                        <i class="bi bi-lightning-charge-fill"></i> Hızlı İşlem
                    </button>
                </div>
                <?php endif; ?>
            </div>

            <?php include __DIR__ . '/partials/kpi-cards.php'; ?>

            <!-- Dashboard Charts Row -->
            <div class="row g-4 mb-4">
                <!-- Monthly Trend Chart -->
                <div class="col-12 col-lg-8 fade-up delay-2">
                    <div class="ds-card h-100">
                        <div class="ds-card-header">
                            <h6 class="ds-card-title"><i class="bi bi-graph-up me-2 text-primary"></i> Aylık Stok Hareketleri</h6>
                        </div>
                        <div class="ds-card-body">
                            <div style="position: relative; height:250px; width:100%">
                                <canvas id="trendChart" data-labels="<?= e((string)json_encode($chartTrendLabels ?? [])) ?>" data-values="<?= e((string)json_encode($chartTrendData ?? [])) ?>"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
                <!-- Product Categories Chart -->
                <div class="col-12 col-lg-4 fade-up delay-3">
                    <div class="ds-card h-100">
                        <div class="ds-card-header">
                            <h6 class="ds-card-title"><i class="bi bi-pie-chart-fill me-2 text-success"></i> Kategorilere Göre Dağılım</h6>
                        </div>
                        <div class="ds-card-body d-flex align-items-center justify-content-center">
                            <div style="position: relative; height:250px; width:100%">
                                <canvas id="categoryChart" data-labels="<?= e((string)json_encode($chartCategoryLabels ?? [])) ?>" data-values="<?= e((string)json_encode($chartCategoryData ?? [])) ?>"></canvas>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Content Split: Recent Activity & Critical Stocks -->
            <div class="row g-4 mb-4">
                <?php include __DIR__ . '/partials/recent-movements.php'; ?>

                <?php include __DIR__ . '/partials/critical-stocks.php'; ?>
            </div>

        </div>
    </main>
</div>

<?php if (Auth::canWriteManagementData()): ?>
<?php include __DIR__ . '/partials/quick-action-modal.php'; ?>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
