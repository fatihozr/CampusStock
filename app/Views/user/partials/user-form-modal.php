<?php declare(strict_types=1); ?>
<div class="modal fade" id="userFormModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-dark-blue text-white py-3">
                <h5 class="modal-title fw-bold fs-6" id="uFormTitle"><i class="bi bi-person-plus me-2"></i>Yeni Kullanıcı Hesabı Ekle</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Kapat"></button>
            </div>
            <form id="userForm" action="<?= e(base_url('users/store')) ?>" data-store-action="<?= e(base_url('users/store')) ?>" data-update-action="<?= e(base_url('users/update')) ?>" method="POST" class="needs-validation" novalidate>
                <?= \App\Helpers\Csrf::field() ?>
                <input type="hidden" name="id" id="u_id" value="">
                
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <!-- Kullanıcı Adı -->
                        <div class="col-12 col-md-6">
                            <label for="u_username" class="form-label fw-semibold fs-7 text-secondary">Kullanıcı Adı *</label>
                            <input type="text" class="form-control" id="u_username" name="username" placeholder="Örn: bt_ahmet" required>
                        </div>

                        <!-- E-Posta -->
                        <div class="col-12 col-md-6">
                            <label for="u_email" class="form-label fw-semibold fs-7 text-secondary">E-Posta Adresi *</label>
                            <input type="email" class="form-control" id="u_email" name="email" placeholder="isim@universite.edu.tr" required>
                            <div class="form-text" id="u_email_help">Bu adres Supabase Auth giriş adresi olarak da kullanılır.</div>
                        </div>

                        <!-- Şifre -->
                        <div class="col-12 col-md-6">
                            <label for="u_password" class="form-label fw-semibold fs-7 text-secondary">Şifre</label>
                            <input type="password" class="form-control" id="u_password" name="password" minlength="8" maxlength="72" autocomplete="new-password" aria-describedby="u_password_help" required>
                            <div class="form-text" id="u_password_help">En az 8 karakter; harf ve rakam içermeli.</div>
                        </div>

                        <!-- Atanan Yetki Rolü -->
                        <div class="col-12 col-md-6">
                            <label for="u_role_id" class="form-label fw-semibold fs-7 text-secondary">Atanacak Yetki Rolü *</label>
                            <select class="form-select" id="u_role_id" name="role_id" required>
                                <?php foreach ($rolesList as $role): ?>
                                    <option value="<?= (int)$role['id'] ?>" data-slug="<?= e($role['slug']) ?>"><?= e($role['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-12 d-none" id="u_store_assignment">
                            <label for="u_store_ids" class="form-label fw-semibold fs-7 text-secondary">Atanacak kırtasiye *</label>
                            <select class="form-select" id="u_store_ids" name="store_ids[]">
                                <option value="">Kırtasiye seçin</option>
                                <?php foreach ($stores as $store): ?>
                                    <option value="<?= (int)$store['id'] ?>"><?= e($store['name']) ?> — <?= e($store['university_name'] ?? '—') ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Bir yönetici tek kırtasiyeyi yönetir; yöneticisi olan kırtasiye başka birine atanamaz.</div>
                        </div>

                        <!-- Ad -->
                        <div class="col-12 col-md-6">
                            <label for="u_first_name" class="form-label fw-semibold fs-7 text-secondary">Adı *</label>
                            <input type="text" class="form-control" id="u_first_name" name="first_name" placeholder="Örn: Ahmet" required>
                        </div>

                        <!-- Soyad -->
                        <div class="col-12 col-md-6">
                            <label for="u_last_name" class="form-label fw-semibold fs-7 text-secondary">Soyadı *</label>
                            <input type="text" class="form-control" id="u_last_name" name="last_name" placeholder="Örn: Yılmaz" required>
                        </div>
                    </div>
                </div>

                <div class="modal-footer bg-light py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">İptal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold" id="u_btnSubmit">Kaydet</button>
                </div>
            </form>
        </div>
    </div>
</div>
