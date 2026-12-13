<?php declare(strict_types=1); ?>
<!-- Kırtasiye şubesi ekleme/düzenleme penceresi (catalog.js düzenlemede doldurur) -->
<div class="modal fade" id="storeFormModal" tabindex="-1" aria-hidden="true" aria-labelledby="storeFormTitle" data-catalog-modal>
    <div class="modal-dialog modal-dialog-centered">
        <form action="<?= e(base_url('stores/store')) ?>" method="POST" class="modal-content ds-card border-0" data-create-action="<?= e(base_url('stores/store')) ?>" data-update-action="<?= e(base_url('stores/update')) ?>">
            <?= \App\Helpers\Csrf::field() ?>
            <input type="hidden" name="id" data-field="id" value="">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="storeFormTitle" data-modal-title data-create-title="Yeni Kırtasiye Şubesi Ekle" data-edit-title="Kırtasiye Şubesini Düzenle">Yeni Kırtasiye Şubesi Ekle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="storeUniversity" class="ds-label">Bağlı Üniversite *</label>
                    <select id="storeUniversity" name="university_id" data-field="university_id" data-default="" class="ds-select" required>
                        <option value="">Üniversite seçin</option>
                        <?php foreach ($universities as $u): ?>
                            <option value="<?= (int)$u['id'] ?>"><?= e($u['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label for="storeName" class="ds-label">Kırtasiye Adı *</label>
                    <input type="text" id="storeName" name="name" data-field="name" class="ds-input" required maxlength="150" placeholder="Örn: YTÜ Davutpaşa Kırtasiye">
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label for="storePhone" class="ds-label">Telefon</label>
                        <input type="text" id="storePhone" name="phone" data-field="phone" class="ds-input" maxlength="30" placeholder="0212 383 10 10">
                    </div>
                    <div class="col-6">
                        <label for="storeTaxNumber" class="ds-label">Vergi No</label>
                        <input type="text" id="storeTaxNumber" name="tax_number" data-field="tax_number" class="ds-input" maxlength="20" placeholder="1112223334">
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-6">
                        <label for="storeOpensAt" class="ds-label">Açılış Saati</label>
                        <input type="time" id="storeOpensAt" name="opens_at" data-field="opens_at" data-default="08:30" class="ds-input" value="08:30">
                    </div>
                    <div class="col-6">
                        <label for="storeClosesAt" class="ds-label">Kapanış Saati</label>
                        <input type="time" id="storeClosesAt" name="closes_at" data-field="closes_at" data-default="19:00" class="ds-input" value="19:00">
                    </div>
                </div>
                <div class="mb-0">
                    <label for="storeAddress" class="ds-label">Adres</label>
                    <input type="text" id="storeAddress" name="address" data-field="address" class="ds-input" maxlength="255" placeholder="Öğrenci Merkezi Zemin Kat">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="ds-btn ds-btn-outline" data-bs-dismiss="modal">İptal</button>
                <button type="submit" class="ds-btn ds-btn-primary">Kaydet</button>
            </div>
        </form>
    </div>
</div>
