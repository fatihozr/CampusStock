<?php

declare(strict_types=1);

/**
 * Stok hareketleri (StockController::movements). Filtre ve sayfalama StockMovementService'tedir.
 * Genel Admin kırtasiye seçebilir; KAdmin yalnızca kendi kırtasiyesini görür.
 *
 * @var list<array<string, mixed>> $movements
 * @var array{store_id: ?int, product_id: ?int, direction: ?string, type: ?string, from: ?string, to: ?string} $filters
 *      Yön (direction) ve tür (type) formda tek "Hareket" seçimidir (movement); servis ikisine ayırır.
 * @var int $page
 * @var int $page_count
 * @var int $total
 * @var array<string, string> $fieldErrors
 * @var list<string> $movementTypes
 * @var list<array<string, mixed>> $products
 * @var list<array<string, mixed>> $stores yalnızca Genel Admin'de dolu
 * @var int|null $selectedStoreId KAdmin'in kırtasiyesi
 */
$pageModules = ['js/movements.js'];
include dirname(__DIR__) . '/partials/header.php';

$invalid = fn (string $field): string => isset($fieldErrors[$field]) ? ' is-invalid' : '';
$hasFilter = $filters['product_id'] !== null || $filters['direction'] !== null || $filters['type'] !== null
    || $filters['from'] !== null || $filters['to'] !== null || ($stores !== [] && $filters['store_id'] !== null);
$clearUrl = 'products/movements' . ($selectedStoreId !== null ? '?store_id=' . (int)$selectedStoreId : '');
// Yön ve tür tek "Hareket" seçiminde gösterilir; ikisi birden seçiliyse (eski bağlantı, API biçimi) tür önceliklidir.
$selectedMovement = $filters['type'] ?? $filters['direction'];
?>
<?php include dirname(__DIR__) . '/partials/page-start.php'; ?>
        <div class="container-fluid p-0">
            <?php
            $heading = 'Stok hareketleri';
            $lead = 'Stok giriş ve çıkış kayıtları; siparişten gelen satışlar ve iptaller de buradadır.';
            $backUrl = $clearUrl === 'products/movements' ? 'products' : 'products?store_id=' . (int)$selectedStoreId;
            $backLabel = 'Ürünlere dön';
            include dirname(__DIR__) . '/partials/page-header.php';
            ?>

            <?php if ($fieldErrors !== []): ?>
                <div class="alert alert-warning" role="alert">
                    <strong>Filtre uygulanmadı.</strong> <?= e(implode(' ', $fieldErrors)) ?>
                </div>
            <?php endif; ?>

            <section class="card border-0 shadow-sm mb-4" aria-labelledby="movement-filter-heading">
                <div class="card-body">
                    <h2 id="movement-filter-heading" class="visually-hidden">Filtre</h2>
                    <form method="GET" action="<?= e(base_url('products/movements')) ?>" id="movement-filter" class="row g-2 align-items-end">
                        <?php if ($selectedStoreId !== null): ?>
                            <input type="hidden" name="store_id" value="<?= e((string)$selectedStoreId) ?>">
                        <?php endif; ?>
                        <?php if ($stores !== []): ?>
                            <div class="col-12 col-md-6 col-xl-3">
                                <label for="filter-store" class="form-label small fw-semibold">Kırtasiye</label>
                                <select id="filter-store" name="store_id" class="form-select form-select-sm no-autocomplete<?= $invalid('store_id') ?>">
                                    <option value="">Tüm kırtasiyeler</option>
                                    <?php foreach ($stores as $store): ?>
                                        <option value="<?= e((string)(int)$store['id']) ?>" <?= $filters['store_id'] === (int)$store['id'] ? 'selected' : '' ?>><?= e($store['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>
                        <div class="col-12 col-md-6 col-xl-3">
                            <label for="filter-product" class="form-label small fw-semibold">Ürün</label>
                            <select id="filter-product" name="product_id" class="form-select form-select-sm no-autocomplete<?= $invalid('product_id') ?>">
                                <option value="">Tüm ürünler</option>
                                <?php foreach ($products as $product): ?>
                                    <option value="<?= e((string)(int)$product['id']) ?>" <?= $filters['product_id'] === (int)$product['id'] ? 'selected' : '' ?>><?= e($product['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12 col-md-6 col-xl-2">
                            <label for="filter-movement" class="form-label small fw-semibold">Hareket</label>
                            <select id="filter-movement" name="movement" class="form-select form-select-sm no-autocomplete<?= $invalid('movement') . $invalid('direction') . $invalid('type') ?>">
                                <option value="">Tüm hareketler</option>
                                <option value="in" <?= $selectedMovement === 'in' ? 'selected' : '' ?>>Tüm girişler</option>
                                <option value="out" <?= $selectedMovement === 'out' ? 'selected' : '' ?>>Tüm çıkışlar</option>
                                <optgroup label="Hareket türü">
                                    <?php foreach ($movementTypes as $type): ?>
                                        <option value="<?= e($type) ?>" <?= $selectedMovement === $type ? 'selected' : '' ?>><?= e($type) ?></option>
                                    <?php endforeach; ?>
                                </optgroup>
                            </select>
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <label for="filter-from" class="form-label small fw-semibold">Başlangıç</label>
                            <input type="date" id="filter-from" name="from" value="<?= e($filters['from'] ?? '') ?>" max="<?= e($filters['to'] ?? '') ?>" class="form-control form-control-sm<?= $invalid('from') ?>">
                        </div>
                        <div class="col-6 col-md-3 col-xl-2">
                            <label for="filter-to" class="form-label small fw-semibold">Bitiş</label>
                            <input type="date" id="filter-to" name="to" value="<?= e($filters['to'] ?? '') ?>" min="<?= e($filters['from'] ?? '') ?>" class="form-control form-control-sm<?= $invalid('to') ?>">
                        </div>
                        <div class="col-12 col-xl-auto d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filtrele</button>
                            <?php if ($hasFilter): ?>
                                <a href="<?= e(base_url($clearUrl)) ?>" class="btn btn-outline-secondary btn-sm">Filtreyi temizle</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>
            </section>

            <section class="card border-0 shadow-sm" aria-labelledby="movement-list-heading">
                <div class="card-header bg-white d-flex align-items-center gap-2">
                    <h2 id="movement-list-heading" class="h6 mb-0 fw-bold">Hareket kayıtları</h2>
                    <span class="badge bg-primary"><?= e((string)$total) ?></span>
                </div>
                <?php if ($movements === []): ?>
                    <div class="card-body">
                        <?php
                        $emptyTitle = $hasFilter ? 'Filtreye uyan hareket yok' : 'Henüz stok hareketi yok';
                        $emptyText = $hasFilter ? 'Tarih aralığını genişletin veya filtreyi temizleyin.' : 'Stok girişi yapıldığında veya sipariş verildiğinde kayıtlar burada görünür.';
                        $emptyIcon = 'bi-arrow-left-right';
                        include dirname(__DIR__) . '/partials/empty-state.php';
                        ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr><th scope="col">Tarih</th><th scope="col">Ürün</th><th scope="col">Kırtasiye</th><th scope="col">Hareket</th><th scope="col" class="text-end">Miktar</th><th scope="col">Açıklama</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($movements as $movement): ?>
                                    <?php
                                    $quantityValue = (float)($movement['quantity'] ?? 0);
                                    $isIncome = $quantityValue >= 0;
                                    $createdAt = (string)($movement['created_at'] ?? '');
                                    $detailUrl = 'products/detail?id=' . (int)$movement['product_id'] . ($selectedStoreId !== null ? '&store_id=' . (int)$selectedStoreId : '');
                                    ?>
                                    <tr>
                                        <td class="text-nowrap small"><?= e($createdAt !== '' ? date('d.m.Y H:i', (int)strtotime($createdAt)) : '—') ?></td>
                                        <td><a href="<?= e(base_url($detailUrl)) ?>" class="text-decoration-none"><?= e($movement['product_name'] ?? '—') ?></a></td>
                                        <td><?= e($movement['store_name'] ?? '—') ?></td>
                                        <td>
                                            <span class="badge <?= $isIncome ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' ?>"><?= $isIncome ? 'Giriş' : 'Çıkış' ?></span>
                                            <div class="small text-muted mt-1"><?= e($movement['movement_type'] ?? '—') ?></div>
                                        </td>
                                        <td class="text-end fw-semibold <?= $isIncome ? 'text-success' : 'text-danger' ?>"><?= e(number_format(abs($quantityValue), 0, ',', '.')) ?></td>
                                        <td><?= e(($movement['notes'] ?? '') !== '' ? $movement['notes'] : '—') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <?php
            $pagination = ['page' => $page, 'page_count' => $page_count, 'path' => 'products/movements', 'query' => array_filter($filters, static fn ($v): bool => $v !== null)];
            include dirname(__DIR__) . '/partials/pagination.php';
            ?>
        </div>
<?php include dirname(__DIR__) . '/partials/page-end.php'; ?>
