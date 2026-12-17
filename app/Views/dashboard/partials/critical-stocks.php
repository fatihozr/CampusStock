<?php declare(strict_types=1); ?>
                <!-- Kritik stoklar (sağ sütun) -->
                <div class="col-12 col-lg-4 fade-up delay-4">
                    <div class="ds-card h-100">
                        <div class="ds-card-header ds-card-header--danger">
                            <h6 class="ds-card-title text-danger"><i class="bi bi-exclamation-triangle-fill me-2"></i> Kritik Stoklar</h6>
                        </div>
                        <div class="ds-card-body p-0">
                            <ul class="list-group list-group-flush">
                                <?php if (!empty($criticalStocks)): ?>
                                    <?php foreach($criticalStocks as $stock): ?>
                                        <li class="list-group-item px-4 py-3 border-bottom border-light">
                                            <div class="d-flex justify-content-between align-items-center mb-2">
                                                <div class="fw-bold text-dark fs-7">
                                                    <i class="bi bi-box-seam text-primary me-1" aria-hidden="true"></i><?= e($stock['name']) ?>
                                                </div>
                                                <span class="ds-badge ds-badge-danger">Kritik</span>
                                            </div>
                                            <div class="d-flex justify-content-between fs-8 text-muted mb-1">
                                                <span>Stok: <?= e((string)$stock['current_stock']) ?></span>
                                                <span>Eşik: <?= e((string)$criticalThreshold) ?></span>
                                            </div>
                                            <div class="ds-progress">
                                                <?php $pct = ($stock['current_stock'] / max(1, (int)$criticalThreshold)) * 100; ?>
                                                <div class="ds-progress-bar bg-danger" style="width: <?= e((string)min(100, $pct)) ?>%"></div>
                                            </div>
                                        </li>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <li class="list-group-item p-0 border-0">
                                        <div class="empty-state py-5">
                                            <div class="empty-state-icon text-success" aria-hidden="true"><i class="bi bi-check-circle"></i></div>
                                            <h6 class="text-success fw-bold">Tüm Stoklar Yeterli</h6>
                                            <p class="mb-0 fs-8 text-muted">Kritik seviyeye düşen ürün yok.</p>
                                        </div>
                                    </li>
                                <?php endif; ?>
                            </ul>
                        </div>
                    </div>
                </div>
