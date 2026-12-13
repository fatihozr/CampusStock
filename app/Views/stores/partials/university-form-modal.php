<?php declare(strict_types=1); ?>
<!-- Üniversite ekleme/düzenleme penceresi (catalog.js düzenlemede doldurur) -->
<div class="modal fade" id="universityFormModal" tabindex="-1" aria-hidden="true" aria-labelledby="universityFormTitle" data-catalog-modal>
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= e(base_url('universities/store')) ?>" method="POST" class="modal-content ds-card border-0" data-create-action="<?= e(base_url('universities/store')) ?>" data-update-action="<?= e(base_url('universities/update')) ?>">
            <?= \App\Helpers\Csrf::field() ?>
            <input type="hidden" name="id" data-field="id" value="">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="universityFormTitle" data-modal-title data-create-title="Yeni Üniversite Ekle" data-edit-title="Üniversiteyi Düzenle">Yeni Üniversite Ekle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="universityName" class="ds-label">Üniversite Adı *</label>
                    <input type="text" id="universityName" name="name" data-field="name" class="ds-input" required maxlength="150" placeholder="Örn: Yıldız Teknik Üniversitesi">
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label for="universityCity" class="ds-label">İl *</label>
                        <input type="text" id="universityCity" name="city" data-field="city" class="ds-input" required maxlength="60" placeholder="İstanbul">
                    </div>
                    <div class="col-6">
                        <label for="universityPhone" class="ds-label">Telefon</label>
                        <input type="text" id="universityPhone" name="phone" data-field="phone" class="ds-input" maxlength="30" placeholder="0212 383 00 00">
                    </div>
                </div>
                <div class="mb-0">
                    <label for="universityAddress" class="ds-label">Adres</label>
                    <input type="text" id="universityAddress" name="address" data-field="address" class="ds-input" maxlength="255" placeholder="Davutpaşa Kampüsü, Esenler">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="ds-btn ds-btn-outline" data-bs-dismiss="modal">İptal</button>
                <button type="submit" class="ds-btn ds-btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>
