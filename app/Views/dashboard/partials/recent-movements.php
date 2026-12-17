<?php declare(strict_types=1); ?>
                <!-- Son stok hareketleri (sol sütun) -->
                <div class="col-12 col-lg-8 fade-up delay-3">
                    <div class="ds-card h-100">
                        <div class="ds-card-header">
                            <h6 class="ds-card-title"><i class="bi bi-activity me-2 text-secondary"></i> Son Stok Hareketleri</h6>
                            <a href="<?= e(base_url('products/movements')) ?>" class="ds-btn ds-btn-secondary ds-btn-sm">
                                Tümünü Gör
                            </a>
                        </div>
                        <div class="ds-table-container">
                            <table class="ds-table">
                                <thead>
                                    <tr>
                                        <th>İşlem</th>
                                        <th>Ürün / Açıklama</th>
                                        <th>Miktar</th>
                                        <th>Tarih</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($recentActivities)): ?>
                                        <?php foreach ($recentActivities as $act): ?>
                                            <tr>
                                                <td>
                                                    <?php if($act['type'] === 'in'): ?>
                                                        <span class="ds-badge ds-badge-success"><i class="bi bi-arrow-up" aria-hidden="true"></i> Giriş</span>
                                                    <?php else: ?>
                                                        <span class="ds-badge ds-badge-danger"><i class="bi bi-arrow-down" aria-hidden="true"></i> Çıkış</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="fw-bold text-dark fs-7">
                                                        <i class="bi bi-journal-text text-primary me-1" aria-hidden="true"></i><?= e($act['product_name'] ?? '—') ?>
                                                    </div>
                                                    <div class="text-muted fs-8 mt-1">
                                                        <?= e($act['description'] ?? '—') ?>
                                                    </div>
                                                </td>
                                                <td class="fw-bold <?= $act['type'] === 'in' ? 'text-success' : 'text-danger' ?>">
                                                    <?= e($act['quantity']) ?>
                                                </td>
                                                <td class="text-muted fs-8">
                                                    <?php if (!empty($act['created_at'])): ?>
                                                    <?= date('d.m.Y', strtotime($act['created_at'])) ?><br>
                                                    <small><?= date('H:i', strtotime($act['created_at'])) ?></small>
                                                    <?php else: ?>—<?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="4">
                                                <div class="empty-state py-4">
                                                    <div class="empty-state-icon" aria-hidden="true"><i class="bi bi-clipboard"></i></div>
                                                    <h5>Hareket Bulunmuyor</h5>
                                                    <p>Sistemde kayıtlı herhangi bir stok girişi veya çıkışı yok.</p>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
