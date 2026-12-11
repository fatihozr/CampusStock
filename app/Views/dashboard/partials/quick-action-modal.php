<?php declare(strict_types=1); ?>
<div class="modal fade" id="quickActionModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 500px;">
        <div class="modal-content ds-card border-0">
            <div class="modal-header border-bottom py-3" style="background: var(--c-primary-subtle);">
                <h5 class="modal-title fw-bold fs-6 text-primary"><i class="bi bi-lightning-charge-fill me-2"></i>Hızlı İşlem Menüsü</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body p-4">
                <div class="list-group list-group-flush fs-7 gap-2">
                    <a href="<?= base_url('products/create') ?>" class="list-group-item list-group-item-action d-flex align-items-center p-3 rounded-3 shadow-sm border mb-2" style="transition: var(--trans-fast);">
                        <div class="ds-avatar me-3" style="background: var(--c-primary-subtle); color: var(--c-primary);"><i class="bi bi-cart-plus"></i></div>
                        <div>
                            <strong class="d-block text-dark fs-6">Yeni Ürün Ekle</strong>
                            <small class="text-muted">Kırtasiye kataloğuna ürün ekleyin</small>
                        </div>
                    </a>
                    <a href="<?= base_url('products/movements') ?>" class="list-group-item list-group-item-action d-flex align-items-center p-3 rounded-3 shadow-sm border" style="transition: var(--trans-fast);">
                        <div class="ds-avatar me-3" style="background: var(--c-success-subtle); color: var(--c-success);"><i class="bi bi-arrow-left-right"></i></div>
                        <div>
                            <strong class="d-block text-dark fs-6">Stok Hareketleri</strong>
                            <small class="text-muted">Ürün giriş ve çıkış kayıtlarını görüntüleyin</small>
                        </div>
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
