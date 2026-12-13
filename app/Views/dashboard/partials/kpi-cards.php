<?php declare(strict_types=1); ?>
            <!-- Özet kartları -->
            <div class="row g-3 mb-4">
                <!-- 1. Toplam Stok Kalemi -->
                <div class="col-12 col-sm-6 col-lg-3 fade-up delay-1">
                    <a href="<?= e(base_url('products')) ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100 hover-lift">
                            <div class="ds-card-body d-flex flex-column h-100 justify-content-between">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-primary-subtle); color: var(--c-primary);">
                                        ✏️
                                    </div>
                                    <div class="ds-stat-info">
                                        <p>Toplam Ürün Çeşidi</p>
                                        <h3 class="counter-up" data-count="<?= (int)($stats['total_stock_items'] ?? 0) ?>">0</h3>
                                    </div>
                                </div>
                                <div class="ds-stat-trend text-success mt-3">
                                    <i class="bi bi-arrow-up-right"></i> Sistemde Aktif
                                </div>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 2. Kritik Stok Uyarısı -->
                <div class="col-12 col-sm-6 col-lg-3 fade-up delay-2">
                    <a href="<?= e(base_url('products?tab=critical')) ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100 hover-lift">
                            <div class="ds-card-body d-flex flex-column h-100 justify-content-between">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-danger-subtle); color: var(--c-danger);">
                                        ⚠️
                                    </div>
                                    <div class="ds-stat-info">
                                        <p>Kritik Stok Uyarısı</p>
                                        <h3 class="text-danger counter-up" data-count="<?= (int)($stats['critical_stock'] ?? 0) ?>">0</h3>
                                    </div>
                                </div>
                                <div class="ds-stat-trend text-danger mt-3">
                                    Tedarik Edilmesi Gereken
                                </div>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 3. Üyeler -->
                <div class="col-12 col-sm-6 col-lg-3 fade-up delay-3">
                    <a href="<?= e(base_url('customers')) ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100 hover-lift">
                            <div class="ds-card-body d-flex flex-column h-100 justify-content-between">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-info-subtle); color: var(--c-info);">
                                        👥
                                    </div>
                                    <div class="ds-stat-info">
                                        <p>Üyeler</p>
                                        <h3 class="counter-up" data-count="<?= (int)($stats['member_count'] ?? 0) ?>">0</h3>
                                    </div>
                                </div>
                                <div class="ds-stat-trend text-muted mt-3">
                                    Kayıtlı öğrenciler
                                </div>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- 4. Bugünkü siparişler -->
                <div class="col-12 col-sm-6 col-lg-3 fade-up delay-4">
                    <a href="<?= e(base_url('orders')) ?>" class="text-decoration-none d-block h-100">
                        <div class="ds-card h-100 hover-lift">
                            <div class="ds-card-body d-flex flex-column h-100 justify-content-between">
                                <div class="ds-stat-card">
                                    <div class="ds-stat-icon" style="background: var(--c-warning-subtle); color: var(--c-warning);">
                                        🧾
                                    </div>
                                    <div class="ds-stat-info">
                                        <p>Bugünkü siparişler</p>
                                        <h3 class="counter-up" data-count="<?= e((string)(int)($stats['daily_order_count'] ?? 0)) ?>">0</h3>
                                    </div>
                                </div>
                                <div class="ds-stat-trend text-success mt-3">
                                    İptal edilenler hariç · <?= e(number_format((float)($stats['daily_revenue'] ?? 0), 2, ',', '.')) ?> ₺
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            </div>
