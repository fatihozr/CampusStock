<?php

declare(strict_types=1);

use App\Helpers\Auth;
?>
                        <div class="tab-pane fade <?= ($activeTab === 'users') ? 'show active' : '' ?>" id="users-pane" role="tabpanel">
                            <div class="table-responsive">
                                <table class="table align-middle table-hover mb-0">
                                    <thead class="table-light fs-7 text-muted">
                                        <tr>
                                            <th>KULLANICI ADI</th>
                                            <th>AD SOYAD & UNVAN</th>
                                            <th>E-POSTA</th>
                                            <th>ERİŞİM / KIRTASİYE</th>
                                            <th>ATANAN YETKİ ROLÜ</th>
                                            <th class="text-end pe-4">İŞLEMLER</th>
                                        </tr>
                                    </thead>
                                    <tbody class="fs-7">
                                        <?php foreach ($usersList as $u): ?>
                                            <?php 
                                                $roleBadge = match($u['role_slug'] ?? '') {
                                                    'admin'  => 'bg-danger text-white',
                                                    'kadmin' => 'bg-primary text-white',
                                                    'uye'    => 'bg-success text-white',
                                                    default  => 'bg-secondary text-white'
                                                };
                                            ?>
                                            <tr>
                                                <td><span class="badge bg-light text-dark border font-monospace fs-7"><?= e($u['username']) ?></span></td>
                                                <td>
                                                    <div class="fw-bold text-dark"><?= e($u['first_name'] . ' ' . $u['last_name']) ?></div>
                                                    <small class="text-muted fs-8"><?= e($u['title']) ?></small>
                                                </td>
                                                <td class="text-muted"><?= e($u['email']) ?></td>
                                                <td>
                                                    <?php if (($u['role_slug'] ?? '') === 'kadmin'): ?>
                                                        <?php
                                                            $userStoreIds = $u['store_ids'] ?? [];
                                                            if (!is_array($userStoreIds)) $userStoreIds = [$userStoreIds];
                                                            $userStoreNames = [];
                                                            foreach ($stores as $store) {
                                                                if (in_array((int)$store['id'], array_map('intval', $userStoreIds), true)) {
                                                                    $userStoreNames[] = $store['name'];
                                                                }
                                                            }
                                                        ?>
                                                        <span class="badge bg-light text-dark border"><?= e(implode(', ', $userStoreNames) ?: 'Atama yok') ?></span>
                                                    <?php else: ?>
                                                        <span class="badge bg-light text-dark border">
                                                            <?= ($u['role_slug'] ?? '') === 'admin' ? 'Tüm kırtasiyeler' : 'Öğrenci hesabı' ?>
                                                        </span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><span class="badge <?= $roleBadge ?> px-2.5 py-1 rounded-pill"><?= e($u['role_name']) ?></span></td>
                                                <td class="text-end pe-3">
                                                    <?php if (Auth::isAdmin()): ?>
                                                    <div class="btn-group btn-group-sm" role="group">
                                                        <?php
                                                            $editData = [
                                                                'id' => $u['id'], 'username' => $u['username'], 'email' => $u['email'],
                                                                'role_id' => $u['role_id'] ?? null, 'store_ids' => $u['store_ids'] ?? [],
                                                                'first_name' => $u['first_name'], 'last_name' => $u['last_name'],
                                                            ];
                                                        ?>
                                                        <button type="button" class="btn btn-outline-primary border-0" data-user="<?= e((string)json_encode($editData)) ?>" data-bs-toggle="modal" data-bs-target="#userFormModal" title="Düzenle">
                                                            <i class="bi bi-pencil fs-6"></i>
                                                        </button>
                                                        <?php if ($u['id'] !== $currentUser['id']): ?>
                                                            <button type="button" class="btn btn-outline-danger border-0" data-user-id="<?= e((string)$u['id']) ?>" data-username="<?= e($u['username']) ?>" data-bs-toggle="modal" data-bs-target="#deleteUserModal" title="Sil">
                                                                <i class="bi bi-trash fs-6"></i>
                                                            </button>
                                                        <?php endif; ?>
                                                    </div>
                                                    <?php endif; ?>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
