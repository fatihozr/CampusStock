<?php declare(strict_types=1); ?>
                        <div class="tab-pane fade <?= ($activeTab === 'roles') ? 'show active' : '' ?>" id="roles-pane" role="tabpanel">
                            <div class="p-3 bg-light border-bottom text-muted fs-7">
                                <i class="bi bi-info-circle me-1"></i> Her rolün erişebildiği modüller. Yetkiler kodda tanımlıdır; buradan değiştirilemez.
                            </div>
                            
                            <div class="p-4">
                                <div class="row g-4">
                                    <?php foreach ($rolesList as $role): ?>
                                        <div class="col-12 col-md-6 col-xl-4">
                                            <div class="card border shadow-sm h-100 rounded-3">
                                                <div class="card-header bg-primary-subtle py-3 border-bottom d-flex align-items-center justify-content-between rounded-top-3">
                                                    <h6 class="fw-bold mb-0 text-primary-emphasis"><?= e($role['name']) ?></h6>
                                                    <span class="badge bg-primary rounded-pill font-monospace"><?= e($role['slug']) ?></span>
                                                </div>
                                                <div class="card-body p-3">
                                                    <small class="text-muted d-block mb-3 fs-8"><?= e($role['description']) ?></small>
                                                    
                                                    <div class="fw-semibold fs-7 mb-2 text-dark border-bottom pb-1">Modül Erişim İzinleri:</div>
                                                    <div class="d-flex flex-column gap-2">
                                                        <?php foreach ($allModules as $modKey => $modLabel): ?>
                                                            <?php $hasPerm = in_array($modKey, $role['permissions'], true); ?>
                                                            <div class="form-check form-switch">
                                                                <input class="form-check-input" type="checkbox" value="<?= e($modKey) ?>" id="perm_<?= (int)$role['id'] ?>_<?= e($modKey) ?>" <?= $hasPerm ? 'checked' : '' ?> disabled>
                                                                <label class="form-check-label fs-7" for="perm_<?= (int)$role['id'] ?>_<?= e($modKey) ?>">
                                                                    <?= e($modLabel) ?>
                                                                </label>
                                                            </div>
                                                        <?php endforeach; ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
